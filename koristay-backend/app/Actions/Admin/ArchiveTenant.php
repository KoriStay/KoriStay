<?php

namespace App\Actions\Admin;

use App\Http\Resources\AdminTenantResource;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsAction;

class ArchiveTenant
{
    use AsAction;

    public function asController(Request $request, string $tenant): AdminTenantResource
    {
        $restore = $request->routeIs('admin.tenants.restore');
        $updated = TenantAdministration::locked($tenant, function (Tenant $workspace) use ($request, $restore) {
            if ($restore) {
                $workspace->restore();
            } else {
                $workspace->invitations()->whereNull('accepted_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);
                $workspace->delete();
            }
            TenantAdministration::record($workspace, $request->user(), $restore ? 'tenant.restored' : 'tenant.archived');
        }, archived: $restore);

        return AdminTenantResource::fromTenant($updated);
    }
}
