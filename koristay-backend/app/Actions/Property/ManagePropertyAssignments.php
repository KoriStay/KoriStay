<?php

namespace App\Actions\Property;

use App\Actions\Access\WorkspaceAccess;
use App\Enums\PropertyAccess;
use App\Enums\TenantMemberStatus;
use App\Enums\UserStatus;
use App\Models\Property;
use App\Models\PropertyMember;
use App\Models\TenantMember;
use App\Support\PropertyVisibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\Concerns\AsAction;

class ManagePropertyAssignments
{
    use AsAction;

    public function asController(Request $request, string $member): JsonResponse
    {
        $staff = TenantMember::where('ulid', $member)->where('status', TenantMemberStatus::Active)->where('is_owner', false)
            ->whereHas('user', fn ($q) => $q->where('status', UserStatus::Active)->whereNotNull('email_verified_at')->where('is_super_admin', false));
        if ($request->isMethod('get')) {
            $target = $staff->firstOrFail();
            $scope = PropertyVisibility::current();
            if (! $scope->all()) {
                abort_if($target->property_access === PropertyAccess::All || $target->propertyMembers()
                    ->whereNotIn('property_id', $scope->properties()->select('id'))->exists(), 404);
            }

            return $this->result($target);
        }

        WorkspaceAccess::only($request, ['property_access', 'property_ids']);
        $data = $request->validate([
            'property_access' => ['required', Rule::enum(PropertyAccess::class)],
            'property_ids' => $request->input('property_access') === 'all' ? ['nullable', 'array', 'size:0'] : ['present', 'array', 'list'],
            'property_ids.*' => ['required', 'ulid', 'distinct'],
        ]);

        return WorkspaceAccess::change($request, 'staff.update', function (WorkspaceAccess $access) use ($staff, $data) {
            $target = $staff->with('user.roles.permissions')->lockForUpdate()->firstOrFail();
            $access->checkTarget($target);
            $scope = $access->visibility();
            abort_if($data['property_access'] === 'all' && ! $scope->all(), 403);
            $ids = $data['property_ids'] ?? [];
            $properties = $scope->properties()->whereIn('ulid', $ids)->orderBy('id')->pluck('id', 'ulid');
            abort_unless($properties->count() === count($ids), 404);
            $old = $this->state($target);
            $target->propertyMembers()->whereNotIn('property_id', $properties->values())->delete();
            $target->forceFill(['property_access' => $data['property_access']])->save();
            if ($properties->isNotEmpty()) {
                $now = now();
                PropertyMember::insertOrIgnore($properties->values()->map(fn ($id) => [
                    'tenant_id' => $access->tenant->id, 'tenant_member_id' => $target->id, 'property_id' => $id,
                    'created_at' => $now, 'updated_at' => $now,
                ])->all());
            }
            $access->record('staff.properties_updated', $target, old: $old, new: ['property_access' => $data['property_access'], 'property_ids' => $data['property_access'] === 'all' ? null : $properties->keys()->all()]);

            return $this->result($target);
        });
    }

    private function state(TenantMember $target): array
    {
        return [
            'property_access' => $target->property_access->value,
            'property_ids' => $target->property_access === PropertyAccess::All ? null : Property::whereIn('id', $target->propertyMembers()->select('property_id'))->orderBy('id')->pluck('ulid')->all(),
        ];
    }

    private function result(TenantMember $target): JsonResponse
    {
        return response()->json(['data' => ['id' => $target->ulid, ...$this->state($target)]]);
    }
}
