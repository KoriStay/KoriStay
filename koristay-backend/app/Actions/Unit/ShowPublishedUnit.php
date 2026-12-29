<?php

namespace App\Actions\Unit;

use App\Enums\MediaStatus;
use App\Http\Resources\PublicUnitResource;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Lorisleiva\Actions\Concerns\AsAction;

/** A unit page of the villa website, with every photo that is ready. */
class ShowPublishedUnit
{
    use AsAction;

    public function asController(string $slug): PublicUnitResource
    {
        return new PublicUnitResource(Unit::query()->where('is_published', true)->where('slug', $slug)
            ->with(['property:id,tenant_id,ulid', 'amenityList', 'photos' => fn (BelongsToMany $photos) => $photos->where('status', MediaStatus::Ready)->where('is_public', true)])
            ->firstOrFail());
    }
}
