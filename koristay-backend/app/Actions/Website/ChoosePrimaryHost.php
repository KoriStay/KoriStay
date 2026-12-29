<?php

namespace App\Actions\Website;

use App\Actions\Access\WorkspaceAccess;
use App\Enums\WebsiteDomainStatus;
use App\Models\WebsiteDomain;
use App\Support\CustomDomain;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Lorisleiva\Actions\Concerns\AsAction;

/** With or without www. The other active hosts and the subdomain redirect to it. */
class ChoosePrimaryHost
{
    use AsAction;

    public function asController(Request $request, string $domain): AnonymousResourceCollection
    {
        WorkspaceAccess::only($request, []);
        WorkspaceAccess::change($request, 'website.publish', function (WorkspaceAccess $access) use ($domain) {
            ManageWebsiteDomains::ensureEditor($access);
            $host = WebsiteDomain::query()->where('ulid', $domain)->firstOrFail();
            abort_unless($host->status === WebsiteDomainStatus::Active, 409, 'This host is not active yet.');
            CustomDomain::settlePrimary($access->tenant, $access->actor, $host);
        });

        return ManageWebsiteDomains::list();
    }
}
