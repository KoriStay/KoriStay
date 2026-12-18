<?php

namespace App\Http\Resources;

use App\Models\Media;
use App\Models\Website;
use App\Support\SiteHost;
use App\Support\TenantContext;
use App\Support\WebsiteContent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;

/**
 * The draft as the editor works on it, with what guests see now.
 *
 * @mixin Website
 */
class WebsiteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $live = $this->exists ? $this->live()->with('publisher')->first() : null;
        $media = $this->exists ? Media::query()->with('property:id,ulid')->orderBy('id')
            ->whereIn('id', DB::table('website_media')->where('website_id', $this->id)->whereNull('website_version_id')->select('media_id'))->get() : [];

        return [
            'revision' => $this->draft_revision,
            'draft' => $this->draft,
            'restored_from' => $this->draft_restored_from,
            'updated_at' => $this->draft_updated_at,
            'updated_by' => $this->exists && $this->editor ? ['id' => $this->editor->ulid, 'name' => $this->editor->name] : null,
            'published' => $live ? new WebsiteVersionResource($live) : null,
            // Null until the first version is published.
            'unpublished_changes' => $live ? WebsiteContent::changes($this->draft, $live->content) : null,
            // Where guests reach the website, without the scheme.
            'primary_host' => SiteHost::primary(app(TenantContext::class)->get()),
            // Photos in the draft, so the editor can show them.
            'media' => MediaResource::collection($media),
        ];
    }

    /** The first save creates the website, but the editor only ever saves a draft. */
    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->setStatusCode(200);
    }
}
