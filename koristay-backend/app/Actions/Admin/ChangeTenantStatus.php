<?php

namespace App\Actions\Admin;

use App\Enums\TenantMemberStatus;
use App\Enums\TenantStatus;
use App\Enums\UserStatus;
use App\Http\Resources\AdminTenantResource;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsAction;

class ChangeTenantStatus
{
    use AsAction;

    public function asController(Request $request, string $tenant): AdminTenantResource
    {
        $suspend = $request->routeIs('admin.tenants.suspend');
        $updated = TenantAdministration::locked($tenant, function (Tenant $workspace) use ($suspend, $request) {
            $expected = $suspend ? TenantStatus::Active : TenantStatus::Suspended;
            abort_unless($workspace->status === $expected, 409, 'Invalid workspace status transition.');
            if (! $suspend) {
                $hasOwner = $workspace->memberships()->where('is_owner', true)->where('status', TenantMemberStatus::Active)
                    ->whereHas('user', fn ($query) => $query->where('status', UserStatus::Active)->whereNotNull('email_verified_at'))->exists();
                abort_unless($hasOwner, 409, 'An active owner is required.');
            }
            $workspace->forceFill(['status' => $suspend ? TenantStatus::Suspended : TenantStatus::Active])->save();
            TenantAdministration::record($workspace, $request->user(), $suspend ? 'tenant.suspended' : 'tenant.reactivated');
        });

        return AdminTenantResource::fromTenant($updated);
    }
}
