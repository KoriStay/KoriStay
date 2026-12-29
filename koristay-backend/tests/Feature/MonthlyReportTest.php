<?php

use App\Actions\Tenancy\SeedDefaultRoles;
use App\Models\Booking;
use App\Models\BookingCharge;
use App\Models\CalendarEvent;
use App\Models\CalendarFeed;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\UnitOccupancy;
use App\Models\User;
use App\Support\PermissionCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-11-26 06:00:00');
    $this->tenant = Tenant::factory()->create(['timezone' => 'Asia/Makassar', 'currency_code' => 'IDR']);
    PermissionCatalog::seed();
    $this->owner = User::factory()->create();
    addWorkspaceMember($this->owner, $this->tenant, 'owner');
    $this->property = Property::factory()->for($this->tenant)->create(['timezone' => 'Asia/Makassar']);
    $this->unit = reportUnit(['name' => 'Suite Taman', 'property_id' => $this->property->id]);
    $this->withHeader('X-Tenant', $this->tenant->slug);
    Sanctum::actingAs($this->owner);
});

/** Units exist since October 11 in Bali, which is still October 10 in UTC. */
function reportUnit(array $extra = []): Unit
{
    $unit = Unit::factory()->for(test()->tenant)->create($extra);
    $unit->forceFill(['created_at' => '2026-10-10 17:00:00'])->save();

    return $unit;
}

/** @param  list<int>  $prices  One per night */
function soldStay(string $from, array $prices, array $extra = []): Booking
{
    $day = CarbonImmutable::parse($from);

    return Booking::factory()->create([
        'unit_id' => test()->unit->id, 'check_in' => $from, 'check_out' => $day->addDays(count($prices))->toDateString(), 'status' => 'confirmed',
        'nightly_rates' => array_map(fn (int $i, int $price) => ['date' => $day->addDays($i)->toDateString(), 'price' => $price], array_keys($prices), $prices),
        'total_price' => array_sum($prices), ...$extra,
    ]);
}

function closeNights(string $kind, string $from, string $until, ?Unit $unit = null, string $reason = 'maintenance'): void
{
    $unit ??= test()->unit;
    $event = null;
    if ($kind === 'external') {
        $feed = CalendarFeed::forceCreate(['tenant_id' => $unit->tenant_id, 'unit_id' => $unit->id, 'channel' => 'airbnb', 'token' => 'rahasia']);
        $event = CalendarEvent::forceCreate(['tenant_id' => $unit->tenant_id, 'calendar_feed_id' => $feed->id, 'uid' => 'a', 'starts_on' => $from, 'ends_on' => $until])->id;
    }
    UnitOccupancy::forceCreate(['tenant_id' => $unit->tenant_id, 'unit_id' => $unit->id, 'kind' => $kind, 'reason' => $kind === 'block' ? $reason : null, 'calendar_event_id' => $event, 'starts_on' => $from, 'ends_on' => $until]);
}

function paid(Booking $booking, int $amount, string $at, string $kind = 'payment', array $extra = []): void
{
    Payment::factory()->create()->forceFill(['tenant_id' => $booking->tenant_id, 'booking_id' => $booking->id, 'amount' => $amount, 'kind' => $kind, 'method' => 'cash', 'status' => 'paid', 'currency_code' => $booking->currency_code, 'paid_at' => $at, ...$extra])->save();
}

function monthReport(string $query = '?month=2026-11'): array
{
    return test()->getJson("/api/erp/reports/monthly{$query}")->assertOk()->json('data');
}

