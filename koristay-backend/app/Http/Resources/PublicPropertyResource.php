<?php

namespace App\Http\Resources;

use App\Models\Amenity;
use App\Models\Property;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A property as guests see it, with the website's texts for it. The property's own contact details and internal
 * description stay in the console; guests reach the villa through the website's contact.
 *
 * @mixin Property
 */
class PublicPropertyResource extends JsonResource
{
    /**
     * @param  array<string, array{id: ?string, en: ?string}>  $texts
     */
    public function __construct(Property $property, private readonly array $texts)
    {
        parent::__construct($property);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'name' => $this->name,
            'slug' => $this->slug,
            'type' => $this->type,
            'address' => [
                'street' => $this->address,
                'city' => $this->city,
                'province' => $this->province,
                'postal_code' => $this->postal_code,
                'country_code' => $this->country_code,
            ],
            'coordinates' => $this->latitude !== null && $this->longitude !== null
                ? ['latitude' => (float) $this->latitude, 'longitude' => (float) $this->longitude] : null,
            'timezone' => $this->timezone,
            'check_in_time' => $this->check_in_time ? substr($this->check_in_time, 0, 5) : null,
            'check_out_time' => $this->check_out_time ? substr($this->check_out_time, 0, 5) : null,
            'amenity_list' => $this->amenityList->map(fn (Amenity $amenity) => [...AmenityResource::brief($amenity), 'show_on_home' => (bool) $amenity->pivot->show_on_home]),
            ...$this->texts,
        ];
    }
}
