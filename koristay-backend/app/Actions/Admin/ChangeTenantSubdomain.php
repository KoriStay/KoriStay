<?php

namespace App\Actions\Admin;

use App\Actions\Access\WorkspaceAccess;
use App\Http\Resources\AdminTenantResource;
use App\Models\ActivityLog;
use App\Models\Tenant;
use App\Support\SiteHost;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

class ChangeTenantSubdomain
{
    use AsAction;

    /** The old address stops working at once and is not redirected, so it is free for another workspace. */
    public function asController(Request $request, string $tenant): AdminTenantResource
    {
        WorkspaceAccess::only($request, ['subdomain']);
        $data = $request->validate([
            'subdomain' => ['required', 'string', 'regex:'.SiteHost::PATTERN, Rule::notIn(SiteHost::RESERVED)],
        ], ['subdomain.regex' => 'Use 3 to 63 lowercase letters or digits.', 'subdomain.not_in' => 'This subdomain is reserved.']);

        $updated = TenantAdministration::locked($tenant, function (Tenant $workspace) use ($request, $data) {
            $old = $workspace->subdomain;
            if ($old === $data['subdomain']) {
                return;
            }
            $taken = ValidationException::withMessages(['subdomain' => ['This subdomain is already in use.']]);
            if (Tenant::withTrashed()->where('subdomain', $data['subdomain'])->exists()) {
                throw $taken;
            }
            try {
                $workspace->forceFill(['subdomain' => $data['subdomain']])->save();
            } catch (UniqueConstraintViolationException) {
                throw $taken;
            }
            ActivityLog::record('tenant.subdomain_changed', $request->user(), $workspace, $workspace->id,
                old: ['subdomain' => $old], new: ['subdomain' => $data['subdomain']]);
        });

        return AdminTenantResource::fromTenant($updated);
    }
}
