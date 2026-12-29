<?php

namespace App\Actions\Website;

use App\Actions\Access\WorkspaceAccess;
use App\Enums\TenantStatus;
use App\Enums\WebsiteDomainFailure;
use App\Enums\WebsiteDomainStatus;
use App\Models\ActivityLog;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WebsiteDomain;
use App\Support\CustomDomain;
use App\Support\Dns;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

class CheckWebsiteDomains
{
    use AsAction;

    public string $commandSignature = 'websites:check-domains';

    public string $commandDescription = 'Look up the DNS records of custom domains that are not verified yet';

    /**
     * Looks up the workspace's hosts and stores the result. The scheduler only checks pending hosts. A person who
     * asks also rechecks verified ones, and gets another 72 hours of scheduled checks.
     */
    public function handle(int $tenantId, ?User $actor = null): void
    {
        $open = fn (): Builder => WebsiteDomain::withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenantId)
            ->whereIn('status', $actor ? [WebsiteDomainStatus::Pending, WebsiteDomainStatus::DnsVerified] : [WebsiteDomainStatus::Pending]);

        // DNS can take seconds to answer, so nothing is locked yet.
        $dns = app(Dns::class);
        $results = $open()->get()->mapWithKeys(fn (WebsiteDomain $domain) => [$domain->id => CustomDomain::check($domain, $dns)]);

        DB::transaction(function () use ($open, $results, $tenantId, $actor) {
            // The same order as WorkspaceAccess::change(). The domain may have been removed in the meantime.
            Tenant::query()->whereKey($tenantId)->lockForUpdate()->first();
            foreach ($open()->whereKey($results->keys())->lockForUpdate()->get() as $domain) {
                $this->store($domain, $results[$domain->id], $actor);
            }
        });
    }

    private function store(WebsiteDomain $domain, ?WebsiteDomainFailure $failure, ?User $actor): void
    {
        $verified = $domain->status === WebsiteDomainStatus::DnsVerified;
        // No answer says nothing about the records, so a verified host stays verified.
        if ($verified && $failure === WebsiteDomainFailure::Lookup) {
            $failure = null;
        }
        if ($failure === null) {
            try {
                DB::transaction(fn () => $domain->forceFill([
                    'status' => WebsiteDomainStatus::DnsVerified, 'failure' => null, 'checked_at' => now(),
                    'verified_at' => $domain->verified_at ?? now(), 'checks_until' => null,
                ])->save());
                if (! $verified) {
                    ActivityLog::record('website.domain_verified', $actor, $domain, $domain->tenant_id, new: ['host' => $domain->host]);
                }

                return;
            } catch (UniqueConstraintViolationException) {
                $domain->refresh();
                $failure = WebsiteDomainFailure::Taken;
            }
        }
        $domain->forceFill([
            'status' => WebsiteDomainStatus::Pending, 'failure' => $failure, 'checked_at' => now(), 'verified_at' => null,
            'checks_until' => $actor ? now()->addHours(CustomDomain::CHECK_HOURS) : $domain->checks_until,
        ])->save();
    }

    public function asController(Request $request, string $domain): AnonymousResourceCollection
    {
        WorkspaceAccess::only($request, []);
        $access = WorkspaceAccess::current($request);
        ManageWebsiteDomains::ensureEditor($access);
        WebsiteDomain::query()->where('ulid', $domain)->firstOrFail();
        $this->handle($access->tenant->id, $access->actor);

        return ManageWebsiteDomains::list();
    }

    public function asCommand(Command $command): void
    {
        $tenants = WebsiteDomain::withoutGlobalScope(TenantScope::class)
            ->where('status', WebsiteDomainStatus::Pending)->where('checks_until', '>', now())
            ->whereHas('tenant', fn (Builder $tenant) => $tenant->where('status', TenantStatus::Active))
            ->distinct()->pluck('tenant_id');
        foreach ($tenants as $tenantId) {
            // One broken domain must not stop the others.
            rescue(fn () => $this->handle($tenantId));
        }
        $command->info("Checked the domains of {$tenants->count()} workspace(s).");
    }
}
