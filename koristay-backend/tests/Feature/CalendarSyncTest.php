<?php

use App\Actions\Booking\CancelExpiredPendingBookings;
use App\Actions\Calendar\SyncCalendarFeeds;
use App\Actions\Tenancy\SeedDefaultRoles;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\CalendarEvent;
use App\Models\CalendarFeed;
use App\Models\Property;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\Unit;
use App\Models\UnitOccupancy;
use App\Models\User;
use App\Notifications\OwnerCalendarConflict;
use App\Notifications\OwnerCalendarFailed;
use App\Support\Dns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

class CalendarTestDns extends Dns
{
    /** @var array<string, list<string>|null> */
    public array $hosts = [];

    public function addresses(string $name): ?array
    {
        return array_key_exists($name, $this->hosts) ? $this->hosts[$name] : ['93.184.215.14', '2606:4700::1111'];
    }
}

const AIRBNB = 'https://www.airbnb.com/calendar/ical/1.ics?s=rahasia';
const BOOKING_COM = 'https://ical.booking.com/v1/export?t=rahasia';

beforeEach(function () {
    $this->travelTo('2026-12-01 03:00:00');
    Notification::fake();
    config(['app.url' => 'https://api.koristay.com']);
    $this->app->instance(Dns::class, $this->dns = new CalendarTestDns);
    $this->tenant = Tenant::factory()->create(['name' => 'Rumah Sawah']);
    $this->owner = User::factory()->create();
    addWorkspaceMember($this->owner, $this->tenant, 'owner');
    $this->ubud = Property::factory()->for($this->tenant)->create(['timezone' => 'Asia/Makassar']);
    $this->unit = Unit::factory()->for($this->tenant)->create(['name' => 'Suite Taman', 'property_id' => $this->ubud->id]);
    $this->withHeader('X-Tenant', $this->tenant->slug);
    Sanctum::actingAs($this->owner);
    // What each address answers: a list of events, or a response.
    $this->calendars = [AIRBNB => [], BOOKING_COM => []];
    $this->requests = [];
    Http::fake(function (Request $request, array $options) {
        $this->requests[] = [$request->url(), $options];
        $answer = $this->calendars[$request->url()] ?? Http::response('', 404);

        return is_array($answer) ? Http::response(icsFile($answer), 200, ['Content-Type' => 'text/calendar']) : $answer;
    });
});

/** @param  array<string, array{0: string, 1: string, 2?: string}>  $events  uid => first night, check-out day, summary */
function icsFile(array $events): string
{
    $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0'];
    foreach ($events as $uid => $event) {
        array_push($lines, 'BEGIN:VEVENT', "UID:{$uid}", 'DTSTART;VALUE=DATE:'.str_replace('-', '', $event[0]), 'DTEND;VALUE=DATE:'.str_replace('-', '', $event[1]), 'SUMMARY:'.($event[2] ?? 'Reserved'), 'END:VEVENT');
    }

    return implode("\r\n", [...$lines, 'END:VCALENDAR', '']);
}

function connectCalendar(string $channel = 'airbnb', ?string $url = AIRBNB, ?Unit $unit = null): TestResponse
{
    return test()->postJson('/api/erp/calendar-feeds', ['unit_id' => ($unit ?? test()->unit)->id, 'channel' => $channel, 'url' => $url]);
}

function syncAll(): void
{
    CalendarFeed::withoutGlobalScope(TenantScope::class)->whereNotNull('url')->pluck('id')->each(fn (int $id) => SyncCalendarFeeds::run($id));
}

/** @return list<array{string, string, string}> */
function closedNights(?Unit $unit = null): array
{
    return UnitOccupancy::withoutGlobalScope(TenantScope::class)->where('unit_id', ($unit ?? test()->unit)->id)->orderBy('starts_on')->get()
        ->map(fn (UnitOccupancy $range) => [$range->kind->value, $range->starts_on->toDateString(), $range->ends_on->toDateString()])->all();
}

function calendarStay(string $from, string $until, array $extra = []): Booking
{
    return Booking::factory()->confirmed()->create(['unit_id' => test()->unit->id, 'check_in' => $from, 'check_out' => $until, ...$extra]);
}

function calendarLogs(): array
{
    return ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'like', 'calendar.%')->orderBy('id')->pluck('event')->all();
}

function readCalendar(string $id): string
{
    $url = test()->getJson('/api/erp/calendar-feeds')->collect('data')->firstWhere('id', $id)['export_url'];

    return test()->get(parse_url($url, PHP_URL_PATH))->assertOk()->getContent();
}

