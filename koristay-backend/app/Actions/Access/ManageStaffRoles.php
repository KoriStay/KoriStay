<?php

namespace App\Actions\Access;

use App\Enums\TenantMemberStatus;
use App\Enums\UserStatus;
use App\Http\Resources\StaffResource;
use App\Models\TenantMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Lorisleiva\Actions\Concerns\AsAction;

class ManageStaffRoles
{
    use AsAction;

    public function asController(Request $request, ?string $member = null): StaffResource|AnonymousResourceCollection
    {
        $staff = TenantMember::where('is_owner', false)->where('status', TenantMemberStatus::Active)
            ->with('user.roles');
        if ($request->isMethod('get')) {
            if ($term = WorkspaceAccess::search($request)) {
                $staff->whereHas('user', fn ($q) => $q->where(fn ($users) => $users->whereLike('name', $term)->orWhereLike('email', $term)));
            }

            return StaffResource::collection($staff->orderBy('id')->paginate(WorkspaceAccess::pageSize($request))->withQueryString());
        }

        WorkspaceAccess::only($request, ['role_ids']);
        $data = $request->validate(['role_ids' => ['present', 'array', 'list', 'max:50'], 'role_ids.*' => ['required', 'ulid', 'distinct']]);

        return WorkspaceAccess::change($request, 'staff.update', function (WorkspaceAccess $access) use ($staff, $member, $data) {
            $target = $staff->where('ulid', $member)
                ->whereHas('user', fn ($q) => $q->where('status', UserStatus::Active)->whereNotNull('email_verified_at'))
                ->with('user.roles.permissions')->lockForUpdate()->firstOrFail();
            $access->checkTarget($target);
            $roles = $access->roles($data['role_ids']);
            $previous = $target->user->roles->pluck('ulid')->all();
            $target->user->syncRoles($roles);
            $access->record('staff.roles_updated', $target, old: ['role_ids' => $previous], new: ['role_ids' => $data['role_ids']]);

            return new StaffResource($target->load('user.roles'));
        });
    }
}
