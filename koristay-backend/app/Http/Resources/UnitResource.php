<?php

namespace App\Http\Resources;

use App\Models\Amenity;
use App\Models\Unit;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * Unit as staff see it in the ERP: the public fields plus internal ones.
 *
 * @mixin Unit
 */
class UnitResource extends PublicUnitResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...Arr::except(parent::toArray($request), 'photos'),
            'amenity_list' => $this->amenityList->map(fn (Amenity $amenity) => ['id' => $amenity->ulid, ...AmenityResource::brief($amenity)]),
            'is_published' => $this->is_published,
            'photos' => MediaResource::collection($this->whenLoaded('photos')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
