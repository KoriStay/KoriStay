<?php

namespace App\Actions\Website;

use App\Support\SiteHost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * For the villa website's server: which workspace a host belongs to, and the host guests should be sent to. Unknown
 * hosts get 404 and never another workspace.
 */
class ResolveSiteHost
{
    use AsAction;

    public function asController(Request $request): JsonResponse
    {
        $data = $request->validate(['host' => ['required', 'string', 'max:255']]);
        $tenant = SiteHost::tenant($data['host']);
        abort_if($tenant === null, 404, 'This site does not exist.');

        return response()->json(['data' => ['tenant' => $tenant->slug, 'primary_host' => SiteHost::primary($tenant)]]);
    }
}
