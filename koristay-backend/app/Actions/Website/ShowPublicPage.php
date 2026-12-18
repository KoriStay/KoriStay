<?php

namespace App\Actions\Website;

use App\Support\PublicWebsite;
use App\Support\WebsiteContract;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * One page of the villa website with the photos and properties its sections show. Guests get the visible sections;
 * the preview also gets hidden ones, so the editor can show them again without reloading. Units come from
 * /public/units, which the page may need on any visit.
 */
class ShowPublicPage
{
    use AsAction;

    public function asController(Request $request, ?string $slug = null): JsonResponse
    {
        $site = PublicWebsite::read($request) ?? abort(404, 'This website has not been published yet.');
        $page = collect($site->content['pages'])->firstWhere('slug', $slug ?? '') ?? abort(404, 'Not found.');
        $contract = WebsiteContract::get()['sections'];
        $photos = [];
        $sections = [];
        foreach ($page['sections'] as $section) {
            if ($section['visible'] || $site->preview()) {
                $sections[] = $site->section($section, $photos);
            }
        }
        $properties = collect($sections)->contains(fn (array $section) => in_array('properties', $contract[$section['type']]['data'], true));

        return $site->respond([
            'id' => $page['id'],
            'slug' => $page['slug'],
            'title' => $page['title'],
            'seo_title' => $page['seo_title'],
            'seo_description' => $page['seo_description'],
            'sections' => $sections,
            'media' => $site->photos($photos, $request),
            'properties' => $properties ? $site->propertyList($request) : [],
        ]);
    }
}