it('closes the nights of another calendar for guests', function () {
    $this->calendars[AIRBNB] = ['a' => ['2026-12-10', '2026-12-13'], 'past' => ['2026-11-20', '2026-12-01']];
    $response = connectCalendar()->assertCreated();

    expect(closedNights())->toBe([['external', '2026-12-10', '2026-12-13']])
        ->and($response->json('data'))->toMatchArray(['unit_id' => $this->unit->id, 'unit_name' => 'Suite Taman', 'property_id' => $this->ubud->ulid, 'channel' => 'airbnb',
            'import_host' => 'www.airbnb.com', 'error' => null, 'read_at' => null, 'conflicts' => 0, 'last_synced_at' => now()->toJSON()])
        ->and($response->json('data.export_url'))->toMatch('~^https://api\.koristay\.com/api/public/ical/[A-Za-z0-9]{40}\.ics$~')
        ->and($response->getContent())->not->toContain('rahasia')
        ->and(ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'calendar.feed_added')->sole()->new_values)->toEqual(['channel' => 'airbnb', 'unit' => $this->unit->id]);

    $this->getJson("/api/public/units/{$this->unit->id}/availability?from=2026-12-01&to=2026-12-31")->assertOk()
        ->assertJsonPath('data.unavailable', [['start_date' => '2026-12-10', 'end_date' => '2026-12-13']]);
    $this->postJson('/api/public/bookings', ['unit_id' => $this->unit->id, 'check_in' => '2026-12-12', 'check_out' => '2026-12-14', 'guests' => 1,
        'guest_name' => 'Tamu', 'guest_email' => 'tamu@example.com', 'guest_phone' => '+6281234567890'])->assertConflict();
    $this->getJson('/api/erp/availability-blocks')->assertOk()->assertJsonPath('data.0.kind', 'external')->assertJsonPath('data.0.channel', 'airbnb');
    $this->getJson('/api/erp/calendar-events')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.status', 'closed')->assertJsonPath('data.0.bookings', []);

    // Only the addresses that were checked are used, over HTTPS and without following redirects.
    [, $options] = $this->requests[0];
    expect($options['curl'][CURLOPT_RESOLVE])->toBe(['www.airbnb.com:443:93.184.215.14'])->and($options['allow_redirects'])->toBeFalse()->and($options['verify'] ?? true)->toBeTrue();
});

it('refuses addresses that are not a calendar somewhere else', function (string $url) {
    connectCalendar(url: $url)->assertUnprocessable()->assertJsonValidationErrors(['url']);
    expect($this->requests)->toBe([])->and(CalendarFeed::withoutGlobalScope(TenantScope::class)->count())->toBe(0);
})->with(['http://www.airbnb.com/a.ics', 'https://127.0.0.1/a.ics', 'https://[::1]/a.ics', 'https://localhost/a.ics', 'https://www.airbnb.com:8443/a.ics',
    'https://user:pass@www.airbnb.com/a.ics', 'file:///etc/passwd', 'https://2130706433/a.ics', 'https://0x7f.1/a.ics', 'not an address', 'https://API.koristay.com/api/public/ical/abc.ics']);

it('never connects to its own network', function (?array $addresses) {
    $this->dns->hosts['www.airbnb.com'] = $addresses;
    connectCalendar()->assertJsonValidationErrors(['url']);
    expect($this->requests)->toBe([]);

    // Nor when a good address sends it there.
    $this->dns->hosts = ['intern.example.com' => $addresses];
    $this->calendars[AIRBNB] = Http::response('', 302, ['Location' => 'https://intern.example.com/a.ics']);
    connectCalendar()->assertJsonValidationErrors(['url']);
    expect(array_column($this->requests, 0))->toBe([AIRBNB]);
})->with([
    'private' => [['10.0.0.5']], 'loopback' => [['127.0.0.1']], 'cloud metadata' => [['169.254.169.254']], 'shared' => [['100.64.0.1']], 'multicast' => [['224.0.0.1']],
    'one of them private' => [['93.184.215.14', '192.168.1.1']], 'only IPv6' => [['::ffff:127.0.0.1']], 'no address' => [[]], 'DNS does not answer' => [null],
]);

it('follows a few redirects', function () {
    $this->calendars[AIRBNB] = Http::response('', 301, ['Location' => '/calendar/baru.ics']);
    $this->calendars['https://www.airbnb.com/calendar/baru.ics'] = ['a' => ['2026-12-10', '2026-12-13']];
    connectCalendar()->assertCreated();
    expect(closedNights())->toHaveCount(1);

    $this->calendars[BOOKING_COM] = Http::response('', 302, ['Location' => BOOKING_COM]);
    connectCalendar('booking_com', BOOKING_COM)->assertJsonValidationErrors(['url']);
    expect(count($this->requests))->toBe(2 + 4);
});

