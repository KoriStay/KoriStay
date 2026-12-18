<?php

namespace App\Actions\Property;

use App\Http\Resources\PublicPropertyResource;
use App\Support\PublicWebsite;
use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsAction;

/** A property page of the villa website. Its texts come from the published website, or the draft in a preview. */
class ShowPublicProperty
{
    use AsAction;

    public function asController(Request $request, string $slug): PublicPropertyResource
    {
        $property = PublicWebsite::properties()->where('slug', $slug)->firstOrFail();
        $site = PublicWebsite::read($request);

        return new PublicPropertyResource($property, PublicWebsite::texts($site?->content, $property->ulid));
    }
}
