<?php

namespace App\Models;

use App\Enums\BlockReason;
use App\Enums\BookingStatus;
use App\Enums\OccupancyKind;
use App\Models\Concern\BelongsToTenant;
use App\Models\Concern\HasPublicUlid;
use App\Models\Scopes\TenantScope;
use App\Support\UnitCalendar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * A date range in which a unit cannot be sold. ends_on is exclusive, like check_out.
 * Postgres rejects two overlapping ranges on one unit (unit_occupancies_no_overlap).
 */
class UnitOccupancy extends Model
{
    use BelongsToTenant, HasPublicUlid;

    /**
     * Booking statuses that keep their dates.
     */
    public const HOLDING = [BookingStatus::PENDING, BookingStatus::CONFIRMED, BookingStatus::CHECKED_IN];

    protected $fillable = ['starts_on', 'ends_on', 'reason', 'note'];

    protected function casts(): array
    {
        return [
            'kind' => OccupancyKind::class,
            'reason' => BlockReason::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }

    /**
     * Keeps a booking's range in step with its status, unit and dates. Runs inside the booking's own
     * save, so a clash rolls the booking back too. The tenant comes from the booking because the
     * scheduler and the seeders run without a tenant context.
     */
    public static function syncBooking(Booking $booking): void
    {
        $range = self::withoutGlobalScope(TenantScope::class)->where('booking_id', $booking->id);
        if (! in_array($booking->status ?? BookingStatus::PENDING, self::HOLDING, true)) {
            if ($range->delete()) {
                UnitCalendar::settle($booking->unit_id);
            }

            return;
        }

        $occupancy = $range->first() ?? (new self)->forceFill([
            'tenant_id' => $booking->tenant_id, 'booking_id' => $booking->id, 'kind' => OccupancyKind::Booking,
        ]);
        $before = $occupancy->unit_id;
        $occupancy->forceFill([
            'unit_id' => $booking->unit_id, 'starts_on' => $booking->check_in, 'ends_on' => $booking->check_out,
        ])->save();
        if ($before !== null && $occupancy->wasChanged(['unit_id', 'starts_on', 'ends_on'])) {
            UnitCalendar::settle($before);
        }
    }

    /**
     * Ranges that share at least one night with [$from, $until). whereDate keeps this valid on SQLite,
     * which stores date columns as date-time text.
     */
    public function scopeTouching(Builder $query, string $from, string $until): void
    {
        $query->whereDate('starts_on', '<', $until)->whereDate('ends_on', '>', $from);
    }

    /**
     * Makes bookings for one unit wait for each other until the end of the transaction, so the second finds the nights
     * taken. Without it, two at the same moment wait for each other in the constraint and Postgres ends one with an error.
     * Take it before locks that other changes use too, such as the unit or the workspace.
     */
    public static function lockNights(int $unitId): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["unit-nights:{$unitId}"]);
        }
    }

    /**
     * A friendly answer before saving. The database still has the last word.
     */
    public static function taken(int $unitId, string $from, string $until, ?self $except = null): bool
    {
        return self::withoutGlobalScope(TenantScope::class)->where('unit_id', $unitId)->touching($from, $until)
            ->when($except?->exists, fn (Builder $query) => $query->whereKeyNot($except->getKey()))->exists();
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function calendarEvent(): BelongsTo
    {
        return $this->belongsTo(CalendarEvent::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
