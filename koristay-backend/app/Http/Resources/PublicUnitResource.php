<?php

namespace App\Http\Resources;

use App\Models\Unit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Unit as guests see it on a villa website.
 *
 * @mixin Unit
 */
class PublicUnitResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'base_price' => $this->base_price,
            'weekend_price' => $this->weekend_price,
            'min_nights' => $this->min_nights,
            'max_guests' => $this->max_guests,
            // Names only, for apps that do not read amenity_list yet.
            'amenities' => $this->amenityList->pluck('name_id'),
            'amenity_list' => $this->amenityList->map(AmenityResource::brief(...)),
            'property_id' => $this->property?->ulid,
            // In the list only the cover; on the unit page every photo, the cover first.
            'photos' => PublicMediaResource::collection($this->whenLoaded('photos')),
        ];
    }
}
