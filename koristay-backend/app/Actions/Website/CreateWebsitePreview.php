<?php

namespace App\Actions\Website;

use App\Actions\Access\WorkspaceAccess;
use App\Support\WebsitePreview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsAction;

/** A token for the editor's preview frame. The editor asks for a new one before the old one expires. */
class CreateWebsitePreview
{
    use AsAction;

    public function asController(Request $request): JsonResponse
    {
        WorkspaceAccess::only($request, []);
        $access = WorkspaceAccess::current($request);
        abort_unless($access->visibility()->all(), 403, 'Website editors need access to every property.');
        $preview = WebsitePreview::issue($access->tenant);

        return response()->json(['data' => [
            'token' => $preview['token'],
            'expires_at' => $preview['expires_at'],
        ]])->header('Cache-Control', 'private, no-store');
    }
}