it('explains why a calendar could not be read', function (Closure $answer, string $message) {
    $this->calendars[AIRBNB] = $answer();
    connectCalendar()->assertJsonPath('errors.url.0', $message);
})->with([
    'gone' => [fn () => Http::response('', 404), 'The other site does not know this address. Copy it again.'],
    'refused' => [fn () => Http::response('', 403), 'The other site does not know this address. Copy it again.'],
    'web page' => [fn () => Http::response('<html></html>'), 'This address does not contain a calendar.'],
    'down' => [fn () => Http::response('', 503), 'The calendar could not be read. Check the address or try again later.'],
    'no connection' => [fn () => Http::failedConnection(), 'The calendar could not be read. Check the address or try again later.'],
]);

it('connects a unit once per site, and a calendar to one unit', function () {
    connectCalendar()->assertCreated();
    connectCalendar('airbnb', BOOKING_COM)->assertJsonValidationErrors(['channel']);
    connectCalendar('booking_com', AIRBNB)->assertJsonValidationErrors(['url']);
    connectCalendar('other', null)->assertCreated();
    connectCalendar('other', null)->assertCreated();
    connectCalendar('expedia', null)->assertJsonValidationErrors(['channel']);
    $this->postJson('/api/erp/calendar-feeds', ['unit_id' => $this->unit->id, 'channel' => 'agoda', 'token' => 'x'])->assertJsonValidationErrors(['token']);
    for ($i = 0; $i < 7; $i++) {
        $this->travel(1)->minute();
        connectCalendar('other', null)->assertCreated();
    }
    connectCalendar('other', null)->assertConflict();
});

it('follows changes in the other calendar', function () {
    $this->calendars[AIRBNB] = ['a' => ['2026-12-10', '2026-12-13'], 'b' => ['2026-12-20', '2026-12-22']];
    connectCalendar()->assertCreated();
    $before = UnitOccupancy::withoutGlobalScope(TenantScope::class)->pluck('ulid', 'starts_on')->all();

    // The first has a new uid, the second moved, the third is new.
    $this->calendars[AIRBNB] = ['z' => ['2026-12-10', '2026-12-13'], 'b' => ['2026-12-21', '2026-12-24'], '12' => ['2026-12-28', '2026-12-29']];
    syncAll();
    expect(closedNights())->toBe([['external', '2026-12-10', '2026-12-13'], ['external', '2026-12-21', '2026-12-24'], ['external', '2026-12-28', '2026-12-29']])
        ->and(UnitOccupancy::withoutGlobalScope(TenantScope::class)->orderBy('starts_on')->first()->ulid)->toBe(array_values($before)[0]);

    $this->calendars[AIRBNB] = [];
    syncAll();
    expect(closedNights())->toBe([])->and(CalendarEvent::withoutGlobalScope(TenantScope::class)->count())->toBe(0);
});

it('keeps past nights when the other site drops them', function () {
    $this->calendars[AIRBNB] = ['a' => ['2026-12-02', '2026-12-04'], 'b' => ['2026-12-04', '2026-12-08']];
    connectCalendar()->assertCreated();
    // December 4 in Bali, still December 3 in UTC.
    $this->travelTo('2026-12-03 17:00:00');
    $this->calendars[AIRBNB] = [];
    syncAll();
    expect(closedNights())->toBe([['external', '2026-12-02', '2026-12-04']]);
});

