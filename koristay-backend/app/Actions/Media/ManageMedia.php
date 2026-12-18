<?php

namespace App\Actions\Media;

use App\Actions\Access\WorkspaceAccess;
use App\Enums\MediaStatus;
use App\Http\Resources\MediaResource;
use App\Jobs\ProcessMedia;
use App\Models\Media;
use App\Support\MediaStorage;
use App\Support\MediaVisibility;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Website editors (website.update with every property) work with all photos. Staff with units.update work with
 * the photos of their own properties, so a photo uploaded for a unit has to name the unit's property.
 */
class ManageMedia
{
    use AsAction;

    /** Larger photos are scaled down in the browser before upload. */
    public const MAX_KILOBYTES = 10 * 1024;

    public const MAX_SIDE = 6000;

    public function asController(Request $request, ?string $media = null): AnonymousResourceCollection|MediaResource|Response
    {
        if ($request->isMethod('get')) {
            return $this->list($request);
        }

        // Read before the lock, so a slow upload does not hold the workspace.
        $data = $media === null ? $this->validateUpload($request) : null;

        return WorkspaceAccess::change($request, null, function (WorkspaceAccess $access) use ($request, $media, $data) {
            $photos = MediaVisibility::for($access);
            if ($media === null) {
                return $this->upload($access, $photos, $request, $data);
            }
            $model = $photos->manageable()->where('ulid', $media)->lockForUpdate()->firstOrFail();

            if ($request->isMethod('delete')) {
                WorkspaceAccess::only($request, []);
                // Drafts and every published version keep their photos, so an older version can be restored.
                abort_if($model->units()->exists() || DB::table('website_media')->where('media_id', $model->id)->exists(), 409, 'This photo is in use.');
                $model->delete();
                $access->record('media.deleted', $model, property: $model->property);
                DB::afterCommit(fn () => MediaStorage::forget($model->ulid));

                return response()->noContent();
            }

            $rules = $this->altRules(true);
            WorkspaceAccess::only($request, array_keys($rules));
            $alt = $request->validate($rules);
            if (! $alt) {
                throw ValidationException::withMessages(['media' => ['Provide at least one field.']]);
            }
            $model->forceFill($alt)->save();

            return new MediaResource($model->load('property:id,ulid'));
        });
    }

    private function list(Request $request): AnonymousResourceCollection
    {
        $perPage = WorkspaceAccess::pageSize($request);
        WorkspaceAccess::only($request, ['per_page', 'page', 'filter']);
        $filter = $request->validate([
            'filter' => ['sometimes', 'array:property_id,status'],
            'filter.property_id' => ['sometimes', 'ulid'],
            'filter.status' => ['sometimes', 'in:processing,ready,failed'],
        ])['filter'] ?? [];
        $query = MediaVisibility::for(WorkspaceAccess::current($request))->viewable()
            ->when($filter['property_id'] ?? null, fn ($q, $property) => $q->whereHas('property', fn ($p) => $p->where('ulid', $property)))
            ->when($filter['status'] ?? null, fn ($q, $status) => $q->where('status', $status));

        return MediaResource::collection($query->with('property:id,ulid')->orderByDesc('id')->paginate($perPage)->withQueryString());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function upload(WorkspaceAccess $access, MediaVisibility $photos, Request $request, array $data): MediaResource
    {
        $property = null;
        if (isset($data['property_id'])) {
            abort_unless($photos->website() || $photos->units(), 403);
            $property = $access->visibility()->properties()->where('ulid', $data['property_id'])->first();
            if (! $property) {
                throw ValidationException::withMessages(['property_id' => ['The selected property is invalid.']]);
            }
        } elseif (! $photos->website()) {
            abort_unless($photos->units(), 403);
            throw ValidationException::withMessages(['property_id' => ['Choose the property this photo belongs to.']]);
        }

        $file = $request->file('file');
        [$width, $height] = getimagesize($file->getRealPath());
        $media = new Media;
        $media->ulid = $media->newUniqueId();
        $media->forceFill([
            'property_id' => $property?->id, 'uploaded_by' => $access->actor->id, 'status' => MediaStatus::Processing,
            'mime' => $file->getMimeType(), 'width' => $width, 'height' => $height,
            'alt_id' => $data['alt_id'], 'alt_en' => $data['alt_en'] ?? null,
        ])->save();
        $file->storeAs($media->ulid, 'original', Media::DISK);
        ProcessMedia::dispatch($media->id);

        return new MediaResource($media->setRelation('property', $property));
    }

    /**
     * @return array<string, mixed>
     */
    private function validateUpload(Request $request): array
    {
        $rules = [
            // SVG is left out, because it can carry scripts.
            'file' => ['required', File::types(['jpg', 'jpeg', 'png', 'webp'])->max(self::MAX_KILOBYTES),
                'dimensions:max_width='.self::MAX_SIDE.',max_height='.self::MAX_SIDE],
            'property_id' => ['sometimes', 'nullable', 'ulid'],
            ...$this->altRules(false),
        ];
        WorkspaceAccess::only($request, array_keys($rules));

        return $request->validate($rules);
    }

    /**
     * Describes the photo for people who cannot see it and for search engines.
     *
     * @return array<string, array<int, string>>
     */
    private function altRules(bool $exists): array
    {
        return [
            'alt_id' => [...($exists ? ['sometimes'] : []), 'required', 'string', 'max:150'],
            'alt_en' => ['sometimes', 'nullable', 'string', 'max:150'],
        ];
    }
}
