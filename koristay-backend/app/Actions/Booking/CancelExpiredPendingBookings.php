<?php

namespace App\Actions\Booking;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Scopes\TenantScope;
use App\Models\Unit;
use App\Models\UnitOccupancy;
use App\Support\UnitCalendar;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

class CancelExpiredPendingBookings
{
    use AsAction;

    public string $commandSignature = 'bookings:cancel-expired';

    public string $commandDescription = 'Cancel pending bookings whose hold has expired';

    /**
     * Cancels expired pending bookings, expires their unpaid payments and tells the guests, of one unit or of all.
     * Runs from the scheduler without a tenant, so it reads every tenant on purpose.
     *
     * @return int number of cancelled bookings
     */
    public function handle(?Unit $unit = null): int
    {
        return DB::transaction(function () use ($unit): int {
            $expired = Booking::withoutGlobalScope(TenantScope::class)
                ->where('status', BookingStatus::PENDING)
                ->where('expires_at', '<=', now())
                ->when($unit, fn ($query) => $query->where('unit_id', $unit->id))
                ->lockForUpdate()
                ->with(['unit' => fn ($q) => $q->withoutGlobalScope(TenantScope::class)->select('id', 'property_id')])
                ->get();
            $bookingIds = $expired->pluck('id');

            if ($bookingIds->isEmpty()) {
                return 0;
            }

            Payment::withoutGlobalScope(TenantScope::class)
                ->whereIn('booking_id', $bookingIds)
                ->where('status', PaymentStatus::UNPAID)
                ->update(['status' => PaymentStatus::EXPIRED]);

            // Before the log, because two transactions that both wrote one could not lock the workspace anymore.
            UnitOccupancy::withoutGlobalScope(TenantScope::class)->whereIn('booking_id', $bookingIds)->delete();
            $expired->pluck('unit_id')->unique()->each(UnitCalendar::settle(...));

            // A scheduler run can span tenants. Use the locked booking's tenant and its unit's property.
            $timestamp = now();
            foreach ($expired->chunk(500) as $batch) {
                ActivityLog::withoutGlobalScope(TenantScope::class)->insert($batch->map(fn (Booking $booking) => [
                    'ulid' => (string) Str::ulid(), 'tenant_id' => $booking->tenant_id,
                    'property_id' => $booking->unit->property_id, 'user_id' => null,
                    'event' => 'booking.expired', 'subject_type' => $booking->getMorphClass(), 'subject_id' => $booking->id,
                    'old_values' => json_encode(['status' => BookingStatus::PENDING->value]),
                    'new_values' => json_encode(['status' => BookingStatus::CANCELLED->value]),
                    'created_at' => $timestamp,
                ])->all());
            }

            $cancelled = Booking::withoutGlobalScope(TenantScope::class)
                ->whereIn('id', $bookingIds)
                ->update(['status' => BookingStatus::CANCELLED]);
            NotifyBookings::run($expired->each(fn (Booking $booking) => $booking->status = BookingStatus::CANCELLED));

            return $cancelled;
        });
    }

    public function asCommand(Command $command): void
    {
        $command->info("Cancelled {$this->handle()} expired pending booking(s).");
    }
}