it('flags a booking on the same nights, closes the nights around it and tells the owner once', function () {
    $booking = calendarStay('2026-12-04', '2026-12-06', ['guest_name' => 'Nadia Putri']);
    $this->calendars[AIRBNB] = ['a' => ['2026-12-01', '2026-12-05'], 'b' => ['2026-12-05', '2026-12-09'], 'c' => ['2026-12-06', '2026-12-07']];
    $id = connectCalendar()->assertCreated()->assertJsonPath('data.conflicts', 2)->json('data.id');

    expect(closedNights())->toBe([['external', '2026-12-01', '2026-12-04'], ['booking', '2026-12-04', '2026-12-06'], ['external', '2026-12-06', '2026-12-09']])
        ->and(calendarLogs())->toBe(['calendar.conflict_found', 'calendar.conflict_found', 'calendar.feed_added']);
    $list = $this->getJson('/api/erp/calendar-events?filter[status]=conflict')->assertOk()->assertJsonCount(2, 'data');
    expect($list->json('data.0'))->toMatchArray(['feed_id' => $id, 'channel' => 'airbnb', 'unit_id' => $this->unit->id, 'start_date' => '2026-12-01', 'end_date' => '2026-12-05', 'status' => 'conflict', 'handled_at' => null])
        ->and($list->json('data.0.bookings'))->toBe([['id' => $booking->id, 'booking_code' => $booking->booking_code, 'status' => 'confirmed', 'check_in' => '2026-12-04', 'check_out' => '2026-12-06']])
        ->and($list->getContent())->not->toContain('Nadia');

    $this->travel(30)->minutes();
    syncAll();
    Notification::assertSentToTimes($this->owner, OwnerCalendarConflict::class, 1);
    Notification::assertSentTo($this->owner, function (OwnerCalendarConflict $mail) use ($booking) {
        $message = $mail->toMail($this->owner);
        expect($message->subject)->toBe('Tanggal bentrok di Suite Taman')
            ->and($message->introLines)->toContain("1 Desember 2026 sampai 5 Desember 2026, bentrok dengan booking {$booking->booking_code}")
            ->and(implode(' ', $message->introLines))->not->toContain('Nadia');

        return true;
    });

    $handle = fn (string $event) => $this->postJson("/api/erp/calendar-events/{$event}/handle");
    $handle($list->json('data.0.id'))->assertOk()->assertJsonPath('data.status', 'handled')->assertJsonPath('data.bookings.0.id', $booking->id);
    $handle($list->json('data.0.id'))->assertOk();
    $this->getJson('/api/erp/calendar-feeds')->assertJsonPath('data.0.conflicts', 1);
    $this->getJson('/api/erp/calendar-events?filter[status]=handled')->assertJsonCount(1, 'data');
    $handle($this->getJson('/api/erp/calendar-events')->collect('data')->firstWhere('status', 'closed')['id'])->assertConflict();
    expect(array_count_values(calendarLogs())['calendar.conflict_handled'])->toBe(1);
    syncAll();
    $this->getJson('/api/erp/calendar-events?filter[status]=handled')->assertJsonCount(1, 'data');
});

it('closes the nights at once when the booking that clashed is cancelled or moved', function (Closure $release) {
    $booking = calendarStay('2026-12-04', '2026-12-06');
    $this->calendars[AIRBNB] = ['a' => ['2026-12-03', '2026-12-07']];
    connectCalendar()->assertJsonPath('data.conflicts', 1);
    $requests = count($this->requests);
    $release($booking);

    expect(collect(closedNights())->where(0, 'external')->flatten()->all())->toBe(['external', '2026-12-03', '2026-12-07'])
        ->and($this->requests)->toHaveCount($requests);
    $this->getJson('/api/erp/calendar-events')->assertJsonPath('data.0.status', 'closed')->assertJsonPath('data.0.bookings', []);
})->with([
    'cancelled' => [fn (Booking $booking) => test()->postJson("/api/erp/bookings/{$booking->id}/cancel")->assertOk()],
    'moved' => [fn (Booking $booking) => test()->patchJson("/api/erp/bookings/{$booking->id}", ['check_in' => '2026-12-20', 'check_out' => '2026-12-22'])->assertOk()],
    'expired' => [function (Booking $booking) {
        DB::table('bookings')->where('id', $booking->id)->update(['status' => 'pending', 'expires_at' => now()->subMinute()]);
        CancelExpiredPendingBookings::run();
    }],
]);

it('closes the nights at once when a block around them goes', function () {
    $block = $this->postJson('/api/erp/availability-blocks', ['unit_id' => $this->unit->id, 'start_date' => '2026-12-04', 'end_date' => '2026-12-08', 'reason' => 'maintenance'])->assertCreated()->json('data.id');
    $this->calendars[AIRBNB] = ['a' => ['2026-12-04', '2026-12-08']];
    // A block is no guest.
    connectCalendar()->assertJsonPath('data.conflicts', 0);
    expect(closedNights())->toBe([['block', '2026-12-04', '2026-12-08']]);

    $this->patchJson("/api/erp/availability-blocks/{$block}", ['end_date' => '2026-12-06'])->assertOk();
    expect(closedNights())->toBe([['block', '2026-12-04', '2026-12-06'], ['external', '2026-12-06', '2026-12-08']]);
    $this->deleteJson("/api/erp/availability-blocks/{$block}")->assertNoContent();
    expect(closedNights())->toBe([['external', '2026-12-04', '2026-12-08']]);
});

