<?php

namespace App\Actions\Website;

use App\Enums\TenantStatus;
use App\Enums\WebsiteDomainFailure;
use App\Enums\WebsiteDomainStatus;
use App\Models\ActivityLog;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\WebsiteDomain;
use App\Notifications\OwnerDomainFailed;
use App\Support\CustomDomain;
use App\Support\SiteHost;
use App\Support\SiteProbe;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/** Waits for the certificates of verified hosts, then lets guests use them. */
class ActivateWebsiteDomains implements ShouldBeUnique
{
    use AsAction;

    /** websites:check-domains tries again, with growing pauses. */
    public int $jobTries = 1;

    public int $jobTimeout = 60;

    public int $jobUniqueFor = 600;

    public function getJobUniqueId(int $tenantId): string
    {
        return (string) $tenantId;
    }

    public function handle(int $tenantId): void
    {
        $tenant = Tenant::query()->where('status', TenantStatus::Active)->find($tenantId);
        if ($tenant === null) {
            return;
        }
        $hosts = fn (): Builder => WebsiteDomain::withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenantId);
        $hosts()->where('status', WebsiteDomainStatus::DnsVerified)
            ->update(['status' => WebsiteDomainStatus::SslPending, 'checks_until' => now()->addHours(CustomDomain::HTTPS_HOURS)]);

        // A certificate can take many seconds, so nothing is locked yet. The website may still remember the primary
        // host from a minute ago, so any host of this workspace will do.
        $known = [SiteHost::subdomain($tenant), ...$hosts()->pluck('host')];
        $probe = app(SiteProbe::class);
        $ready = $hosts()->where('status', WebsiteDomainStatus::SslPending)->get()
            ->mapWithKeys(fn (WebsiteDomain $domain) => [$domain->id => in_array($probe->redirect($domain->host), $known, true)]);
        if ($ready->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($hosts, $ready, $tenantId) {
            // The same order as WorkspaceAccess::change(). The domain may have been removed or disabled in the meantime.
            $tenant = Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();
            $failed = [];
            foreach ($hosts()->where('status', WebsiteDomainStatus::SslPending)->whereKey($ready->keys())->lockForUpdate()->orderBy('www')->get() as $domain) {
                if ($ready[$domain->id]) {
                    $domain->forceFill(['status' => WebsiteDomainStatus::Active, 'checked_at' => now(), 'checks_until' => null])->save();
                    ActivityLog::record('website.domain_activated', null, $domain, $tenantId, new: ['host' => $domain->host]);
                } elseif ($domain->checks_until->isPast()) {
                    CustomDomain::fail($domain, WebsiteDomainFailure::Ssl);
                    $failed[] = $domain;
                } else {
                    $domain->forceFill(['checked_at' => now()])->save();
                }
            }
            CustomDomain::settlePrimary($tenant);
            OwnerDomainFailed::send($tenant, $failed);
        });
    }

    /** Pauses grow from 10 minutes to an hour, counted from the first attempt. */
    public static function due(WebsiteDomain $domain): bool
    {
        if ($domain->status === WebsiteDomainStatus::DnsVerified) {
            return true;
        }
        $waited = $domain->checks_until->subHours(CustomDomain::HTTPS_HOURS)->diffInMinutes($domain->checked_at);

        // The scheduler comes every 10 minutes, so half of that keeps a pause from growing by a whole round.
        return $domain->checked_at->addMinutes((int) max(min($waited, 60) - 5, 0))->isPast();
    }
}
