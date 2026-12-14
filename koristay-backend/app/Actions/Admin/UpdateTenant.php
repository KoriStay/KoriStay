<?php

namespace App\Actions\Admin;

use App\Http\Resources\AdminTenantResource;
use App\Models\Tenant;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

class UpdateTenant
{
    use AsAction;

    public function asController(Request $request, string $tenant): AdminTenantResource
    {
        $updated = TenantAdministration::locked($tenant, function (Tenant $workspace) use ($request) {
            $profile = $request->validate([...TenantProfile::rules($workspace), 'owner_email' => ['missing']]);
            try {
                $workspace->update($profile);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['slug' => ['This workspace slug is already in use.']]);
            }
            if ($workspace->wasChanged()) {
                TenantAdministration::record($workspace, $request->user(), 'tenant.updated', ['fields' => array_keys($workspace->getChanges())]);
            }
        });

        return AdminTenantResource::fromTenant($updated);
    }
}