it('knows that Airbnb closes nights without a guest', function () {
    calendarStay('2026-12-04', '2026-12-06');
    $this->calendars[AIRBNB] = ['a' => ['2026-12-03', '2026-12-05', 'Airbnb (Not available)']];
    connectCalendar()->assertJsonPath('data.conflicts', 0);
    expect(closedNights()[0])->toBe(['external', '2026-12-03', '2026-12-04']);

    $this->calendars[BOOKING_COM] = ['a' => ['2026-12-03', '2026-12-05', 'CLOSED - Not available']];
    connectCalendar('booking_com', BOOKING_COM)->assertJsonPath('data.conflicts', 1);
});

it('does not mistake its own booking, sent back by the other site, for a second guest', function (string $from, string $until, string $read, string $status) {
    $id = connectCalendar('booking_com', BOOKING_COM)->json('data.id');
    if ($read === 'before') {
        readCalendar($id);
    }
    $this->travel(1)->hour();
    $booking = calendarStay('2026-12-04', '2026-12-06');
    $this->travel(1)->hour();
    if ($read === 'after') {
        readCalendar($id);
    }
    $this->travel(10)->minutes();
    $this->calendars[BOOKING_COM] = ['a' => [$from, $until, 'CLOSED - Not available']];
    syncAll();

    $this->getJson('/api/erp/calendar-events')->assertJsonPath('data.0.status', $status)->assertJsonPath('data.0.bookings.0.id', $booking->id);
    // Once flagged, reading our calendar later does not hide it.
    readCalendar($id);
    syncAll();
    $this->getJson('/api/erp/calendar-events')->assertJsonPath('data.0.status', $status);
})->with([
    'same nights, read after the booking' => ['2026-12-04', '2026-12-06', 'after', 'closed'],
    'joined with its own nights' => ['2026-12-02', '2026-12-09', 'after', 'closed'],
    'only a part of the booking' => ['2026-12-03', '2026-12-05', 'after', 'conflict'],
    'same nights, read before the booking' => ['2026-12-04', '2026-12-06', 'before', 'conflict'],
    'same nights, never read' => ['2026-12-04', '2026-12-06', 'never', 'conflict'],
]);

it('gives nights that two calendars close to one of them', function () {
    $this->calendars[AIRBNB] = ['a' => ['2026-12-04', '2026-12-08']];
    $this->calendars[BOOKING_COM] = ['b' => ['2026-12-06', '2026-12-10', 'CLOSED - Not available']];
    connectCalendar()->assertCreated();
    connectCalendar('booking_com', BOOKING_COM)->assertJsonPath('data.conflicts', 0);
    expect(closedNights())->toBe([['external', '2026-12-04', '2026-12-08'], ['external', '2026-12-08', '2026-12-10']]);

    $this->calendars[AIRBNB] = [];
    syncAll();
    expect(closedNights())->toBe([['external', '2026-12-06', '2026-12-10']]);
});

it('keeps the nights closed while a calendar cannot be read, and warns the owner once', function () {
    $this->calendars[AIRBNB] = ['a' => ['2026-12-10', '2026-12-13']];
    connectCalendar()->assertCreated();
    $synced = now()->toJSON();
    $this->calendars[AIRBNB] = Http::response('', 404);
    for ($i = 0; $i < 15; $i++) {
        $this->travel(30)->minutes();
        runCalendarSchedule();
        if ($i === 11) {
            Notification::assertNothingSent();
        }
    }
    expect(closedNights())->toHaveCount(1);
    $this->getJson('/api/erp/calendar-feeds')->assertJsonPath('data.0.error', 'not_found')->assertJsonPath('data.0.last_synced_at', $synced)->assertJsonPath('data.0.checked_at', now()->toJSON());
    Notification::assertSentToTimes($this->owner, OwnerCalendarFailed::class, 1);
    Notification::assertSentTo($this->owner, fn (OwnerCalendarFailed $mail) => $mail->toMail($this->owner)->subject === 'Kalender Airbnb di Suite Taman tidak terbaca'
        && str_contains(implode(' ', $mail->toMail($this->owner)->introLines), 'Salin alamat baru dari Airbnb'));

    $this->calendars[AIRBNB] = Http::response(str_replace('END:VEVENT', "RRULE:FREQ=DAILY\r\nEND:VEVENT", icsFile(['a' => ['2026-12-10', '2026-12-13']])));
    $this->travel(30)->minutes();
    runCalendarSchedule();
    $this->getJson('/api/erp/calendar-feeds')->assertJsonPath('data.0.error', 'incomplete')->assertJsonPath('data.0.last_synced_at', now()->toJSON());
    $this->calendars[AIRBNB] = [];
    syncAll();
    $this->getJson('/api/erp/calendar-feeds')->assertJsonPath('data.0.error', null);
});

