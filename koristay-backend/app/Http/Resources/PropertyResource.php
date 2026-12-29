<?php

namespace App\Http\Resources;

use App\Models\Amenity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PropertyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'code' => $this->code,
            'name' => $this->name,
            'slug' => $this->slug,
            'type' => $this->type->value,
            'status' => $this->status->value,
            'description' => $this->description,
            'email' => $this->email,
            'phone' => $this->phone,
            'address' => $this->address,
            'city' => $this->city,
            'province' => $this->province,
            'country_code' => $this->country_code,
            'postal_code' => $this->postal_code,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'timezone' => $this->timezone,
            'check_in_time' => $this->check_in_time === null ? null : substr($this->check_in_time, 0, 5),
            'check_out_time' => $this->check_out_time === null ? null : substr($this->check_out_time, 0, 5),
            'settings' => $this->settings,
            'amenity_list' => $this->amenityList->map(fn (Amenity $amenity) => ['id' => $amenity->ulid, ...AmenityResource::brief($amenity), 'show_on_home' => (bool) $amenity->pivot->show_on_home]),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
