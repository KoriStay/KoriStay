<?php

namespace App\Actions\Access;

use App\Enums\PropertyAccess;
use App\Enums\TenantMemberStatus;
use App\Models\Property;
use App\Models\TenantMember;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Lorisleiva\Actions\Concerns\AsAction;

class RemoveStaff
{
    use AsAction;

    public function asController(Request $request, string $member): Response
    {
        WorkspaceAccess::only($request, []);

        return WorkspaceAccess::change($request, 'staff.remove', function (WorkspaceAccess $access) use ($member) {
            // Suspended or unverified accounts can be removed too, so the user is not filtered here.
            $target = TenantMember::where('ulid', $member)->where('is_owner', false)->where('status', TenantMemberStatus::Active)
                ->with('user.roles.permissions')->lockForUpdate()->firstOrFail();
            $access->checkTarget($target);

            $all = $target->property_access === PropertyAccess::All;
            $old = [
                'role_ids' => $target->user->roles->pluck('ulid')->all(),
                'property_access' => $target->property_access->value,
                'property_ids' => $all ? null : Property::whereIn('id', $target->propertyMembers()->select('property_id'))->orderBy('id')->pluck('ulid')->all(),
            ];

            // The account stays global. Only this workspace's roles, locations and membership are withdrawn.
            // The row is kept so a later invitation reactivates it and history keeps its subject.
            $target->propertyMembers()->delete();
            $target->user->roles()->detach();
            $target->user->permissions()->detach();
            $target->forceFill(['status' => TenantMemberStatus::Removed, 'property_access' => PropertyAccess::Selected])->save();
            $access->record('staff.removed', $target, old: $old);

            return response()->noContent();
        });
    }
}
