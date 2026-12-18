<?php

namespace App\Actions\Unit;

use App\Actions\Access\WorkspaceAccess;
use App\Enums\MediaStatus;
use App\Http\Resources\UnitResource;
use App\Support\MediaStorage;
use App\Support\MediaVisibility;
use App\Support\WebsiteContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

class SetUnitPhotos
{
    use AsAction;

    /**
     * Replaces the unit's photos with the given list, in order. The first is the cover. A unit may only use
     * photos of its own property or photos that belong to no property, so staff of one villa never show another
     * villa's photos.
     */
    public function asController(Request $request, int $unit): UnitResource
    {
        $max = WebsiteContract::unitPhotoLimit();
        WorkspaceAccess::only($request, ['media']);
        $ids = $request->validate([
            'media' => ['present', 'array', 'list', 'max:'.$max],
            'media.*' => ['required', 'string', 'ulid', 'distinct'],
        ])['media'];

        $model = WorkspaceAccess::change($request, 'units.update', function (WorkspaceAccess $access) use ($unit, $ids) {
            $model = $access->visibility()->units()->with('property')->lockForUpdate()->findOrFail($unit);
            $photos = MediaVisibility::for($access)->viewable()
                ->whereIn('ulid', $ids)->where('status', '!=', MediaStatus::Failed)
                ->where(fn (Builder $query) => $query->whereNull('property_id')->when($model->property_id,
                    fn (Builder $query, int $property) => $query->orWhere('property_id', $property)))
                ->lockForUpdate()->pluck('id', 'ulid');
            if ($photos->count() !== count($ids)) {
                // Photos the actor cannot see are reported the same way as photos that do not exist.
                throw ValidationException::withMessages(['media' => ['The selected photos are invalid.']]);
            }

            $before = DB::table('unit_photos')->where('unit_id', $model->id)->orderBy('position')->pluck('media_id')->all();
            $after = array_map(fn (string $id) => $photos[$id], $ids);
            if ($before !== $after) {
                DB::table('unit_photos')->where('unit_id', $model->id)->delete();
                DB::table('unit_photos')->insert(array_map(fn (int $media, int $position) => [
                    'tenant_id' => $access->tenant->id, 'unit_id' => $model->id, 'media_id' => $media, 'position' => $position,
                ], $after, array_keys($after)));
                $access->record('unit.photos_updated', $model, ['fields' => ['photos']], $model->property);
                DB::afterCommit(function () use ($before, $after) {
                    foreach (array_unique([...$before, ...$after]) as $media) {
                        MediaStorage::sync($media);
                    }
                });
            }

            return $model;
        });

        // Loaded after the commit, when photos in use have been made public.
        return new UnitResource($model->load(['property:id,ulid', 'photos.property:id,ulid']));
    }
}
