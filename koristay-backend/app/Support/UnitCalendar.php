<?php

namespace App\Support;

use App\Enums\OccupancyKind;
use App\Models\Booking;
use App\Models\CalendarEvent;
use App\Models\CalendarFeed;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\UnitOccupancy;
use Illuminate\Database\Eloquent\Collection;

/**
 * Turns the events of other calendars into closed nights. Bookings and manual blocks come first, then the oldest event,
 * so an event only closes the nights around them. Runs from the scheduler too, so it never uses the tenant scope.
 */
final class UnitCalendar
{
    /**
     * Replaces what one calendar said before with what it says now. Runs inside a transaction that locked the workspace.
     *
     * @param  list<array{uid: string, start: string, end: string, summary: string}>  $incoming
     * @return list<CalendarEvent> Events that turned out to share nights with a booking
     */
    public static function store(CalendarFeed $feed, array $incoming): array
    {
        $today = self::today($feed->unit);
        $incoming = array_column(array_filter($incoming, fn (array $event) => $event['end'] > $today), null, 'uid');
        $known = $feed->events()->withoutGlobalScope(TenantScope::class)->get()->keyBy('uid');
        $gone = $known->diffKeys($incoming)->filter(fn (CalendarEvent $event) => $event->ends_on->toDateString() > $today);

        // Some sites give an event a new uid every time. The same nights are the same event.
        $events = [];
        foreach ($incoming as $uid => $new) {
            $event = $known->get($uid) ?? $gone->first(fn (CalendarEvent $old) => self::nights($old) === [$new['start'], $new['end']]);
            if ($event !== null) {
                $gone->forget($event->uid);
            }
            $events[$uid] = $event ?? (new CalendarEvent)->forceFill(['tenant_id' => $feed->tenant_id, 'calendar_feed_id' => $feed->id]);
        }
        CalendarEvent::withoutGlobalScope(TenantScope::class)->whereKey($gone->modelKeys())->delete();

        $changed = [];
        foreach ($events as $uid => $event) {
            $new = $incoming[$uid];
            if (! $event->exists || self::nights($event) !== [$new['start'], $new['end']]) {
                $event->forceFill(['starts_on' => $new['start'], 'ends_on' => $new['end'], 'is_conflict' => false, 'handled_at' => null]);
                $changed[] = $event;
            }
            $event->forceFill(['uid' => (string) $uid])->save();
        }
        self::settle($feed->unit_id);

        return array_values(array_filter($changed, function (CalendarEvent $event) use ($feed, $incoming, $today) {
            $bookings = self::bookings($event, $feed->unit_id);
            if ($bookings->isEmpty() || $feed->channel->onlyClosed($incoming[$event->uid]['summary']) || self::echoes($event, $feed, $bookings, $today)) {
                return false;
            }

            return $event->forceFill(['is_conflict' => true])->save();
        }));
    }

