<?php

namespace App\Actions\Calendar;

use App\Actions\Access\WorkspaceAccess;
use App\Enums\OccupancyKind;
use App\Http\Resources\CalendarEventResource;
use App\Models\CalendarEvent;
use App\Models\CalendarFeed;
use App\Models\UnitOccupancy;
use App\Support\PropertyVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\Concerns\AsAction;

/** Upcoming events from other calendars, with the bookings they clash with. */
class ManageCalendarEvents
{
    use AsAction;

    public function asController(Request $request, ?string $event = null): CalendarEventResource|AnonymousResourceCollection
    {
        if ($event === null) {
            return $this->list($request);
        }
        WorkspaceAccess::only($request, []);

        // Handled means that staff dealt with both guests. It does not change any nights.
        return WorkspaceAccess::change($request, 'availability.manage', function (WorkspaceAccess $access) use ($event) {
            $model = self::visible($access->visibility())->where('ulid', $event)->firstOrFail();
            abort_unless($model->is_conflict, 409, 'This event has no conflict.');
            if ($model->handled_at === null) {
                $model->forceFill(['handled_at' => now()])->save();
                $access->record('calendar.conflict_handled', $model, property: $model->feed->unit->property, new: SyncCalendarFeeds::logged($model, $model->feed));
            }

            return new CalendarEventResource(self::withBookings($model->newCollection([$model]))->first());
        });
    }

    private function list(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'filter.status' => ['sometimes', Rule::in(['conflict', 'handled'])],
            'filter.feed_id' => ['sometimes', 'ulid'],
            'filter.unit_id' => ['sometimes', 'integer', 'min:1'],
            'filter.property_id' => ['sometimes', 'ulid'],
        ])['filter'] ?? [];

        $query = self::visible(PropertyVisibility::current())->whereDate('ends_on', '>=', now()->toDateString());
        if (isset($filters['status'])) {
            $query->where('is_conflict', true)->whereNull('handled_at', not: $filters['status'] === 'handled');
        }
        if (isset($filters['feed_id'])) {
            $query->whereHas('feed', fn (Builder $feeds) => $feeds->where('ulid', $filters['feed_id']));
        }
        if (isset($filters['unit_id'])) {
            $query->whereHas('feed', fn (Builder $feeds) => $feeds->where('unit_id', $filters['unit_id']));
        }
        if (isset($filters['property_id'])) {
            $query->whereHas('feed.unit.property', fn (Builder $properties) => $properties->where('ulid', $filters['property_id']));
        }
        $page = $query->orderBy('starts_on')->orderBy('id')->paginate(WorkspaceAccess::pageSize($request))->withQueryString();
        self::withBookings($page->getCollection());

        return CalendarEventResource::collection($page);
    }

    private static function visible(PropertyVisibility $scope): Builder
    {
        return CalendarEvent::query()->whereIn('calendar_feed_id', CalendarFeed::query()->whereIn('unit_id', $scope->units()->select('id'))->select('id'))
            ->with(['feed:id,ulid,channel,unit_id', 'feed.unit:id,name,property_id', 'feed.unit.property:id,ulid']);
    }

    /**
     * @param  Collection<int, CalendarEvent>  $events
     * @return Collection<int, CalendarEvent>
     */
    private static function withBookings(Collection $events): Collection
    {
        $ranges = $events->isEmpty() ? collect() : UnitOccupancy::query()->where('kind', OccupancyKind::Booking)->whereIn('unit_id', $events->pluck('feed.unit_id'))
            ->touching($events->min('starts_on')->toDateString(), $events->max('ends_on')->toDateString())
            ->with('booking:id,booking_code,status,check_in,check_out')->orderBy('starts_on')->get();

        return $events->each(fn (CalendarEvent $event) => $event->setRelation('bookings', $ranges->filter(fn (UnitOccupancy $range) => $range->unit_id === $event->feed->unit_id
            && $range->starts_on->lt($event->ends_on) && $range->ends_on->gt($event->starts_on))->pluck('booking')->values()));
    }
}
