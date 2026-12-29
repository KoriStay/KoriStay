<?php

namespace App\Actions\Website;

use App\Actions\Access\WorkspaceAccess;
use App\Enums\WebsiteDomainStatus;
use App\Http\Resources\WebsiteDomainResource;
use App\Models\Scopes\TenantScope;
use App\Models\WebsiteDomain;
use App\Support\CustomDomain;
use App\Support\SiteHost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

/** The workspace's own domain: one domain with its www version, listed as two hosts and removed together. */
class ManageWebsiteDomains
{
    use AsAction;

    public function asController(Request $request, ?string $domain = null): AnonymousResourceCollection|JsonResponse|Response
    {
        if ($request->isMethod('GET')) {
            self::ensureEditor(WorkspaceAccess::current($request));

            return self::list();
        }
        if ($request->isMethod('DELETE')) {
            WorkspaceAccess::only($request, []);
            WorkspaceAccess::change($request, 'website.publish', function (WorkspaceAccess $access) use ($domain) {
                self::ensureEditor($access);
                $removed = WebsiteDomain::query()->where('ulid', $domain)->firstOrFail();
                // Adding the domain again would undo what KoriStay turned off.
                abort_if(WebsiteDomain::query()->where('status', WebsiteDomainStatus::Disabled)->exists(), 409, 'KoriStay turned this domain off. Contact support.');
                WebsiteDomain::query()->delete();
                $access->record('website.domain_removed', $removed, old: ['host' => CustomDomain::name($removed)]);
            });

            return response()->noContent();
        }

        WorkspaceAccess::only($request, ['domain']);
        $name = CustomDomain::normalize($request->validate(['domain' => ['required', 'string', 'max:253']])['domain']);
        if ($name === null) {
            throw ValidationException::withMessages(['domain' => ['Enter only the domain name, such as villacontoh.com.']]);
        }
        if ($name === SiteHost::domain() || str_ends_with($name, '.'.SiteHost::domain())) {
            throw ValidationException::withMessages(['domain' => ['KoriStay addresses cannot be used as your own domain.']]);
        }
        abort_if(SiteHost::addresses() === [], 503, 'Custom domains are not available yet.');

        WorkspaceAccess::change($request, 'website.publish', function (WorkspaceAccess $access) use ($name) {
            self::ensureEditor($access);
            abort_if(WebsiteDomain::query()->exists(), 409, 'This workspace already has a domain. Remove it first.');
            $hosts = [$name, 'www.'.$name];
            // Only a verified host counts, so nobody can hold a domain they do not control.
            if (WebsiteDomain::withoutGlobalScope(TenantScope::class)->whereIn('host', $hosts)->whereNotIn('status', WebsiteDomainStatus::UNCLAIMED)->exists()) {
                throw ValidationException::withMessages(['domain' => ['This domain is already in use.']]);
            }
            $token = Str::random(40);
            foreach ($hosts as $i => $host) {
                $domain = (new WebsiteDomain)->forceFill([
                    'host' => $host, 'www' => $i === 1, 'token' => $token, 'status' => WebsiteDomainStatus::Pending,
                    'checks_until' => now()->addHours(CustomDomain::CHECK_HOURS),
                ]);
                $domain->save();
                if (! $domain->www) {
                    $access->record('website.domain_added', $domain, new: ['host' => $name]);
                }
            }
        });

        return self::list()->response()->setStatusCode(201);
    }

    public static function ensureEditor(WorkspaceAccess $access): void
    {
        abort_unless($access->visibility()->all(), 403, 'Website editors need access to every property.');
    }

    public static function list(): AnonymousResourceCollection
    {
        return WebsiteDomainResource::collection(WebsiteDomain::query()->orderBy('www')->get());
    }
}
