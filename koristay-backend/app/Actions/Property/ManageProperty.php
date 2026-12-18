<?php

namespace App\Actions\Property;

use App\Actions\Access\WorkspaceAccess;
use App\Enums\PropertyStatus;
use App\Enums\PropertyType;
use App\Http\Resources\PropertyResource;
use App\Models\Media;
use App\Models\Property;
use App\Support\EmailText;
use App\Support\PlanUsage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

class ManageProperty
{
    use AsAction;

    public function asController(Request $request, ?string $property = null): PropertyResource|Response
    {
        $delete = $request->isMethod('delete');
        $ability = $delete ? 'properties.delete' : ($property ? 'properties.update' : 'properties.create');

        return WorkspaceAccess::change($request, $ability, function (WorkspaceAccess $access) use ($request, $property, $delete) {
            $scope = $access->visibility();
            if ($property === null) {
                abort_unless($scope->all(), 403);
                PlanUsage::ensureRoom($access->tenant, 'properties');
                $model = new Property;
            } else {
                $model = $scope->properties()->where('ulid', $property)->lockForUpdate()->firstOrFail();
            }
            if ($delete) {
                WorkspaceAccess::only($request, []);
                abort_if($model->units()->exists(), 409, 'This property still has units.');
                $model->propertyMembers()->delete();
                // Its photos stay in the workspace library, where website editors still see them.
                Media::query()->where('property_id', $model->id)->update(['property_id' => null]);
                $model->delete();
                $access->record('property.deleted', $model, property: $model, old: $model->getAttributes());

                return response()->noContent();
            }

            $rules = $this->profileRules($access->tenant->id, $model);
            WorkspaceAccess::only($request, array_keys($rules));
            $data = $request->validate($rules);
            if (! $data) {
                throw ValidationException::withMessages(['property' => ['Provide at least one field.']]);
            }
            if (! $property) {
                $model->status = PropertyStatus::Draft;
            }
            $model->forceFill($data)->save();
            if (! $property || $model->wasChanged()) {
                $access->record($property ? 'property.updated' : 'property.created', $model,
                    ['fields' => array_keys($property ? $model->getChanges() : $data)], $model,
                    $model->getPrevious(), $property ? $model->getChanges() : $model->getAttributes());
            }

            return new PropertyResource($model->refresh());
        });
    }

    private function profileRules(int $tenantId, Property $property): array
    {
        $required = $property->exists ? ['sometimes', 'required'] : ['required'];
        $unique = function (string $field) use ($tenantId, $property) {
            $rule = Rule::unique('properties', $field)->where('tenant_id', $tenantId);

            return $property->exists ? $rule->ignore($property) : $rule;
        };

        return [
            'code' => [...$required, 'string', 'max:30', 'regex:/^[a-zA-Z0-9][a-zA-Z0-9_-]*$/D', $unique('code')],
            'name' => [...$required, 'string', 'max:255', EmailText::NO_WEB_ADDRESS],
            'slug' => [...$required, 'string', 'max:150', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/D', $unique('slug')],
            'type' => [...$required, Rule::enum(PropertyType::class)],
            'status' => ['sometimes', 'required', Rule::enum(PropertyStatus::class)],
            'description' => ['nullable', 'string', 'max:10000'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:2000'],
            'city' => ['nullable', 'string', 'max:100'],
            'province' => ['nullable', 'string', 'max:100'],
            'country_code' => ['nullable', 'string', 'regex:/^[A-Z]{2}$/D'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'timezone' => ['sometimes', 'required', 'string', 'max:64', 'timezone:all'],
            'check_in_time' => ['nullable', 'date_format:H:i'],
            'check_out_time' => ['nullable', 'date_format:H:i'],
            'settings' => ['nullable', 'array'],
        ];
    }
}