function runCalendarSchedule(): void
{
    test()->artisan('calendars:sync')->assertSuccessful();
}

it('reads every calendar of an active workspace each half hour', function () {
    connectCalendar()->assertCreated();
    connectCalendar('booking_com', null)->assertCreated();
    $requests = count($this->requests);
    $this->travel(29)->minutes();
    runCalendarSchedule();
    expect($this->requests)->toHaveCount($requests);
    $this->travel(1)->minute();
    runCalendarSchedule();
    runCalendarSchedule();
    expect($this->requests)->toHaveCount($requests + 1);

    $this->travel(1)->hour();
    $this->tenant->forceFill(['status' => 'suspended'])->save();
    runCalendarSchedule();
    syncAll();
    expect($this->requests)->toHaveCount($requests + 1);
});

it('runs one job per calendar at a time', function () {
    connectCalendar()->assertCreated();
    Queue::fake();
    $this->travel(31)->minutes();
    runCalendarSchedule();
    runCalendarSchedule();
    SyncCalendarFeeds::assertPushed(1);
});

it('ignores an answer for an address that was replaced in the meantime', function () {
    connectCalendar()->assertCreated();
    $feed = CalendarFeed::withoutGlobalScope(TenantScope::class)->sole();
    $this->calendars[AIRBNB] = ['a' => ['2026-12-10', '2026-12-13']];
    Http::fake();
    $this->app->instance(Dns::class, new class($feed) extends Dns
    {
        public function __construct(private CalendarFeed $feed) {}

        public function addresses(string $name): ?array
        {
            $this->feed->forceFill(['url' => BOOKING_COM])->save();

            return ['93.184.215.14'];
        }
    });
    SyncCalendarFeeds::run($feed->id);
    expect(closedNights())->toBe([]);
});

it('gives another site a calendar without details or its own nights', function () {
    $this->calendars[AIRBNB] = ['a' => ['2026-12-10', '2026-12-13']];
    $this->calendars[BOOKING_COM] = ['b' => ['2026-12-20', '2026-12-22']];
    $airbnb = connectCalendar()->json('data.id');
    $booking = connectCalendar('booking_com', BOOKING_COM)->json('data.id');
    $stay = calendarStay('2026-12-04', '2026-12-06', ['guest_name' => 'Nadia Putri', 'guest_email' => 'nadia@example.com']);
    calendarStay('2026-12-14', '2026-12-16')->forceFill(['status' => 'cancelled'])->save();
    $this->postJson('/api/erp/availability-blocks', ['unit_id' => $this->unit->id, 'start_date' => '2026-12-24', 'end_date' => '2026-12-26', 'reason' => 'owner_use', 'note' => 'Keluarga'])->assertCreated();

    $file = readCalendar($airbnb);
    preg_match_all('/DTSTART;VALUE=DATE:(\d+)\r\nDTEND;VALUE=DATE:(\d+)\r\nSUMMARY:(.+)\r\n/', $file, $events, PREG_SET_ORDER);
    expect(array_map(fn (array $event) => array_slice($event, 1), $events))->toBe([
        ['20261204', '20261206', 'KoriStay (Reserved)'], ['20261220', '20261222', 'KoriStay (Not available)'], ['20261224', '20261226', 'KoriStay (Not available)'],
    ])
        ->and($file)->toStartWith("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//KoriStay//Calendar//EN\r\n")->toEndWith("END:VEVENT\r\nEND:VCALENDAR\r\n")
        ->and($file)->toContain('UID:'.$stay->occupancy()->withoutGlobalScope(TenantScope::class)->first()->ulid.'@koristay.com', 'DTSTAMP:20261201T030000Z')
        ->and($file)->not->toContain('Nadia')->not->toContain('nadia')->not->toContain($stay->booking_code)->not->toContain('Keluarga')
        ->and(readCalendar($booking))->toContain('DTSTART;VALUE=DATE:20261210')->not->toContain('20261220')
        ->and(CalendarFeed::withoutGlobalScope(TenantScope::class)->whereNotNull('read_at')->count())->toBe(2);
});

it('leaves out nights that are over at the property', function () {
    $id = connectCalendar(url: null)->json('data.id');
    calendarStay('2026-12-02', '2026-12-04');
    // December 4 in Bali.
    $this->travelTo('2026-12-03 17:00:00');
    expect(readCalendar($id))->not->toContain('BEGIN:VEVENT');
});

