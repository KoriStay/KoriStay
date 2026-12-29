<?php

namespace App\Actions\Calendar;

use App\Actions\Access\WorkspaceAccess;
use App\Enums\CalendarChannel;
use App\Enums\CalendarFeedError;
use App\Exceptions\CalendarUnreadableException;
use App\Http\Resources\CalendarFeedResource;
use App\Models\CalendarFeed;
use App\Models\Unit;
use App\Support\CalendarDownload;
use App\Support\PropertyVisibility;
use App\Support\UnitCalendar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

/** Connects a unit with its calendar on other booking sites. */
class ManageCalendarFeeds
{
    use AsAction;

    private const MAX_PER_UNIT = 10;

    public function asController(Request $request, ?string $feed = null): CalendarFeedResource|AnonymousResourceCollection|JsonResponse|Response
    {
        return match (true) {
            $request->isMethod('get') => $this->list($request),
            $request->isMethod('delete') => $this->delete($request, $feed),
            $request->routeIs('erp.calendar-feeds.link') => $this->replaceLink($request, $feed),
            $feed === null => $this->create($request),
            default => $this->changeAddress($request, $feed),
        };
    }

    /** Connections of units that the person may see. */
    public static function visible(PropertyVisibility $scope): Builder
    {
        return CalendarFeed::query()->whereIn('unit_id', $scope->units()->select('id'))->with(['unit:id,name,property_id', 'unit.property:id,ulid,timezone'])
            ->withCount(['events as conflicts_count' => fn (Builder $events) => $events->where('is_conflict', true)->whereNull('handled_at')->whereDate('ends_on', '>=', now()->toDateString())]);
    }

    private function list(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate(['filter.unit_id' => ['sometimes', 'integer', 'min:1'], 'filter.property_id' => ['sometimes', 'ulid']])['filter'] ?? [];
        $query = self::visible(PropertyVisibility::current());
        if (isset($filters['unit_id'])) {
            $query->where('unit_id', $filters['unit_id']);
        }
        if (isset($filters['property_id'])) {
            $query->whereHas('unit.property', fn ($properties) => $properties->where('ulid', $filters['property_id']));
        }

        return CalendarFeedResource::collection($query->orderBy('unit_id')->orderBy('id')->paginate(WorkspaceAccess::pageSize($request))->withQueryString());
    }

    private function create(Request $request): JsonResponse
    {
        WorkspaceAccess::only($request, ['unit_id', 'channel', 'url']);
        $data = $request->validate([
            'unit_id' => ['required', 'integer', 'min:1'],
            'channel' => ['required', Rule::enum(CalendarChannel::class)],
            'url' => ['nullable', 'string', 'max:2000'],
        ]);
        $unit = self::unit(WorkspaceAccess::current($request)->visibility(), $data['unit_id']);
        $calendar = $this->read($data['url'] ?? null, $unit);

        return WorkspaceAccess::change($request, 'availability.manage', function (WorkspaceAccess $access) use ($data, $calendar) {
            $scope = $access->visibility();
            $unit = self::unit($scope, $data['unit_id']);
            $channels = CalendarFeed::query()->where('unit_id', $unit->id)->pluck('channel');
            if ($data['channel'] !== CalendarChannel::Other->value && $channels->contains(CalendarChannel::from($data['channel']))) {
                throw ValidationException::withMessages(['channel' => ['This unit is already connected to that site.']]);
            }
            abort_if($channels->count() >= self::MAX_PER_UNIT, 409, 'A unit can have at most '.self::MAX_PER_UNIT.' connections.');

            $feed = (new CalendarFeed)->forceFill(['unit_id' => $unit->id, 'channel' => $data['channel'], 'token' => Str::random(40)])
                ->setRelation('unit', $unit)->setRelation('tenant', $access->tenant);
            $this->save($feed, $data['url'] ?? null, $calendar);
            $access->record('calendar.feed_added', $feed, property: $unit->property, new: ['channel' => $feed->channel->value, 'unit' => $unit->id]);

            return CalendarFeedResource::make(self::visible($scope)->findOrFail($feed->id))->response()->setStatusCode(201);
        });
    }

