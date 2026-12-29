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
use App\Notifications\OwnerDomainFailed;
use App\Support\CustomDomain;
use App\Support\Dns;
use App\Support\SiteHost;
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

    public string $commandDescription = 'Check the DNS and certificates of custom domains';

    /** Between two looks at a host that works. */
    private const ACTIVE_HOURS = 24;

    /**
     * Looks up the workspace's hosts and stores the result. The scheduler only checks pending hosts, and active ones
     * once a day. A person who asks also rechecks the others, and gets another 72 hours of scheduled checks.
     */
    public function handle(int $tenantId, ?User $actor = null): void
    {
        $hosts = fn (): Builder => WebsiteDomain::withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenantId);
        $open = fn (): Builder => $actor ? $hosts()->where('status', '!=', WebsiteDomainStatus::Disabled) : $hosts()->where(self::scheduled(...));

        // DNS can take seconds to answer, so nothing is locked yet.
        $dns = app(Dns::class);
        $results = $open()->get()->mapWithKeys(fn (WebsiteDomain $domain) => [$domain->id => [$domain->status, $domain->status === WebsiteDomainStatus::Active
            ? CustomDomain::checkAddress($domain, $dns) : CustomDomain::check($domain, $dns)]]);

        DB::transaction(function () use ($open, $results, $tenantId, $actor) {
            // The same order as WorkspaceAccess::change(). The domain may have been removed in the meantime.
            $tenant = Tenant::query()->whereKey($tenantId)->lockForUpdate()->first();
            $failed = [];
            foreach ($open()->whereKey($results->keys())->lockForUpdate()->orderBy('www')->get() as $domain) {
                [$status, $failure] = $results[$domain->id];
                if ($domain->status !== $status) {
                    // Another check was faster, and this answer may not fit the new status.
                    continue;
                }
                if ($status !== WebsiteDomainStatus::Active) {
                    $this->verify($domain, $failure, $actor);
                } elseif (! $this->keep($domain, $failure, $actor)) {
                    $failed[] = $domain;
                }
            }
            if ($failed !== []) {
                CustomDomain::settlePrimary($tenant, $actor);
                OwnerDomainFailed::send($tenant, $failed);
            }
        });

        // Without waiting for the next pause when a person asks.
        if ($hosts()->whereIn('status', [WebsiteDomainStatus::DnsVerified, ...$actor ? [WebsiteDomainStatus::SslPending] : []])->exists()) {
            ActivateWebsiteDomains::dispatch($tenantId);
        }
    }

    private function verify(WebsiteDomain $domain, ?WebsiteDomainFailure $failure, ?User $actor): void
    {
        // No answer says nothing about the records, so a verified host stays verified.
        if (in_array($domain->status, [WebsiteDomainStatus::DnsVerified, WebsiteDomainStatus::SslPending], true) && in_array($failure, [null, WebsiteDomainFailure::Lookup], true)) {
            return;
        }
        if ($failure === null) {
            try {
                DB::transaction(fn () => $domain->forceFill([
                    'status' => WebsiteDomainStatus::DnsVerified, 'failure' => null, 'checked_at' => now(), 'verified_at' => now(), 'checks_until' => null,
                ])->save());
                ActivityLog::record('website.domain_verified', $actor, $domain, $domain->tenant_id, new: ['host' => $domain->host]);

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

    /** An active host gets some days to point back to KoriStay. False when that time is over. */
    private function keep(WebsiteDomain $domain, ?WebsiteDomainFailure $failure, ?User $actor): bool
    {
        if ($failure !== null && $domain->checks_until?->isPast()) {
            CustomDomain::fail($domain, WebsiteDomainFailure::Dns, $actor);

            return false;
        }
        $domain->forceFill([
            'failure' => $failure, 'checked_at' => now(),
            'checks_until' => $failure === null ? null : $domain->checks_until ?? now()->addDays(CustomDomain::GRACE_DAYS),
        ])->save();

        return true;
    }

    /** Pending hosts for 72 hours, and active hosts that nobody looked at for a day. */
    private static function scheduled(Builder $query): void
    {
        $query->where(fn (Builder $pending) => $pending->where('status', WebsiteDomainStatus::Pending)->where('checks_until', '>', now()))
            ->orWhere(fn (Builder $active) => $active->where('status', WebsiteDomainStatus::Active)->where('checked_at', '<=', now()->subHours(self::ACTIVE_HOURS)));
    }

    public function asController(Request $request, string $domain): AnonymousResourceCollection
    {
        WorkspaceAccess::only($request, []);
        $access = WorkspaceAccess::current($request);
        ManageWebsiteDomains::ensureEditor($access);
        WebsiteDomain::query()->where('ulid', $domain)->firstOrFail();
        abort_if(SiteHost::addresses() === [], 503, 'Custom domains are not available yet.');
        $this->handle($access->tenant->id, $access->actor);

        return ManageWebsiteDomains::list();
    }

    public function asCommand(Command $command): void
    {
        // Without the server's addresses every domain would look wrong.
        if (SiteHost::addresses() === []) {
            $command->warn('SITES_IPS is not set, so no domain was checked.');

            return;
        }
        $domains = fn (): Builder => WebsiteDomain::withoutGlobalScope(TenantScope::class)
            ->whereHas('tenant', fn (Builder $tenant) => $tenant->where('status', TenantStatus::Active));

        $domains()->whereIn('status', [WebsiteDomainStatus::DnsVerified, WebsiteDomainStatus::SslPending])->get()
            ->filter(ActivateWebsiteDomains::due(...))->unique('tenant_id')
            ->each(fn (WebsiteDomain $domain) => ActivateWebsiteDomains::dispatch($domain->tenant_id));

        $tenants = $domains()->where(self::scheduled(...))->distinct()->pluck('tenant_id');
        foreach ($tenants as $tenantId) {
            // One broken domain must not stop the others.
            rescue(fn () => $this->handle($tenantId));
        }
        $command->info("Checked the domains of {$tenants->count()} workspace(s).");
    }
}