it('adds up a month night by night', function () {
    $hidden = reportUnit(['name' => 'Bungalow Lumbung', 'is_published' => false]);
    $first = soldStay('2026-10-30', [100, 110, 120], ['source' => 'villa_web']);
    $second = soldStay('2026-11-05', [200, 200, 250], ['source' => 'erp_manual', 'status' => 'completed']);
    $third = soldStay('2026-11-29', [300, 300, 300], ['source' => 'villa_web', 'status' => 'checked_in']);
    $fourth = soldStay('2026-11-10', [500, 500], ['source' => 'erp_manual', 'unit_id' => $hidden->id]);
    soldStay('2026-11-10', [900, 900], ['status' => 'pending']);
    soldStay('2026-11-12', [900, 900], ['status' => 'cancelled']);
    closeNights('block', '2026-11-15', '2026-11-17');
    closeNights('block', '2026-11-20', '2026-11-21', reason: 'owner_use');
    closeNights('external', '2026-11-22', '2026-11-25');
    closeNights('block', '2026-11-01', '2026-11-04', $hidden);
    // Midnight in Bali decides the month of a payment.
    paid($first, 330, '2026-10-31 16:00:00');
    paid($second, 400, '2026-11-30 15:59:59');
    paid($second, 50, '2026-11-10 00:00:00', 'refund');
    paid($second, 100, '2026-11-30 16:00:00');
    paid($third, 70, '2026-10-31 15:59:59');
    paid($third, 900, '2026-11-15 00:00:00', extra: ['status' => 'unpaid']);

    $report = monthReport();
    $november = ['available_nights' => 29, 'occupied_nights' => 8, 'closed_nights' => 3, 'external_nights' => 3, 'revenue' => 2370, 'occupancy' => 0.2759, 'average_rate' => 296, 'revenue_per_available' => 82];
    $empty = ['available_nights' => 0, 'occupied_nights' => 0, 'closed_nights' => 0, 'external_nights' => 0, 'revenue' => 0, 'occupancy' => null, 'average_rate' => null, 'revenue_per_available' => null];
    expect($report['month'])->toBe('2026-11')->and($report['currency_code'])->toBe('IDR')->and($report['summary'])->toBe($november)
        ->and($report['history'])->toBe([
            ...array_map(fn (string $month) => ['month' => $month, ...$empty], ['2026-06', '2026-07', '2026-08', '2026-09']),
            // From October 11 on, so 21 nights.
            ['month' => '2026-10', 'available_nights' => 21, 'occupied_nights' => 2, 'closed_nights' => 0, 'external_nights' => 0, 'revenue' => 210, 'occupancy' => 0.0952, 'average_rate' => 105, 'revenue_per_available' => 10],
            ['month' => '2026-11', ...$november],
        ])
        ->and($report['sources'])->toBe([
            ['source' => 'villa_web', 'bookings' => 2, 'nights' => 3, 'revenue' => 720],
            ['source' => 'marketplace', 'bookings' => 0, 'nights' => 0, 'revenue' => 0],
            ['source' => 'erp_manual', 'bookings' => 2, 'nights' => 5, 'revenue' => 1650],
        ])
        ->and($report['units'])->toBe([
            ['unit_id' => $this->unit->id, 'unit_name' => 'Suite Taman', 'property_id' => $this->property->ulid, 'is_published' => true,
                'available_nights' => 27, 'occupied_nights' => 6, 'closed_nights' => 3, 'external_nights' => 3, 'revenue' => 1370, 'occupancy' => 0.2222, 'average_rate' => 228, 'revenue_per_available' => 51],
            // Not on sale, so only the nights that staff booked count.
            ['unit_id' => $hidden->id, 'unit_name' => 'Bungalow Lumbung', 'property_id' => null, 'is_published' => false,
                'available_nights' => 2, 'occupied_nights' => 2, 'closed_nights' => 0, 'external_nights' => 0, 'revenue' => 1000, 'occupancy' => 1, 'average_rate' => 500, 'revenue_per_available' => 500],
        ])
        ->and($report['payments'])->toBe(['received' => 730, 'refunded' => 50, 'net' => 680])
        ->and($report['unpaid']['total'])->toBe(200 + 1000 + 830)
        ->and($report['unpaid']['bookings'])->toHaveCount(3)
        ->and($report['unpaid']['bookings'][0])->toBe(['booking_id' => $second->id, 'booking_code' => $second->booking_code, 'guest_name' => $second->guest_name,
            'unit_id' => $this->unit->id, 'check_in' => '2026-11-05', 'check_out' => '2026-11-08', 'total_price' => 650, 'charges' => 0, 'balance_due' => 200])
        ->and($report['other_currency_bookings'])->toBe(0);
    expect(array_column($report['unpaid']['bookings'], 'booking_id'))->toBe([$second->id, $fourth->id, $third->id]);
});

