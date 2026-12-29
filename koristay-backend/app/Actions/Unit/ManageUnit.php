<?php

namespace App\Actions\Unit;

use App\Actions\Access\WorkspaceAccess;
use App\Enums\AmenityLevel;
use App\Http\Resources\UnitResource;
use App\Models\MaintenanceReport;
use App\Models\Unit;
use App\Support\AmenityCatalog;
use App\Support\EmailText;
use App\Support\MediaStorage;
use App\Support\PlanUsage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

class ManageUnit
{
    use AsAction;

    public function asController(Request $request, ?int $unit = null): UnitResource|Response
    {
        $delete = $request->isMethod('delete');
        $ability = $delete ? 'units.delete' : ($unit ? 'units.update' : 'units.create');

        return WorkspaceAccess::change($request, $ability, function (WorkspaceAccess $access) use ($request, $unit, $delete) {
            $scope = $access->visibility();
            if ($unit === null) {
                PlanUsage::ensureRoom($access->tenant, 'units');
                $model = new Unit;
            } else {
                $model = $scope->units()->with('property')->lockForUpdate()->findOrFail($unit);
            }

            if ($delete) {
                WorkspaceAccess::only($request, []);
                // Bookings and their payments keep the unit they were made for.
                abort_if($model->bookings()->exists(), 409, 'This unit has bookings.');
                // Its photos stay in the library, but are no longer public unless another unit uses them.
                $photos = $model->photos()->pluck('media.id')->all();
                $reported = $model->maintenanceReports()->whereNotNull('photo_path')->pluck('photo_path')->all();
                $model->delete();
                DB::afterCommit(function () use ($photos, $reported) {
                    array_map(MediaStorage::sync(...), $photos);
                    Storage::disk(MaintenanceReport::DISK)->delete($reported);
                });
                $access->record('unit.deleted', $model, property: $model->property, old: Arr::only($model->getAttributes(), ['name', 'slug']));

                return response()->noContent();
            }

            // An existing unit moves through AssignUnitProperty, which also exposes its booking history.
            $rules = $this->profileRules($access->tenant->id, $model, $scope->all());
            WorkspaceAccess::only($request, array_keys(Arr::except($rules, ['amenities.*', 'amenity_ids.*'])));
            $data = $request->validate($rules);
            if (! $data) {
                throw ValidationException::withMessages(['unit' => ['Provide at least one field.']]);
            }

            if (isset($data['property_id'])) {
                $property = $scope->properties()->where('ulid', $data['property_id'])->first();
                if (! $property) {
                    throw ValidationException::withMessages(['property_id' => ['The selected property is invalid.']]);
                }
                $model->property()->associate($property);
            }
            $model->fill(Arr::except($data, ['property_id', 'amenities', 'amenity_ids']))->save();
            $equipped = $this->setAmenities($access, $model, $data);

            if ($unit === null || $model->wasChanged() || $equipped) {
                $changed = [...array_keys(Arr::except($unit === null ? $data : $model->getChanges(), ['amenities', 'amenity_ids'])), ...($equipped ? ['amenities'] : [])];
                $access->record($unit === null ? 'unit.created' : 'unit.updated', $model, ['fields' => $changed], $model->property,
                    $unit === null ? [] : Arr::only($model->getPrevious(), ['name', 'slug']),
                    Arr::only($unit === null ? $model->getAttributes() : $model->getChanges(), ['name', 'slug'])
                    + ($unit === null && $model->property ? ['property_id' => $model->property->ulid] : []));
            }

            return new UnitResource($model->refresh()->load(['property:id,ulid', 'photos.property:id,ulid']));
        });
    }

    /** @param  array<string, mixed>  $data */
    private function setAmenities(WorkspaceAccess $access, Unit $unit, array $data): bool
    {
        if (array_key_exists('amenity_ids', $data)) {
            $ids = AmenityCatalog::available($access->tenant->id)->where('level', AmenityLevel::Unit)->whereIn('ulid', $data['amenity_ids'])->pluck('id')->all();
            if (count($ids) !== count($data['amenity_ids'])) {
                throw ValidationException::withMessages(['amenity_ids' => ['The selected amenities are invalid.']]);
            }
        } elseif (array_key_exists('amenities', $data)) {
            $ids = AmenityCatalog::fromNames($access->tenant->id, $data['amenities'] ?? []);
        } else {
            return false;
        }
        $changes = $unit->amenityList()->sync(array_fill_keys($ids, ['tenant_id' => $access->tenant->id]));

        return $changes['attached'] || $changes['detached'];
    }

    /**
     * Staff limited to selected properties must place a new unit in one of them,
     * otherwise they would create a unit they cannot see.
     *
     * @return array<string, array<int, mixed>>
     */
    private function profileRules(int $tenantId, Unit $unit, bool $allProperties): array
    {
        $required = $unit->exists ? ['sometimes', 'required'] : ['required'];
        $slug = Rule::unique('units', 'slug')->where('tenant_id', $tenantId);

        return [
            'name' => [...$required, 'string', 'max:255', EmailText::NO_WEB_ADDRESS],
            'slug' => [...$required, 'string', 'max:255', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/D', $unit->exists ? $slug->ignore($unit) : $slug],
            'description' => ['nullable', 'string', 'max:10000'],
            'base_price' => [...$required, 'integer', 'min:0', 'max:999999999999'],
            'max_guests' => ['sometimes', 'required', 'integer', 'between:1,100'],
            // Friday and Saturday nights. Null means the base price.
            'weekend_price' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:999999999999'],
            'min_nights' => ['sometimes', 'required', 'integer', 'between:1,365'],
            'amenity_ids' => ['sometimes', 'array', 'list', 'max:50', 'prohibits:amenities'],
            'amenity_ids.*' => ['required', 'ulid', 'distinct'],
            // By name, for apps that do not send amenity_ids yet.
            'amenities' => ['nullable', 'array', 'list', 'max:50'],
            'amenities.*' => ['string', 'max:50', 'distinct'],
            'is_published' => ['sometimes', 'required', 'boolean'],
            ...($unit->exists ? [] : ['property_id' => [$allProperties ? 'nullable' : 'required', 'ulid']]),
        ];
    }
}
