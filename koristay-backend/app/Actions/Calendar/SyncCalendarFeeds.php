<?php

namespace App\Actions\Calendar;

use App\Actions\Access\WorkspaceAccess;
use App\Enums\CalendarFeedError;
use App\Enums\TenantStatus;
use App\Exceptions\CalendarUnreadableException;
use App\Http\Resources\CalendarFeedResource;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\CalendarEvent;
use App\Models\CalendarFeed;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\Unit;
use App\Notifications\OwnerCalendarConflict;
use App\Notifications\OwnerCalendarFailed;
use App\Support\CalendarDownload;
use App\Support\CalendarFile;
use App\Support\UnitCalendar;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/** Reads the calendars of other booking sites, one job per calendar. */
class SyncCalendarFeeds implements ShouldBeUnique
{
    use AsAction;

    public string $commandSignature = 'calendars:sync';

    public string $commandDescription = 'Read the calendars of other booking sites';

    /** The schedule tries again. */
    public int $jobTries = 1;

    public int $jobTimeout = 90;

    public int $jobUniqueFor = 600;

    public const EVERY_MINUTES = 30;

    /** The owner gets an email when a calendar could not be read for this long. */
    public const PATIENCE_HOURS = 6;

    public function getJobUniqueId(int $feedId): string
    {
        return (string) $feedId;
    }

    public function handle(int $feedId): void
    {
        $feed = self::feeds()->find($feedId);
        if ($feed === null) {
            return;
        }
        // Another site can take many seconds to answer, so nothing is locked yet.
        try {
            $calendar = self::download($feed->url, $feed->unit);
        } catch (CalendarUnreadableException $exception) {
            $this->fail($feed, $exception->error);

            return;
        }

        DB::transaction(function () use ($feed, $calendar) {
            // The same order as WorkspaceAccess::change(). Someone may have changed or removed the address in the meantime.
            Tenant::query()->whereKey($feed->tenant_id)->lockForUpdate()->first();
            $current = self::feeds()->where('url', $feed->getRawOriginal('url'))->lockForUpdate()->find($feed->id);
            if ($current !== null) {
                self::apply($current, $calendar);
            }
        });
    }

    /**
     * @return array{events: list<array{uid: string, start: string, end: string, summary: string}>, complete: bool}
     *
     * @throws CalendarUnreadableException
     */
    public static function download(string $url, Unit $unit): array
    {
        return CalendarFile::parse(app(CalendarDownload::class)->read($url), $unit->property?->timezone ?? Booking::LOCAL_TIMEZONE);
    }

    /**
     * Runs inside a transaction that locked the workspace.
     *
     * @param  array{events: list<array{uid: string, start: string, end: string, summary: string}>, complete: bool}  $calendar
     */
    public static function apply(CalendarFeed $feed, array $calendar): void
    {
        $conflicts = UnitCalendar::store($feed, $calendar['events']);
        $feed->forceFill(['checked_at' => now(), 'last_synced_at' => now(), 'last_error' => $calendar['complete'] ? null : CalendarFeedError::Incomplete])->save();
        foreach ($conflicts as $event) {
            ActivityLog::record('calendar.conflict_found', null, $event, $feed->tenant_id, $feed->unit->property_id, new: self::logged($event, $feed));
        }
        if ($conflicts !== []) {
            $feed->tenant->owner()?->notify(new OwnerCalendarConflict($feed, $conflicts));
        }
    }

    /** @return array{channel: string, unit: int, start_date: string, end_date: string} */
    public static function logged(CalendarEvent $event, CalendarFeed $feed): array
    {
        return ['channel' => $feed->channel->value, 'unit' => $feed->unit_id, 'start_date' => $event->starts_on->toDateString(), 'end_date' => $event->ends_on->toDateString()];
    }

    /** The dates that were read before stay closed. */
    private function fail(CalendarFeed $feed, CalendarFeedError $error): void
    {
        $changed = self::feeds()->whereKey($feed->id)->where('url', $feed->getRawOriginal('url'))->update(['checked_at' => now(), 'last_error' => $error]);
        $deadline = $feed->last_synced_at->addHours(self::PATIENCE_HOURS);
        // Only the first attempt after the deadline sends the email.
        if ($changed && $deadline->isPast() && $feed->checked_at->lte($deadline)) {
            $feed->tenant->owner()?->notify(new OwnerCalendarFailed($feed, $error));
        }
    }

    public function asController(Request $request, string $feed): CalendarFeedResource
    {
        WorkspaceAccess::only($request, []);
        $scope = WorkspaceAccess::current($request)->visibility();
        $model = ManageCalendarFeeds::visible($scope)->where('ulid', $feed)->firstOrFail();
        abort_if($model->url === null, 409, 'This connection has no calendar to read yet.');
        $this->handle($model->id);

        return new CalendarFeedResource(ManageCalendarFeeds::visible($scope)->findOrFail($model->id));
    }

    public function asCommand(Command $command): void
    {
        $due = self::feeds()->where('checked_at', '<=', now()->subMinutes(self::EVERY_MINUTES))->pluck('id');
        $due->each(fn (int $id) => self::dispatch($id));
        $command->info("Reading {$due->count()} calendar(s).");
    }

    /** Calendars to read, of every active workspace. */
    private static function feeds(): Builder
    {
        $any = fn ($query) => $query->withoutGlobalScope(TenantScope::class);

        return CalendarFeed::withoutGlobalScope(TenantScope::class)->whereNotNull('url')
            ->whereHas('tenant', fn (Builder $tenant) => $tenant->where('status', TenantStatus::Active))
            ->with(['tenant', 'unit' => $any, 'unit.property' => $any]);
    }
}
