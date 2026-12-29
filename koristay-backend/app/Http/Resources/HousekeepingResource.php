<?php

namespace App\Http\Resources;

use App\Actions\Access\WorkspaceAccess;
use App\Enums\UnitCondition;
use App\Models\Booking;
use App\Models\Unit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Unit */
class HousekeepingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $row = $this->housekeeping;
        $timezone = $this->property?->timezone ?? Booking::LOCAL_TIMEZONE;
        // Until staff start cleaning, a unit with a guest in it is not dirty but occupied.
        $occupied = $this->guest !== null && in_array($row?->status, [null, UnitCondition::Dirty], true);
        $named = WorkspaceAccess::current($request)->can('bookings.view');
        $stay = fn (Booking $booking) => [
            'booking_id' => $named ? $booking->id : null,
            'booking_code' => $named ? $booking->booking_code : null,
            'guest_name' => $named ? $booking->guest_name : null,
            'status' => $booking->status->value,
            'check_in' => $booking->check_in->toDateString(),
            'check_out' => $booking->check_out->toDateString(),
        ];
        $leaves = $this->property?->check_out_time;

        return [
            'unit_id' => $this->id,
            'unit_name' => $this->name,
            'property_id' => $this->property?->ulid,
            'timezone' => $timezone,
            'check_in_time' => $this->property?->check_in_time === null ? null : substr($this->property->check_in_time, 0, 5),
            'check_out_time' => $leaves === null ? null : substr($leaves, 0, 5),
            'status' => $occupied ? 'occupied' : ($row?->status ?? UnitCondition::Ready)->value,
            'started_at' => $row?->started_at,
            'cleaned_at' => $row?->cleaned_at,
            'updated_at' => $row?->updated_at,
            // Null when a check-in changed the status.
            'updated_by' => $row?->updater ? ['id' => $row->updater->ulid, 'name' => $row->updater->name] : null,
            // Without a time in the property, a guest is late from the next day on.
            'guest' => $this->guest ? [...$stay($this->guest), 'is_overdue' => now($timezone)->format('Y-m-d H:i')
                > $this->guest->check_out->toDateString().' '.($leaves === null ? '24:00' : substr($leaves, 0, 5))] : null,
            'next_stay' => $this->nextStay ? $stay($this->nextStay) : null,
            'open_reports' => $this->open_reports_count,
        ];
    }
}
