<?php

namespace App\Http\Resources;

use App\Models\Booking;
use Illuminate\Http\Request;

/**
 * Booking as staff see it in the ERP: the guest view plus internal fields.
 *
 * @mixin Booking
 */
class BookingResource extends PublicBookingResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'unit_name' => $this->unit->name,
            'locale' => $this->locale,
            'internal_note' => $this->internal_note,
            'property_id' => $this->unit->property?->ulid,
            'id' => $this->id,
            'source' => $this->source->value,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
