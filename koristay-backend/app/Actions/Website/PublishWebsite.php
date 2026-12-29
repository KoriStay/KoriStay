<?php

namespace App\Actions\Website;

use App\Actions\Access\WorkspaceAccess;
use App\Actions\ChangeRequest\ManageChangeRequests;
use App\Http\Resources\WebsiteResource;
use App\Models\WebsiteVersion;
use App\Support\MediaStorage;
use App\Support\WebsiteContent;
use App\Support\WebsiteEditor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

class PublishWebsite
{
    use AsAction;

    /**
     * Turns the draft into a new version that guests see right away. The draft must be complete: every visible page
     * and section has what the contract requires, and its photos are ready.
     */
    public function asController(Request $request): WebsiteResource
    {
        WorkspaceAccess::only($request, ['revision']);
        $revision = $request->validate(['revision' => ['required', 'integer', 'min:0']])['revision'];

        return new WebsiteResource(WorkspaceAccess::change($request, 'website.publish', function (WorkspaceAccess $access) use ($revision) {
            $website = WebsiteEditor::open($access);
            WebsiteEditor::expect($website, $revision);
            $checker = new WebsiteContent;
            // Properties and units deleted since the last save drop out here.
            $content = $checker->normalize($website->draft);
            $missing = $checker->publishErrors($content);
            if ($missing) {
                throw ValidationException::withMessages(array_map(fn (string $message) => [$message], $missing));
            }
            if (! $website->exists || WebsiteContent::canonical($content) !== WebsiteContent::canonical($website->draft)) {
                WebsiteEditor::save($website, $access, $content, $checker->mediaIds(), $website->draft_restored_from);
            }

            $previous = $website->live;
            $version = new WebsiteVersion;
            $version->ulid = $version->newUniqueId();
            $version->forceFill([
                'tenant_id' => $website->tenant_id, 'website_id' => $website->id,
                'number' => (int) $website->versions()->max('number') + 1,
                'schema_version' => $content['schema_version'], 'content' => $content,
                'restored_from' => $website->draft_restored_from,
                'published_by' => $access->actor->id, 'published_at' => now(),
            ])->save();
            WebsiteEditor::attach($website, $version->id, $checker->mediaIds());
            $website->forceFill(['draft_restored_from' => null])->save();
            $access->record('website.published', $website, new: ['version' => $version->number]);
            ManageChangeRequests::websitePublished($access);

            // Photos of the new version become public, and those only the old one used become private again.
            $photos = DB::table('website_media')->whereIn('website_version_id', array_filter([$previous?->id, $version->id]))->pluck('media_id')->unique();
            DB::afterCommit(fn () => $photos->each(fn (int $media) => MediaStorage::sync($media)));

            return $website->unsetRelation('live');
        }));
    }
}
