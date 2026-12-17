<?php

namespace App\Http\Resources;

use App\Models\UnitRate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A season or special dates of a unit. start_date and end_date are both nights the rate applies to.
 *
 * @mixin UnitRate
 */
class UnitRateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'unit_id' => $this->unit_id,
            'kind' => $this->kind->value,
            'name' => $this->name,
            'start_date' => $this->starts_on->toDateString(),
            'end_date' => $this->ends_on->toDateString(),
            'price' => $this->price,
            'weekend_price' => $this->weekend_price,
            'min_nights' => $this->min_nights,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
