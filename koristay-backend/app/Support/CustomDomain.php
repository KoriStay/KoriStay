<?php

namespace App\Support;

use App\Enums\WebsiteDomainFailure;
use App\Enums\WebsiteDomainStatus;
use App\Models\ActivityLog;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WebsiteDomain;

/** The rules for a workspace's own domain, and the DNS records its owner has to add. */
final class CustomDomain
{
    /** After this long only a person restarts the checks. */
    public const CHECK_HOURS = 72;

    /** A certificate that is not there by then needs the owner's help. */
    public const HTTPS_HOURS = 24;

    /** How long an active host may point somewhere else before it stops. */
    public const GRACE_DAYS = 3;

    private const PATTERN = '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])$/';

    /** The domain in lowercase punycode without www, or null when it is not a domain name. */
    public static function normalize(string $input): ?string
    {
        $name = rtrim(trim($input), '.');
        $ascii = $name === '' ? false : idn_to_ascii($name, IDNA_NONTRANSITIONAL_TO_ASCII | IDNA_USE_STD3_RULES, INTL_IDNA_VARIANT_UTS46);
        $domain = preg_replace('/^www\./', '', (string) $ascii);

        // DNS names end at 253 characters, and the TXT record adds a label in front.
        return strlen($domain) <= 243 && preg_match(self::PATTERN, $domain) ? $domain : null;
    }

    /** @return list<array{type: string, name: string, value: string}> */
    public static function records(WebsiteDomain $domain): array
    {
        $records = [['type' => 'TXT', 'name' => self::proofName($domain), 'value' => self::proof($domain)]];
        if ($domain->www) {
            return [...$records, ['type' => 'CNAME', 'name' => $domain->host, 'value' => SiteHost::target()]];
        }
        foreach (SiteHost::addresses() as $address) {
            $records[] = ['type' => str_contains($address, ':') ? 'AAAA' : 'A', 'name' => $domain->host, 'value' => $address];
        }

        return $records;
    }

    /** What still keeps a host from being verified, or null when its records are right. */
    public static function check(WebsiteDomain $domain, Dns $dns): ?WebsiteDomainFailure
    {
        $texts = $dns->txt(self::proofName($domain));
        if ($texts === null) {
            return WebsiteDomainFailure::Lookup;
        }
        if (! in_array(self::proof($domain), array_map(trim(...), $texts), true)) {
            return WebsiteDomainFailure::Ownership;
        }

        return self::checkAddress($domain, $dns);
    }

    /** Active hosts only need this part, because owners may remove the TXT record once it has done its work. */
    public static function checkAddress(WebsiteDomain $domain, Dns $dns): ?WebsiteDomainFailure
    {
        $addresses = $dns->addresses($domain->host);
        if ($addresses === null) {
            return WebsiteDomainFailure::Lookup;
        }

        // One leftover address elsewhere sends part of the guests, or the certificate check, to another server.
        return $addresses === [] || array_diff(SiteHost::canonical($addresses), SiteHost::addresses()) !== [] ? WebsiteDomainFailure::Address : null;
    }

    /** The domain that a host and its www version share. */
    public static function name(WebsiteDomain $domain): string
    {
        return $domain->www ? substr($domain->host, 4) : $domain->host;
    }

    public static function fail(WebsiteDomain $domain, WebsiteDomainFailure $reason, ?User $actor = null): void
    {
        $domain->forceFill(['status' => WebsiteDomainStatus::Failing, 'failure' => $reason, 'checked_at' => now(), 'checks_until' => null])->save();
        ActivityLog::record('website.domain_failed', $actor, $domain, $domain->tenant_id, new: ['host' => $domain->host, 'reason' => $reason->value]);
    }

    /**
     * Keeps one active host as the primary host, or the subdomain when none is active. The current one stays unless
     * someone chooses another. Runs inside the transaction that locked the workspace and changed a status.
     */
    public static function settlePrimary(Tenant $tenant, ?User $actor = null, ?WebsiteDomain $choice = null): void
    {
        $hosts = WebsiteDomain::withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenant->id)->orderBy('www')->get();
        $active = $hosts->where('status', WebsiteDomainStatus::Active);
        $current = $hosts->firstWhere('is_primary', true);
        $next = $active->find($choice ?? $current) ?? $active->first();
        if ($next?->id === $current?->id) {
            return;
        }
        // One at a time, because the database allows only one.
        $current?->forceFill(['is_primary' => false])->save();
        $next?->forceFill(['is_primary' => true])->save();
        ActivityLog::record('website.primary_host_changed', $actor, $next ?? $current, $tenant->id,
            old: ['host' => $current->host ?? SiteHost::subdomain($tenant)], new: ['host' => $next->host ?? SiteHost::subdomain($tenant)]);
    }

    private static function proofName(WebsiteDomain $domain): string
    {
        return '_koristay.'.self::name($domain);
    }

    private static function proof(WebsiteDomain $domain): string
    {
        return 'koristay-verification='.$domain->token;
    }
}
