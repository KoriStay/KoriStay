<?php

namespace App\Actions\Booking;

use App\Enums\BookingStatus;
use App\Exceptions\InvalidBookingTransitionException;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Support\PropertyVisibility;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

class ChangeBookingStatus
{
    use AsAction;

    /**
     * Locks the booking, checks the move against the booking flow and saves it.
     * Leaving pending clears expires_at so the expiry job leaves the booking alone.
     *
     * @throws InvalidBookingTransitionException
     */
    public function handle(int $bookingId, BookingStatus $to, ?string $reason = null): Booking
    {
        return DB::transaction(function () use ($bookingId, $to, $reason): Booking {
            $booking = PropertyVisibility::current()->bookings()->with(['unit:id,name,property_id', 'unit.property:id,ulid'])->lockForUpdate()->findOrFail($bookingId);

            if (! in_array($to, self::allowedFrom($booking->status), true)) {
                throw new InvalidBookingTransitionException($booking->status, $to);
            }

            if ($to === BookingStatus::COMPLETED) {
                $money = $booking->money(fresh: true);
                $open = $money['balance_due'] > 0 || $money['deposit_held'] > 0;
                if ($open && $reason === null) {
                    throw ValidationException::withMessages(['reason' => ['Say why the guest leaves while a balance or deposit is still open.']]);
                }
                $booking->unsettled_reason = $open ? $reason : null;
            }

            $previous = $booking->status;
            $booking->status = $to;
            $booking->expires_at = null;
            $booking->save();

            ActivityLog::record('booking.status_changed', request()->user(), $booking, $booking->tenant_id,
                $booking->unit->property_id, ['status' => $previous->value], ['status' => $to->value]);
            if (in_array($to, [BookingStatus::CONFIRMED, BookingStatus::CANCELLED], true)) {
                NotifyBookings::run($booking->newCollection([$booking]));
            }

            return $booking;
        });
    }

    /**
     * @return array<int, BookingStatus>
     */
    public static function allowedFrom(BookingStatus $status): array
    {
        return match ($status) {
            BookingStatus::PENDING => [BookingStatus::CONFIRMED, BookingStatus::CANCELLED],
            BookingStatus::CONFIRMED => [BookingStatus::CHECKED_IN, BookingStatus::CANCELLED],
            BookingStatus::CHECKED_IN => [BookingStatus::COMPLETED],
            default => [],
        };
    }
}
