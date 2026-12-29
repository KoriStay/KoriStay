<?php

namespace App\Actions\Admin;

use App\Actions\Access\WorkspaceAccess;
use App\Enums\WebsiteDomainStatus;
use App\Http\Resources\AdminDomainResource;
use App\Models\ActivityLog;
use App\Models\Tenant;
use App\Support\CustomDomain;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/** Turns off an abused domain with its www version, or lets the workspace verify it again from the start. */
class DisableDomain
{
    use AsAction;

    public function asController(Request $request, string $domain): AnonymousResourceCollection
    {
        WorkspaceAccess::only($request, []);
        $enable = $request->routeIs('admin.domains.enable');
        $tenantId = ListDomains::query()->where('ulid', $domain)->firstOrFail()->tenant_id;
        $hosts = fn () => ListDomains::query()->where('tenant_id', $tenantId)->orderBy('www');

        try {
            DB::transaction(function () use ($request, $domain, $enable, $tenantId, $hosts) {
                $tenant = Tenant::withTrashed()->whereKey($tenantId)->lockForUpdate()->firstOrFail();
                $subject = $hosts()->where('ulid', $domain)->firstOrFail();
                $changed = $hosts()->where('status', $enable ? '=' : '!=', WebsiteDomainStatus::Disabled)->lockForUpdate()->get()
                    ->each(fn ($host) => $host->forceFill([
                        'status' => $enable ? WebsiteDomainStatus::Pending : WebsiteDomainStatus::Disabled, 'failure' => null, 'verified_at' => null,
                        'checks_until' => $enable ? now()->addHours(CustomDomain::CHECK_HOURS) : null,
                    ])->save());
                if ($changed->isEmpty()) {
                    return;
                }
                ActivityLog::record($enable ? 'website.domain_enabled' : 'website.domain_disabled', $request->user(), $subject, $tenantId, new: ['host' => CustomDomain::name($subject)]);
                CustomDomain::settlePrimary($tenant, $request->user());
            });
        } catch (UniqueConstraintViolationException) {
            // This workspace only typed the domain.
            abort(409, 'Another workspace verified this domain. Turn it off there.');
        }

        return AdminDomainResource::collection($hosts()->get());
    }
}
