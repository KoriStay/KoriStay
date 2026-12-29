<?php

namespace App\Actions\Calendar;

use App\Enums\TenantStatus;
use App\Models\CalendarEvent;
use App\Models\CalendarFeed;
use App\Models\Scopes\TenantScope;
use App\Models\UnitOccupancy;
use App\Support\CalendarFile;
use App\Support\UnitCalendar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Lorisleiva\Actions\Concerns\AsAction;

/** The calendar that another booking site reads. Whoever has the address may read it. */
class ExportCalendar
{
    use AsAction;

    public function asController(Request $request, string $token): Response
    {
        $any = fn ($query) => $query->withoutGlobalScope(TenantScope::class);
        // For a closed workspace this is an error, because an empty calendar would open every night on the other site.
        $feed = CalendarFeed::withoutGlobalScope(TenantScope::class)->where('token', $token)
            ->whereHas('tenant', fn (Builder $tenant) => $tenant->where('status', TenantStatus::Active))
            ->with(['unit' => $any, 'unit.property' => $any])->first();
        abort_if($feed === null, 404, 'This calendar does not exist.');

        if ($request->isMethod('get')) {
            $feed->forceFill(['read_at' => now()])->save();
        }
        // A site must not get its own nights back, or a cancelled stay would keep itself closed forever.
        $own = CalendarEvent::withoutGlobalScope(TenantScope::class)->where('calendar_feed_id', $feed->id)->select('id');
        $ranges = UnitOccupancy::withoutGlobalScope(TenantScope::class)->where('unit_id', $feed->unit_id)->whereDate('ends_on', '>', UnitCalendar::today($feed->unit))
            ->where(fn (Builder $query) => $query->whereNull('calendar_event_id')->orWhereNotIn('calendar_event_id', $own))->orderBy('starts_on')->get();

        return response(CalendarFile::render($ranges), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8', 'Content-Disposition' => 'inline; filename="koristay.ics"',
            'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex',
        ]);
    }
}
