<?php

namespace App\Actions\Property;

use App\Actions\Access\WorkspaceAccess;
use App\Http\Resources\UnitResource;
use App\Models\Property;
use App\Models\Unit;
use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsAction;

class AssignUnitProperty
{
    use AsAction;

    public function asController(Request $request, int $unit): UnitResource
    {
        WorkspaceAccess::only($request, ['property_id']);
        $data = $request->validate(['property_id' => ['required', 'ulid']]);

        return WorkspaceAccess::change($request, 'units.update', function (WorkspaceAccess $access) use ($unit, $data) {
            // Linking a unit also exposes its booking history to the destination's staff.
            abort_unless($access->full(), 403);
            $property = Property::where('ulid', $data['property_id'])->firstOrFail();
            $model = Unit::lockForUpdate()->findOrFail($unit);
            if ($model->property_id !== $property->id) {
                abort_if($model->property_id !== null, 409, 'This unit already belongs to a property.');
                $model->property()->associate($property);
                $model->save();
                $access->record('unit.property_assigned', $model, property: $property, old: ['property_id' => null], new: ['property_id' => $property->ulid]);
            }

            return new UnitResource($model->setRelation('property', $property));
        });
    }
}
