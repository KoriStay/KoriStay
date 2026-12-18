<?php

namespace App\Actions\Website;

use App\Actions\Access\WorkspaceAccess;
use App\Http\Resources\WebsiteResource;
use App\Http\Resources\WebsiteVersionResource;
use App\Models\WebsiteVersion;
use App\Support\WebsiteContent;
use App\Support\WebsiteEditor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Lorisleiva\Actions\Concerns\AsAction;

class ManageWebsiteVersions
{
    use AsAction;

    /**
     * Lists published versions, newest first. Restoring copies an old version into the draft; it is published like any
     * other draft. Prices, availability, unit photos and property details always come from the current data.
     */
    public function asController(Request $request, ?string $version = null): AnonymousResourceCollection|WebsiteResource
    {
        if ($version === null) {
            $perPage = WorkspaceAccess::pageSize($request);
            abort_unless(WorkspaceAccess::current($request)->visibility()->all(), 403, 'Website editors need access to every property.');

            return WebsiteVersionResource::collection(WebsiteVersion::query()->with('publisher')->orderByDesc('number')->paginate($perPage));
        }

        WorkspaceAccess::only($request, ['revision']);
        $revision = $request->validate(['revision' => ['required', 'integer', 'min:0']])['revision'];

        return new WebsiteResource(WorkspaceAccess::change($request, 'website.update', function (WorkspaceAccess $access) use ($version, $revision) {
            $website = WebsiteEditor::open($access);
            $source = $website->exists ? $website->versions()->where('ulid', $version)->firstOrFail() : abort(404);
            WebsiteEditor::expect($website, $revision);
            $checker = new WebsiteContent;
            WebsiteEditor::save($website, $access, $checker->normalize($source->content), $checker->mediaIds(), $source->number);
            $access->record('website.version_restored', $website, new: ['version' => $source->number]);

            return $website;
        }));
    }
}
