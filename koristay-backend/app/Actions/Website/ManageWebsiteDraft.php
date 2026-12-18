<?php

namespace App\Actions\Website;

use App\Actions\Access\WorkspaceAccess;
use App\Http\Resources\WebsiteResource;
use App\Models\Website;
use App\Support\WebsiteContent;
use App\Support\WebsiteEditor;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The editor saves the whole draft about a second after typing stops. Saves are not logged one by one; changing
 * the template and discarding the draft are.
 */
class ManageWebsiteDraft
{
    use AsAction;

    public const MAX_BYTES = 1024 * 1024;

    public function asController(Request $request): WebsiteResource
    {
        if ($request->isMethod('get')) {
            $access = WorkspaceAccess::current($request);
            abort_unless($access->visibility()->all(), 403, 'Website editors need access to every property.');

            return new WebsiteResource(Website::query()->first() ?? WebsiteEditor::fresh($access));
        }

        $discard = $request->isMethod('delete');
        WorkspaceAccess::only($request, $discard ? ['revision'] : ['revision', 'content']);
        abort_if(strlen($request->getContent()) > self::MAX_BYTES, 413, 'The website content is too large.');
        $data = $request->validate(['revision' => ['required', 'integer', 'min:0'], ...($discard ? [] : ['content' => ['required', 'array']])]);

        return new WebsiteResource(WorkspaceAccess::change($request, 'website.update', function (WorkspaceAccess $access) use ($data, $discard) {
            $website = WebsiteEditor::open($access);
            WebsiteEditor::expect($website, $data['revision']);
            $checker = new WebsiteContent;

            if ($discard) {
                $live = $website->exists ? $website->live : null;
                abort_unless($live, 409, 'Nothing has been published yet.');
                WebsiteEditor::save($website, $access, $checker->normalize($live->content), $checker->mediaIds(), null);
                $access->record('website.draft_discarded', $website, new: ['version' => $live->number]);

                return $website;
            }

            $content = $checker->normalize($data['content']);
            // Adding, removing and moving sections and pages arrives with phase 3B, together with the plan rules.
            if (WebsiteContent::layout($content) !== WebsiteContent::layout($website->draft)) {
                throw ValidationException::withMessages(['content.pages' => ['Adding, removing or moving pages and sections is not available yet.']]);
            }
            if ($website->exists && WebsiteContent::canonical($content) === WebsiteContent::canonical($website->draft)) {
                return $website;
            }
            $template = $website->draft['template'];
            WebsiteEditor::save($website, $access, $content, $checker->mediaIds(), $website->draft_restored_from);
            if ($template !== $content['template']) {
                $access->record('website.template_changed', $website, old: ['template' => $template], new: ['template' => $content['template']]);
            }

            return $website;
        }));
    }
}