it('stops an address that was replaced, removed or belongs to a closed workspace', function () {
    $feed = connectCalendar(url: null)->json('data');
    $path = fn (array $feed) => parse_url($feed['export_url'], PHP_URL_PATH);
    // Sites call this without signing in, and like the real ones without a workspace header.
    $status = fn (string $path) => $this->call('GET', $path)->status();
    expect($status($path($feed)))->toBe(200)->and($this->call('GET', $path($feed))->headers->get('Content-Type'))->toBe('text/calendar; charset=utf-8');

    $new = $this->postJson("/api/erp/calendar-feeds/{$feed['id']}/link")->assertOk()->assertJsonPath('data.read_at', null)->json('data');
    expect($status($path($feed)))->toBe(404)->and($status($path($new)))->toBe(200);
    $this->tenant->forceFill(['status' => 'suspended'])->save();
    expect($status($path($new)))->toBe(404);
    $this->tenant->forceFill(['status' => 'active'])->save();
    $this->deleteJson("/api/erp/calendar-feeds/{$feed['id']}")->assertNoContent();
    expect($status($path($new)))->toBe(404)
        ->and(calendarLogs())->toBe(['calendar.feed_added', 'calendar.link_replaced', 'calendar.feed_removed']);
});

it('counts only wrong addresses, because one site reads many calendars', function () {
    $path = parse_url(connectCalendar(url: null)->json('data.export_url'), PHP_URL_PATH);
    $this->app['auth']->forgetGuards();
    for ($i = 0; $i < 70; $i++) {
        $last = $this->call('GET', $path)->status();
    }
    expect($last)->toBe(200);
    for ($i = 0; $i < 31; $i++) {
        $last = $this->call('GET', '/api/public/ical/salah.ics')->status();
    }
    expect($last)->toBe(429);
});

it('changes or removes the address it reads', function () {
    $this->calendars[AIRBNB] = ['a' => ['2026-12-10', '2026-12-13']];
    $this->calendars[BOOKING_COM] = ['b' => ['2026-12-20', '2026-12-22']];
    $id = connectCalendar(url: null)->assertJsonPath('data.import_host', null)->json('data.id');
    $this->postJson("/api/erp/calendar-feeds/{$id}/sync")->assertConflict();
    $change = fn (?string $url) => $this->patchJson("/api/erp/calendar-feeds/{$id}", ['url' => $url]);
    $change(AIRBNB)->assertOk()->assertJsonPath('data.import_host', 'www.airbnb.com');
    expect(closedNights())->toBe([['external', '2026-12-10', '2026-12-13']]);
    $change(BOOKING_COM)->assertOk();
    expect(closedNights())->toBe([['external', '2026-12-20', '2026-12-22']]);
    $change('https://salah.example.com/a.ics')->assertJsonValidationErrors(['url']);
    expect(closedNights())->toHaveCount(1);
    $change(null)->assertOk()->assertJsonPath('data.import_host', null)->assertJsonPath('data.last_synced_at', null);
    expect(closedNights())->toBe([]);
    $this->patchJson("/api/erp/calendar-feeds/{$id}", [])->assertJsonValidationErrors(['url']);
});

it('opens the nights when a connection is removed', function () {
    $this->calendars[AIRBNB] = ['a' => ['2026-12-04', '2026-12-08']];
    $this->calendars[BOOKING_COM] = ['b' => ['2026-12-04', '2026-12-06']];
    $id = connectCalendar()->json('data.id');
    connectCalendar('booking_com', BOOKING_COM)->assertCreated();
    $this->deleteJson("/api/erp/calendar-feeds/{$id}")->assertNoContent();
    // The other calendar still closes its part.
    expect(closedNights())->toBe([['external', '2026-12-04', '2026-12-06']]);
});

it('reads a calendar again on request', function () {
    $id = connectCalendar()->json('data.id');
    $this->calendars[AIRBNB] = ['a' => ['2026-12-10', '2026-12-13']];
    $this->postJson("/api/erp/calendar-feeds/{$id}/sync")->assertOk()->assertJsonPath('data.error', null);
    expect(closedNights())->toHaveCount(1);
    $this->calendars[AIRBNB] = Http::response('', 500);
    $this->postJson("/api/erp/calendar-feeds/{$id}/sync")->assertOk()->assertJsonPath('data.error', 'unreachable');
    expect(closedNights())->toHaveCount(1);
});