    /**
     * Gives every event the nights that are free, and takes back those that are not. Also called when a booking or a
     * block lets go of nights, so that nobody can book them before the next reading. Runs inside a transaction.
     */
    public static function settle(int $unitId): void
    {
        $feeds = CalendarFeed::withoutGlobalScope(TenantScope::class)->where('unit_id', $unitId);
        $tenantId = (clone $feeds)->value('tenant_id');
        if ($tenantId === null) {
            return;
        }
        // Of two changes at once, each would miss the nights that the other lets go. New bookings wait for this lock too,
        // because they refer to the workspace.
        Tenant::withTrashed()->whereKey($tenantId)->lockForUpdate()->value('id');

        $unit = Unit::withoutGlobalScope(TenantScope::class)->with(['property' => fn ($property) => $property->withoutGlobalScope(TenantScope::class)])->findOrFail($unitId);
        $today = self::today($unit);
        $events = CalendarEvent::withoutGlobalScope(TenantScope::class)->whereDate('ends_on', '>', $today)
            ->whereIn('calendar_feed_id', $feeds->select('id'))->orderBy('id')->get();
        if ($events->isEmpty()) {
            return;
        }

        $ranges = UnitOccupancy::withoutGlobalScope(TenantScope::class)->where('unit_id', $unitId)
            ->whereDate('ends_on', '>', $events->min('starts_on')->toDateString())->get();
        $busy = $ranges->where('kind', '!=', OccupancyKind::External)->map(self::nights(...))->values()->all();
        $keep = [];
        $missing = [];
        foreach ($events as $event) {
            $own = $ranges->where('calendar_event_id', $event->id)->keyBy(fn (UnitOccupancy $range) => implode('/', self::nights($range)));
            $free = self::without(self::nights($event), $busy);
            foreach ($free as [$start, $end]) {
                if ($range = $own->get("{$start}/{$end}")) {
                    $keep[] = $range->id;
                } elseif ($end > $today) {
                    $missing[] = ['tenant_id' => $event->tenant_id, 'unit_id' => $unitId, 'kind' => OccupancyKind::External, 'calendar_event_id' => $event->id, 'starts_on' => $start, 'ends_on' => $end];
                }
            }
            array_push($busy, ...$free);
            if ($event->is_conflict && self::bookings($event, $unitId)->isEmpty()) {
                $event->forceFill(['is_conflict' => false, 'handled_at' => null])->save();
            }
        }

        UnitOccupancy::withoutGlobalScope(TenantScope::class)
            ->whereKey($ranges->where('kind', OccupancyKind::External)->whereNotIn('id', $keep)->modelKeys())->delete();
        foreach ($missing as $values) {
            (new UnitOccupancy)->forceFill($values)->save();
        }
    }

    /**
     * Bookings of the unit that share a night with an event.
     *
     * @return Collection<int, UnitOccupancy>
     */
    public static function bookings(CalendarEvent $event, int $unitId): Collection
    {
        [$start, $end] = self::nights($event);

        return UnitOccupancy::withoutGlobalScope(TenantScope::class)->where('unit_id', $unitId)->where('kind', OccupancyKind::Booking)->touching($start, $end)
            ->with(['booking' => fn ($booking) => $booking->withoutGlobalScope(TenantScope::class)])->orderBy('starts_on')->get();
    }

    /** Today at the property. */
    public static function today(Unit $unit): string
    {
        return now($unit->property?->timezone ?? Booking::LOCAL_TIMEZONE)->toDateString();
    }

    /**
     * Some sites send back the nights they closed because of our calendar. That is likely when the event covers the
     * whole booking and a site read our calendar after the booking came in. A second guest rarely fits both.
     *
     * @param  Collection<int, UnitOccupancy>  $bookings
     */
    private static function echoes(CalendarEvent $event, CalendarFeed $feed, Collection $bookings, string $today): bool
    {
        $read = CalendarFeed::withoutGlobalScope(TenantScope::class)->where('unit_id', $feed->unit_id)->max('read_at');
        [$start, $end] = self::nights($event);

        return $read !== null && $bookings->every(function (UnitOccupancy $range) use ($read, $start, $end, $today) {
            [$from, $until] = self::nights($range);

            return $start <= max($from, $today) && $end >= $until && $range->updated_at->lt($read);
        });
    }

    /** @return array{string, string} */
    private static function nights(CalendarEvent|UnitOccupancy $range): array
    {
        return [$range->starts_on->toDateString(), $range->ends_on->toDateString()];
    }

    /**
     * The parts of a range that no other range covers.
     *
     * @param  array{string, string}  $range
     * @param  list<array{string, string}>  $others
     * @return list<array{string, string}>
     */
    private static function without(array $range, array $others): array
    {
        $parts = [$range];
        foreach ($others as [$start, $end]) {
            $left = [];
            foreach ($parts as [$from, $until]) {
                if ($end <= $from || $start >= $until) {
                    $left[] = [$from, $until];

                    continue;
                }
                if ($from < $start) {
                    $left[] = [$from, $start];
                }
                if ($end < $until) {
                    $left[] = [$end, $until];
                }
            }
            $parts = $left;
        }

        return $parts;
    }
}
