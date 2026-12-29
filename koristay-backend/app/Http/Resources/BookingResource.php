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
            'nightly_rates' => $this->nightly_rates,
            'payment' => $this->resource->money(),
            'unsettled_reason' => $this->unsettled_reason,
            'property_id' => $this->unit->property?->ulid,
            'id' => $this->id,
            'source' => $this->source->value,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    /**
     * Staff find the accounts in the workspace settings, and the charges with their own endpoint.
     *
     * @return array<string, mixed>
     */
    protected function forGuest(): array
    {
        return [];
    }

    /**
     * Staff also get the identifier to open or answer the proof, and whether it has waited too long.
     *
     * @return array<string, mixed>|null
     */
    protected function proof(): ?array
    {
        $proof = $this->resource->relationLoaded('latestProof') ? $this->resource->latestProof : $this->resource->latestProof()->first();

        return $proof ? ['id' => $proof->ulid, ...parent::proof(), 'overdue' => $proof->overdue()] : null;
    }
}