it('is only for staff who manage availability, within their properties', function () {
    $this->calendars[AIRBNB] = ['a' => ['2026-12-10', '2026-12-13']];
    calendarStay('2026-12-12', '2026-12-15');
    $id = connectCalendar()->json('data.id');
    $event = $this->getJson('/api/erp/calendar-events')->json('data.0.id');
    $canggu = Property::factory()->for($this->tenant)->create();
    $elsewhere = Unit::factory()->for($this->tenant)->create(['property_id' => $canggu->id]);

    SeedDefaultRoles::run($this->tenant);
    $staff = User::factory()->create();
    $member = TenantMember::factory()->for($this->tenant)->for($staff)->create();
    $allow = function (array $permissions, Property $property) use ($member, $staff) {
        Sanctum::actingAs($this->owner);
        $role = $this->postJson('/api/erp/roles', ['name' => 'Peran '.count($permissions).$property->id, 'permissions' => $permissions])->assertCreated()->json('data.id');
        $this->putJson("/api/erp/staff/{$member->ulid}/roles", ['role_ids' => [$role]])->assertOk();
        $this->putJson("/api/erp/staff/{$member->ulid}/properties", ['property_access' => 'selected', 'property_ids' => [$property->ulid]])->assertOk();
        Sanctum::actingAs($staff);
    };

    $allow(['bookings.view'], $this->ubud);
    $this->getJson('/api/erp/calendar-feeds')->assertForbidden();
    connectCalendar('agoda', null)->assertForbidden();
    $this->postJson("/api/erp/calendar-events/{$event}/handle")->assertForbidden();
    $this->getJson('/api/erp/calendar-events')->assertOk()->assertJsonCount(1, 'data');

    $allow(['bookings.view', 'availability.manage'], $canggu);
    $this->getJson('/api/erp/calendar-feeds')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/erp/calendar-events')->assertOk()->assertJsonCount(0, 'data');
    connectCalendar('agoda', null)->assertJsonValidationErrors(['unit_id']);
    connectCalendar('agoda', null, $elsewhere)->assertCreated();
    foreach ([['patch', '', ['url' => null]], ['delete', '', []], ['post', '/link', []], ['post', '/sync', []]] as [$method, $path, $body]) {
        $this->json($method, "/api/erp/calendar-feeds/{$id}{$path}", $body)->assertNotFound();
    }
    $this->postJson("/api/erp/calendar-events/{$event}/handle")->assertNotFound();

    $other = Tenant::factory()->create();
    addWorkspaceMember($this->owner, $other, 'owner');
    Sanctum::actingAs($this->owner);
    $this->withHeader('X-Tenant', $other->slug);
    $this->getJson('/api/erp/calendar-feeds')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/erp/calendar-events')->assertOk()->assertJsonCount(0, 'data');
    $this->deleteJson("/api/erp/calendar-feeds/{$id}")->assertNotFound();
    connectCalendar('agoda', null)->assertJsonValidationErrors(['unit_id']);
    // Another workspace may use the same calendar, because nobody can tell whose it is.
    connectCalendar('airbnb', AIRBNB, Unit::factory()->for($other)->create())->assertCreated();
});

it('filters connections and events', function () {
    $second = Unit::factory()->for($this->tenant)->create();
    $this->calendars[AIRBNB] = ['a' => ['2026-12-10', '2026-12-13']];
    $this->calendars[BOOKING_COM] = ['b' => ['2026-12-20', '2026-12-22']];
    $first = connectCalendar()->json('data.id');
    connectCalendar('booking_com', BOOKING_COM, $second)->assertCreated();
    foreach (["filter[unit_id]={$this->unit->id}", "filter[property_id]={$this->ubud->ulid}"] as $filter) {
        $this->getJson("/api/erp/calendar-feeds?{$filter}")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first);
        $this->getJson("/api/erp/calendar-events?{$filter}")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.feed_id', $first);
    }
    $this->getJson("/api/erp/calendar-events?filter[feed_id]={$first}")->assertJsonCount(1, 'data');
    $this->getJson('/api/erp/calendar-events')->assertJsonCount(2, 'data')->assertJsonPath('data.1.property_id', null);
    $this->getJson('/api/erp/calendar-events?filter[status]=salah')->assertUnprocessable();
});

it('locks the workspace before it divides the nights', function () {
    $booking = calendarStay('2026-12-04', '2026-12-06');
    $this->calendars[AIRBNB] = ['a' => ['2026-12-03', '2026-12-07']];
    connectCalendar()->assertCreated();
    DB::enableQueryLog();
    DB::transaction(fn () => $booking->forceFill(['status' => 'cancelled'])->save());
    $queries = collect(DB::getQueryLog())->pluck('query');
    $lock = $queries->search(fn (string $query) => str_contains($query, 'from "tenants"') && str_ends_with($query, 'for update'));
    $read = $queries->search(fn (string $query) => str_contains($query, 'from "calendar_events"'));

    expect($lock)->toBeInt()->toBeLessThan($read);
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'SQLite has no row locks.');
