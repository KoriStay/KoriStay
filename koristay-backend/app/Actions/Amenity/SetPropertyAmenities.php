<?php

namespace App\Actions\Amenity;

use App\Actions\Access\WorkspaceAccess;
use App\Enums\AmenityLevel;
use App\Http\Resources\PropertyResource;
use App\Models\Amenity;
use App\Support\AmenityCatalog;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

/** Replaces the amenities that guests of a whole property share. */
class SetPropertyAmenities
{
    use AsAction;

    public function asController(Request $request, string $property): PropertyResource
    {
        WorkspaceAccess::only($request, ['amenities']);
        $chosen = $request->validate([
            'amenities' => ['present', 'array', 'list', 'max:50'],
            'amenities.*' => ['array:id,show_on_home'],
            'amenities.*.id' => ['required', 'ulid', 'distinct'],
            'amenities.*.show_on_home' => ['sometimes', 'required', 'boolean'],
        ])['amenities'];

        return WorkspaceAccess::change($request, 'properties.update', function (WorkspaceAccess $access) use ($property, $chosen) {
            $model = $access->visibility()->properties()->where('ulid', $property)->lockForUpdate()->firstOrFail();
            $ids = AmenityCatalog::available($access->tenant->id)->where('level', AmenityLevel::Property)->whereIn('ulid', array_column($chosen, 'id'))->pluck('id', 'ulid');
            if ($ids->count() !== count($chosen)) {
                throw ValidationException::withMessages(['amenities' => ['The selected amenities are invalid.']]);
            }
            $before = $model->amenityList->mapWithKeys(fn (Amenity $amenity) => [$amenity->id => (bool) $amenity->pivot->show_on_home])->all();
            $after = collect($chosen)->mapWithKeys(fn (array $amenity) => [$ids[$amenity['id']] => (bool) ($amenity['show_on_home'] ?? false)])->sortKeys()->all();
            if ($before !== $after) {
                $model->amenityList()->sync(array_map(fn (bool $shown) => ['tenant_id' => $access->tenant->id, 'show_on_home' => $shown], $after));
                $access->record('property.updated', $model, ['fields' => ['amenities']], $model);
            }

            return new PropertyResource($model->load('amenityList'));
        });
    }
}
