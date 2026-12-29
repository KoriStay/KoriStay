<?php

namespace App\Support;

use App\Enums\TenantStatus;
use App\Enums\WebsiteDomainStatus;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\WebsiteDomain;

/**
 * Where each villa website lives: {subdomain}.{sites_domain}, or its own domain once that is active. The villa website's server asks which workspace a
 * host belongs to, and redirects hosts that are not the workspace's primary host.
 */
final class SiteHost
{
    /** Platform addresses that no workspace may take. */
    public const RESERVED = ['www', 'app', 'api', 'admin', 'preview', 'demo', 'mail', 'status', 'blog', 'help', 'sites'];

    /** Lowercase letters and digits, so every subdomain is also a valid DNS label. */
    public const PATTERN = '/^[a-z0-9]{3,63}$/';

    public static function domain(): string
    {
        return config('app.sites_domain');
    }

    /** Where the www version of a workspace's own domain points. Unlike a subdomain, it never changes hands. */
    public static function target(): string
    {
        return 'sites.'.self::domain();
    }

    /** @return list<string> The public addresses of the server behind every villa website. */
    public static function addresses(): array
    {
        return self::canonical(config('app.sites_ips'));
    }

    /**
     * IPv6 has several spellings for one address.
     *
     * @param  list<string>  $addresses
     * @return list<string>
     */
    public static function canonical(array $addresses): array
    {
        return array_map(fn (string $address) => inet_ntop(inet_pton($address)), $addresses);
    }

    /** Always works, but guests are redirected to the workspace's own domain when that is the primary host. */
    public static function subdomain(Tenant $tenant): string
    {
        return $tenant->subdomain.'.'.self::domain();
    }

    public static function primary(Tenant $tenant): string
    {
        return WebsiteDomain::withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenant->id)->where('is_primary', true)->value('host')
            ?? self::subdomain($tenant);
    }

    /** A free subdomain for a new workspace: its slug without hyphens, numbered when taken, reserved or too short. */
    public static function suggest(string $slug): string
    {
        $base = substr((string) preg_replace('/[^a-z0-9]/', '', strtolower($slug)), 0, 60);
        // Archived workspaces keep their subdomain, because they can be restored.
        $taken = Tenant::withTrashed()->where('subdomain', 'like', $base.'%')->pluck('subdomain')->flip();
        for ($n = 1; ; $n++) {
            $name = $n === 1 ? $base : $base.$n;
            if (preg_match(self::PATTERN, $name) && ! in_array($name, self::RESERVED, true) && ! isset($taken[$name])) {
                return $name;
            }
        }
    }

    /** The active workspace a host belongs to. The host may carry a port or a trailing dot, in any case. */
    public static function tenant(string $host): ?Tenant
    {
        $host = rtrim((string) preg_replace('/:\d+$/', '', strtolower(trim($host))), '.');
        $suffix = '.'.self::domain();
        if (! str_ends_with($host, $suffix)) {
            // Before HTTPS is ready the website already redirects this host, which is how the certificate gets checked.
            $own = WebsiteDomain::withoutGlobalScope(TenantScope::class)->where('host', $host)
                ->whereIn('status', [WebsiteDomainStatus::SslPending, WebsiteDomainStatus::Active]);

            return Tenant::query()->whereIn('id', $own->select('tenant_id'))->where('status', TenantStatus::Active)->first();
        }
        $name = substr($host, 0, -strlen($suffix));
        // New workspaces and super admins never get a reserved name, so the lookup finds none for those.
        if (! preg_match(self::PATTERN, $name)) {
            return null;
        }

        return Tenant::query()->where('subdomain', $name)->where('status', TenantStatus::Active)->first();
    }
}