it('counts a night once when a guest left early and another one came', function () {
    soldStay('2026-11-05', [200, 200, 200], ['status' => 'completed']);
    soldStay('2026-11-07', [150], ['status' => 'confirmed']);
    closeNights('external', '2026-11-05', '2026-11-07');
    expect(monthReport()['summary'])->toMatchArray(['occupied_nights' => 3, 'external_nights' => 0, 'revenue' => 750, 'available_nights' => 30, 'average_rate' => 250]);
});

it('leaves out a stay that ends on the first of the month', function () {
    soldStay('2026-10-30', [200, 200]);
    $report = monthReport();
    expect($report['summary']['occupied_nights'])->toBe(0)->and($report['sources'][0]['bookings'])->toBe(0)->and($report['unpaid'])->toBe(['total' => 0, 'bookings' => []]);
});

it('counts every manual block as closed', function (string $reason) {
    closeNights('block', '2026-10-30', '2026-11-03', reason: $reason);
    expect(monthReport()['summary'])->toMatchArray(['closed_nights' => 2, 'available_nights' => 28, 'occupancy' => 0]);
})->with(['maintenance', 'owner_use', 'other']);

it('uses the price a guest agreed to, not the price of today', function () {
    soldStay('2026-11-05', [200, 300]);
    $this->unit->forceFill(['base_price' => 999999])->save();
    expect(monthReport()['summary']['revenue'])->toBe(500);
});

it('leaves money in another currency out and says so', function () {
    $foreign = soldStay('2026-11-05', [200, 300]);
    $foreign->forceFill(['currency_code' => 'USD'])->save();
    paid($foreign, 100, '2026-11-05 00:00:00');
    soldStay('2026-11-10', [400]);
    $report = monthReport();
    expect($report['summary'])->toMatchArray(['occupied_nights' => 3, 'revenue' => 400])->and($report['payments']['received'])->toBe(0)
        ->and($report['unpaid']['total'])->toBe(400)->and($report['other_currency_bookings'])->toBe(1);
});

it('shows extra charges apart from the rooms', function () {
    $laundry = Service::forceCreate(['tenant_id' => $this->tenant->id, 'name' => 'Laundry', 'price' => 120]);
    $charge = fn (Booking $booking, int $amount, string $day, ?Service $service = null, int $quantity = 1) => BookingCharge::forceCreate(['tenant_id' => $booking->tenant_id, 'booking_id' => $booking->id,
        'service_id' => $service?->id, 'description' => $service->name ?? 'Lainnya', 'quantity' => $quantity, 'amount' => $amount, 'charged_on' => $day]);
    $stay = soldStay('2026-11-28', [200, 200, 200, 200]);
    $charge($stay, 240, '2026-11-29', $laundry, 2);
    $charge($stay, 120, '2026-11-30', $laundry);
    $charge($stay, 50, '2026-11-30');
    $charge($stay, 30, '2026-11-28');
    $charge($stay, 900, '2026-12-01');
    $charge(soldStay('2026-11-10', [200], ['status' => 'cancelled']), 700, '2026-11-10');
    $dollars = soldStay('2026-11-12', [200]);
    $charge($dollars, 5, '2026-11-12');
    $dollars->forceFill(['currency_code' => 'USD'])->save();
    paid($stay, 300, '2026-11-29 00:00:00');

    $report = monthReport();
    expect($report['charges'])->toBe(['total' => 440, 'services' => [
        ['service_id' => $laundry->ulid, 'name' => 'Laundry', 'quantity' => 3, 'amount' => 360],
        ['service_id' => null, 'name' => null, 'quantity' => 2, 'amount' => 80],
    ]])
        ->and($report['summary']['revenue'])->toBe(600)
        // The room for 800 and every charge of the stay, less what was paid.
        ->and($report['unpaid']['bookings'][0])->toMatchArray(['total_price' => 800, 'charges' => 1340, 'balance_due' => 1840])
        ->and(monthReport('?month=2026-12')['charges']['total'])->toBe(900)
        ->and(monthReport('?month=2026-11&filter[unit_id]='.reportUnit()->id)['charges'])->toBe(['total' => 0, 'services' => []]);
});

