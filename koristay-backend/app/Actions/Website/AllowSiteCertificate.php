<?php

namespace App\Actions\Website;

use App\Enums\WebsiteDomainStatus;
use App\Models\Scopes\TenantScope;
use App\Models\WebsiteDomain;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The proxy asks this before it gets a certificate for a custom domain. Otherwise anyone could point any domain at
 * the server and use up the issuer's limits. The proxy cannot send headers, so its secret is part of the path.
 */
class AllowSiteCertificate
{
    use AsAction;

    public function asController(Request $request, string $token): Response
    {
        $host = $request->query('domain');
        // The path always holds a token, so an empty secret matches nothing.
        abort_unless(hash_equals((string) config('app.sites_tls_token'), $token) && is_string($host), 404);
        abort_unless(WebsiteDomain::withoutGlobalScope(TenantScope::class)->where('host', strtolower($host))
            ->whereIn('status', [WebsiteDomainStatus::DnsVerified, WebsiteDomainStatus::SslPending, WebsiteDomainStatus::Active])->exists(), 404);

        return response()->noContent();
    }
}