    private function changeAddress(Request $request, string $id): CalendarFeedResource
    {
        WorkspaceAccess::only($request, ['url']);
        $url = $request->validate(['url' => ['present', 'nullable', 'string', 'max:2000']])['url'];
        $feed = self::visible(WorkspaceAccess::current($request)->visibility())->where('ulid', $id)->firstOrFail();
        $calendar = $this->read($url, $feed->unit, $feed);

        return WorkspaceAccess::change($request, 'availability.manage', function (WorkspaceAccess $access) use ($id, $url, $calendar) {
            $scope = $access->visibility();
            $feed = CalendarFeed::query()->whereIn('unit_id', $scope->units()->select('id'))->with('unit.property')->where('ulid', $id)->lockForUpdate()->firstOrFail();
            $feed->setRelation('tenant', $access->tenant);
            if ($url !== $feed->url) {
                $access->record('calendar.address_changed', $feed, property: $feed->unit->property, new: ['channel' => $feed->channel->value, 'unit' => $feed->unit_id]);
            }
            $this->save($feed, $url, $calendar);

            return new CalendarFeedResource(self::visible($scope)->findOrFail($feed->id));
        });
    }

    /** The old address stops working at once, for when it ended up with the wrong people. */
    private function replaceLink(Request $request, string $id): CalendarFeedResource
    {
        WorkspaceAccess::only($request, []);

        return WorkspaceAccess::change($request, 'availability.manage', function (WorkspaceAccess $access) use ($id) {
            $feed = self::visible($access->visibility())->where('ulid', $id)->firstOrFail();
            $feed->forceFill(['token' => Str::random(40), 'read_at' => null])->save();
            $access->record('calendar.link_replaced', $feed, property: $feed->unit->property, new: ['channel' => $feed->channel->value, 'unit' => $feed->unit_id]);

            return new CalendarFeedResource($feed);
        });
    }

    private function delete(Request $request, string $id): Response
    {
        WorkspaceAccess::only($request, []);
        WorkspaceAccess::change($request, 'availability.manage', function (WorkspaceAccess $access) use ($id) {
            $feed = self::visible($access->visibility())->where('ulid', $id)->firstOrFail();
            $feed->delete();
            UnitCalendar::settle($feed->unit_id);
            $access->record('calendar.feed_removed', $feed, property: $feed->unit->property, old: ['channel' => $feed->channel->value, 'unit' => $feed->unit_id]);
        });

        return response()->noContent();
    }

    /** @param  array{events: list<array{uid: string, start: string, end: string, summary: string}>, complete: bool}|null  $calendar */
    private function save(CalendarFeed $feed, ?string $url, ?array $calendar): void
    {
        $feed->forceFill(['url' => $url])->save();
        if ($calendar !== null) {
            SyncCalendarFeeds::apply($feed, $calendar);

            return;
        }
        $feed->forceFill(['checked_at' => null, 'last_synced_at' => null, 'last_error' => null])->save();
        $feed->events()->delete();
        UnitCalendar::settle($feed->unit_id);
    }

    /**
     * Reads the calendar before anything is saved, so a wrong address is noticed while it is being typed.
     *
     * @return array{events: list<array{uid: string, start: string, end: string, summary: string}>, complete: bool}|null
     */
    private function read(?string $url, Unit $unit, ?CalendarFeed $feed = null): ?array
    {
        if ($url === null) {
            return null;
        }
        $refuse = fn (string $message) => throw ValidationException::withMessages(['url' => [$message]]);
        $host = CalendarDownload::host($url) ?? $refuse('Use the https address of a calendar.');
        if ($host === parse_url((string) config('app.url'), PHP_URL_HOST)) {
            $refuse('This is a KoriStay calendar. Use the address from the other site.');
        }
        // The same calendar on two units would close both for every guest.
        $used = CalendarFeed::query()->whereNotNull('url')->when($feed, fn (Builder $query) => $query->whereKeyNot($feed->id))->get(['id', 'url'])->contains('url', $url);
        if ($used) {
            $refuse('This calendar is already connected in this workspace.');
        }

        try {
            return SyncCalendarFeeds::download($url, $unit);
        } catch (CalendarUnreadableException $exception) {
            $refuse(match ($exception->error) {
                CalendarFeedError::NotFound => 'The other site does not know this address. Copy it again.',
                CalendarFeedError::Invalid => 'This address does not contain a calendar.',
                default => 'The calendar could not be read. Check the address or try again later.',
            });
        }
    }

    private static function unit(PropertyVisibility $scope, int $id): Unit
    {
        return $scope->units()->with('property')->find($id) ?? throw ValidationException::withMessages(['unit_id' => ['The selected unit is invalid.']]);
    }
}