it('starts with this month at the business', function () {
    expect(monthReport('')['month'])->toBe('2026-11');
    $this->travelTo('2026-11-30 16:00:00');
    expect(monthReport('')['month'])->toBe('2026-12')->and(array_column(monthReport('?month=2027-02')['history'], 'month'))->toBe(['2026-09', '2026-10', '2026-11', '2026-12', '2027-01', '2027-02']);
    foreach (['?month=2026-13', '?month=2026-1', '?month=2019-12', '?month=november', '?filter[unit_id]=x'] as $query) {
        $this->getJson("/api/erp/reports/monthly{$query}")->assertUnprocessable();
    }
});

it('stays within the units that a person may see', function () {
    $away = Property::factory()->for($this->tenant)->create();
    $other = reportUnit(['property_id' => $away->id]);
    soldStay('2026-11-05', [200]);
    paid(soldStay('2026-11-05', [700], ['unit_id' => $other->id]), 300, '2026-11-05 00:00:00');
    $stranger = Tenant::factory()->create();
    $theirs = Unit::factory()->for($stranger)->create();
    soldStay('2026-11-05', [5000], ['unit_id' => $theirs->id]);

    expect(monthReport()['summary']['revenue'])->toBe(900)
        ->and(monthReport("?month=2026-11&filter[unit_id]={$other->id}"))->summary->toMatchArray(['revenue' => 700, 'available_nights' => 30])->payments->toMatchArray(['received' => 300])
        ->and(monthReport("?month=2026-11&filter[property_id]={$this->property->ulid}"))->summary->toMatchArray(['revenue' => 200])->payments->toMatchArray(['received' => 0])
        ->and(monthReport("?month=2026-11&filter[unit_id]={$theirs->id}")['units'])->toBe([]);

    $staff = User::factory()->create();
    $member = addWorkspaceMember($staff, $this->tenant);
    $role = $this->postJson('/api/erp/roles', ['name' => 'Akuntan', 'permissions' => ['reports.view']])->assertCreated()->json('data.id');
    $this->putJson("/api/erp/staff/{$member->ulid}/roles", ['role_ids' => [$role]])->assertOk();
    $this->putJson("/api/erp/staff/{$member->ulid}/properties", ['property_access' => 'selected', 'property_ids' => [$this->property->ulid]])->assertOk();
    Sanctum::actingAs($staff->fresh());
    $report = monthReport();
    expect($report['summary']['revenue'])->toBe(200)->and($report['units'])->toHaveCount(1)->and($report['payments']['received'])->toBe(0)
        // Guests are for staff who may see bookings.
        ->and($report['unpaid'])->toMatchArray(['total' => 200])
        ->and($report['unpaid']['bookings'][0])->toMatchArray(['booking_id' => null, 'booking_code' => null, 'guest_name' => null, 'balance_due' => 200]);
});

it('is for the owner and the manager', function (string $role, int $status) {
    SeedDefaultRoles::run($this->tenant);
    $user = User::factory()->create();
    addWorkspaceMember($user, $this->tenant, $role);
    Sanctum::actingAs($user);
    $this->getJson('/api/erp/reports/monthly')->assertStatus($status);
})->with([['manager', 200], ['front_desk', 403], ['housekeeping', 403]]);

it('reads a busy workspace with a fixed number of queries', function () {
    foreach (range(1, 6) as $n) {
        $unit = reportUnit(['property_id' => $this->property->id]);
        paid(soldStay('2026-11-05', [200, 300], ['unit_id' => $unit->id]), 100, '2026-11-05 00:00:00');
    }
    $count = function () {
        DB::enableQueryLog();
        DB::flushQueryLog();
        monthReport();

        return count(DB::getQueryLog());
    };
    // The first request also signs in.
    $count();
    $before = $count();
    soldStay('2026-11-20', [200]);
    reportUnit();
    expect($count())->toBe($before);
});
