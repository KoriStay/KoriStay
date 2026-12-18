<?php

namespace App\Actions\Website;

use App\Support\PublicWebsite;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * What every page of the villa website shares: identity, template, contact, navigation and the unit order. Sections
 * come per page from ShowPublicPage.
 */
class ShowPublicSite
{
    use AsAction;

    public function asController(Request $request): JsonResponse
    {
        $site = PublicWebsite::read($request) ?? abort(404, 'This website has not been published yet.');
        $content = $site->content;

        return $site->respond([
            'version' => $site->version?->number,
            'published_at' => $site->version?->published_at,
            'preview' => $site->preview(),
            'template' => $content['template'],
            'theme' => $content['theme'],
            'brand' => $content['brand'],
            'contact' => $content['contact'],
            'legal' => $content['legal'],
            'seo' => $content['seo'],
            'pages' => array_map(fn (array $page) => [
                'id' => $page['id'], 'slug' => $page['slug'], 'title' => $page['title'],
            ], $content['pages']),
            'unit_order' => $site->unitOrder(),
            'media' => $site->photos(array_filter([$content['brand']['logo']]), $request),
        ]);
    }
}
