<?php

namespace App\Http\Resources;

use App\Models\Booking;
use App\Models\CalendarEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CalendarEvent */
class CalendarEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'feed_id' => $this->feed->ulid,
            'channel' => $this->feed->channel->value,
            'unit_id' => $this->feed->unit_id,
            'unit_name' => $this->feed->unit->name,
            'property_id' => $this->feed->unit->property?->ulid,
            'start_date' => $this->starts_on->toDateString(),
            'end_date' => $this->ends_on->toDateString(),
            'status' => match (true) {
                ! $this->is_conflict => 'closed',
                $this->handled_at === null => 'conflict',
                default => 'handled',
            },
            'handled_at' => $this->handled_at,
            // With status closed, the other site most likely repeats a booking it read from KoriStay.
            'bookings' => $this->bookings->map(fn (Booking $booking) => [
                'id' => $booking->id, 'booking_code' => $booking->booking_code, 'status' => $booking->status->value,
                'check_in' => $booking->check_in->toDateString(), 'check_out' => $booking->check_out->toDateString(),
            ]),
        ];
    }
}
