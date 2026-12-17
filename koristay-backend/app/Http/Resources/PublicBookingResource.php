<?php

namespace App\Http\Resources;

use App\Models\Booking;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Booking as the guest sees it after booking on a villa website.
 *
 * @mixin Booking
 */
class PublicBookingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'booking_code' => $this->booking_code,
            'status' => $this->status->value,
            'unit_id' => $this->unit_id,
            'check_in' => $this->check_in->toDateString(),
            'check_out' => $this->check_out->toDateString(),
            'guests' => $this->guests,
            'guest_name' => $this->guest_name,
            'guest_email' => $this->guest_email,
            'guest_phone' => $this->guest_phone,
            'total_price' => $this->total_price,
            'expires_at' => $this->expires_at,
            'currency_code' => $this->currency_code,
            'transfer_proof' => $this->proof(),
        ];
    }

    /**
     * What the guest may know about the proof they sent: whether staff still have to look at it, and why it was refused.
     *
     * @return array<string, mixed>|null
     */
    protected function proof(): ?array
    {
        $proof = $this->resource->relationLoaded('latestProof') ? $this->resource->latestProof : $this->resource->latestProof()->first();

        return $proof ? [
            'status' => $proof->status->value,
            'submitted_at' => $proof->created_at,
            'reject_reason' => $proof->reject_reason?->value,
            'reject_message' => $proof->reject_message,
        ] : null;
    }
}
