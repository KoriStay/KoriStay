<?php

namespace App\Actions\Admin;

use App\Enums\TenantMemberStatus;
use App\Enums\TenantStatus;
use App\Enums\UserStatus;
use App\Http\Resources\AdminTenantResource;
use App\Models\Tenant;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class TransferOwnership
{
    use AsAction;

    public function rules(): array
    {
        return [
            'current_owner_id' => ['required', 'ulid'],
            'new_owner_id' => ['required', 'ulid', 'different:current_owner_id'],
        ];
    }

    public function asController(ActionRequest $request, string $tenant): AdminTenantResource
    {
        $updated = TenantAdministration::locked($tenant, function (Tenant $workspace) use ($request) {
            abort_unless($workspace->status === TenantStatus::Active, 409, 'The workspace must be active.');
            $members = $workspace->memberships()->where('status', TenantMemberStatus::Active);
            $owner = (clone $members)->where('is_owner', true)->lockForUpdate()->first();
            abort_unless($owner && $owner->user->ulid === $request->validated('current_owner_id'), 409, 'The current owner has changed.');
            $target = $members->whereHas('user', fn ($q) => $q->where('ulid', $request->validated('new_owner_id'))
                ->where('status', UserStatus::Active)->whereNotNull('email_verified_at'))
                ->lockForUpdate()->firstOrFail();

            foreach ([$owner, $target] as $member) {
                $member->user->roles()->detach();
                $member->user->permissions()->detach();
                $member->propertyMembers()->delete();
            }
            // Former owners remain members without delegated permissions or property access.
            $owner->forceFill(['is_owner' => false, 'property_access' => 'selected'])->save();
            $target->forceFill(['is_owner' => true, 'property_access' => 'all'])->save();
            TenantAdministration::record($workspace, $request->user(), 'tenant.ownership_transferred', [
                'previous_owner' => $owner->user->ulid,
                'new_owner' => $target->user->ulid,
            ]);
        });

        return AdminTenantResource::fromTenant($updated);
    }
}
