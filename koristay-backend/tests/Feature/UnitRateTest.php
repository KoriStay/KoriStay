<?php

use App\Actions\Tenancy\SeedDefaultRoles;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Property;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

// December 2026 starts on a Tuesday: the 4th, 11th, 18th and 25th are Fridays.
beforeEach(function () {
    $this->travelTo('2026-12-01 03:00:00');
    $this->tenant = Tenant::factory()->create();
    $this->other = Tenant::factory()->create();
    $this->owner = User::factory()->create();
    addWorkspaceMember($this->owner, $this->tenant, 'owner');
    $this->staff = User::factory()->create();
    $this->member = TenantMember::factory()->for($this->tenant)->for($this->staff)->create();
    SeedDefaultRoles::run($this->tenant);
    $this->ubud = Property::factory()->for($this->tenant)->create(['name' => 'Ubud']);
    $this->canggu = Property::factory()->for($this->tenant)->create(['name' => 'Canggu', 'slug' => 'canggu', 'code' => 'CGU']);
    $this->withHeader('X-Tenant', $this->tenant->slug);
    Sanctum::actingAs($this->owner);
    $this->unit = $this->postJson('/api/erp/units', ['name' => 'Kamar Taman', 'slug' => 'kamar-taman', 'base_price' => 500000, 'weekend_price' => 700000, 'property_id' => $this->ubud->ulid])
        ->assertCreated()->assertJsonPath('data.weekend_price', 700000)->assertJsonPath('data.min_nights', 1)->json('data.id');
    $this->away = $this->postJson('/api/erp/units', ['name' => 'Kamar Pantai', 'slug' => 'kamar-pantai', 'base_price' => 800000, 'property_id' => $this->canggu->ulid])
        ->assertCreated()->assertJsonPath('data.weekend_price', null)->json('data.id');
    $this->rates = "/api/erp/units/{$this->unit}/rates";
});

/**
 * @param  array<string, mixed>  $overrides
 */
function addRate(array $overrides = []): TestResponse
{
    return test()->postJson(test()->rates, [
        'kind' => 'season', 'name' => 'Natal dan Tahun Baru', 'start_date' => '2026-12-20', 'end_date' => '2026-12-31',
        'price' => 900000, 'weekend_price' => 1100000, 'min_nights' => 3, ...$overrides,
    ]);
}

function quoteStay(string $checkIn, string $checkOut, string $prefix = 'erp'): TestResponse
{
    return test()->getJson("/api/{$prefix}/units/".test()->unit."/quote?check_in={$checkIn}&check_out={$checkOut}");
}

/**
 * @param  array<string, mixed>  $overrides
 */
function bookStay(string $checkIn, string $checkOut, string $path = '/api/erp/bookings', array $overrides = []): TestResponse
{
    return test()->postJson($path, [
        'unit_id' => test()->unit, 'check_in' => $checkIn, 'check_out' => $checkOut, 'guests' => 1,
        'guest_name' => 'Tamu', 'guest_email' => 'tamu@example.com', 'guest_phone' => '+6281234567890', ...$overrides,
    ]);
}

function actAsRateStaff(array $permissions, Property ...$properties): void
{
    Sanctum::actingAs(test()->owner);
    $id = test()->postJson('/api/erp/roles', ['name' => 'Harga '.uniqid(), 'permissions' => $permissions])->assertCreated()->json('data.id');
    test()->putJson('/api/erp/staff/'.test()->member->ulid.'/roles', ['role_ids' => [$id]])->assertOk();
    test()->putJson('/api/erp/staff/'.test()->member->ulid.'/properties', [
        'property_access' => 'selected', 'property_ids' => array_map(fn (Property $property) => $property->ulid, $properties),
    ])->assertOk();
    Sanctum::actingAs(test()->staff);
}

it('prices Friday and Saturday nights at the weekend price', function () {
    quoteStay('2026-12-10', '2026-12-14')->assertOk()->assertJsonPath('data.total_price', 2400000)->assertJsonPath('data.currency_code', 'IDR')
        ->assertJsonPath('data.nights', [
            ['date' => '2026-12-10', 'price' => 500000], ['date' => '2026-12-11', 'price' => 700000],
            ['date' => '2026-12-12', 'price' => 700000], ['date' => '2026-12-13', 'price' => 500000],
        ])->assertJsonPath('data.min_nights', 1)->assertJsonPath('data.meets_min_nights', true);

    $this->getJson("/api/erp/units/{$this->away}/quote?check_in=2026-12-11&check_out=2026-12-13")->assertJsonPath('data.total_price', 1600000);
});

it('prefers special dates over a season and a season over the unit', function () {
    addRate()->assertCreated()->assertJsonPath('data.kind', 'season')->assertJsonPath('data.end_date', '2026-12-31');
    addRate(['kind' => 'special', 'name' => 'Malam Natal', 'start_date' => '2026-12-24', 'end_date' => '2026-12-25', 'price' => 1500000, 'weekend_price' => null, 'min_nights' => null])->assertCreated();

    quoteStay('2026-12-23', '2026-12-27')->assertJsonPath('data.total_price', 5000000)->assertJsonPath('data.min_nights', 3)
        ->assertJsonPath('data.nights.0.price', 900000)->assertJsonPath('data.nights.1.price', 1500000)
        ->assertJsonPath('data.nights.2.price', 1500000)->assertJsonPath('data.nights.3.price', 1100000);
    quoteStay('2026-12-18', '2026-12-21')->assertJsonPath('data.total_price', 2300000)->assertJsonPath('data.min_nights', 1);
    quoteStay('2026-12-31', '2027-01-02')->assertJsonPath('data.total_price', 1600000);

    $this->getJson("/api/erp/units/{$this->unit}/prices?from=2026-12-19&to=2026-12-25")->assertOk()->assertJsonCount(7, 'data.days')
        ->assertJsonPath('data.days.0', ['date' => '2026-12-19', 'price' => 700000, 'weekend' => true, 'min_nights' => 1])
        ->assertJsonPath('data.days.1', ['date' => '2026-12-20', 'price' => 900000, 'weekend' => false, 'min_nights' => 3])
        ->assertJsonPath('data.days.5', ['date' => '2026-12-24', 'price' => 1500000, 'weekend' => false, 'min_nights' => 3])
        ->assertJsonPath('data.days.6', ['date' => '2026-12-25', 'price' => 1500000, 'weekend' => true, 'min_nights' => 3]);
});

it('charges the website and staff the quoted price and keeps every night on the booking', function () {
    addRate()->assertCreated();
    $quote = quoteStay('2026-12-18', '2026-12-22')->json('data');
    $public = quoteStay('2026-12-18', '2026-12-22', 'public')->assertOk()->json('data');
    expect($public)->toBe($quote)->and($quote['total_price'])->toBe(3200000);

    $staff = bookStay('2026-12-18', '2026-12-22')->assertCreated()->assertJsonPath('data.total_price', 3200000)->assertJsonPath('data.nightly_rates', $quote['nights'])->json('data.id');
    $this->postJson("/api/erp/bookings/{$staff}/cancel")->assertOk();
    $guest = bookStay('2026-12-18', '2026-12-22', '/api/public/bookings', ['total_price' => 1, 'nightly_rates' => []])->assertCreated()
        ->assertJsonPath('data.total_price', 3200000)->assertJsonMissingPath('data.nightly_rates');
    expect(Booking::withoutGlobalScope(TenantScope::class)->firstWhere('booking_code', $guest->json('data.booking_code'))->nightly_rates)->toBe($quote['nights']);
});

it('holds website guests to the minimum stay of their arrival day, and lets staff record a shorter one', function () {
    addRate()->assertCreated();
    $this->patchJson("/api/erp/units/{$this->unit}", ['min_nights' => 2])->assertOk()->assertJsonPath('data.min_nights', 2);

    bookStay('2026-12-07', '2026-12-08', '/api/public/bookings')->assertJsonValidationErrors(['check_out']);
    bookStay('2026-12-07', '2026-12-09', '/api/public/bookings')->assertCreated();
    bookStay('2026-12-21', '2026-12-23', '/api/public/bookings')->assertJsonValidationErrors(['check_out']);
    // Arriving before the season keeps the ordinary minimum, even when the stay runs into it.
    bookStay('2026-12-18', '2026-12-21', '/api/public/bookings')->assertCreated();
    quoteStay('2026-12-22', '2026-12-23', 'public')->assertJsonPath('data.min_nights', 3)->assertJsonPath('data.meets_min_nights', false);
    bookStay('2026-12-22', '2026-12-23')->assertCreated()->assertJsonPath('data.total_price', 900000);
});

it('leaves existing bookings alone when prices change', function () {
    $booking = bookStay('2026-12-10', '2026-12-12')->assertCreated()->assertJsonPath('data.total_price', 1200000)->json('data');

    $this->patchJson("/api/erp/units/{$this->unit}", ['base_price' => 900000, 'weekend_price' => null])->assertOk();
    addRate(['start_date' => '2026-12-01', 'end_date' => '2026-12-15', 'price' => 2000000, 'weekend_price' => null, 'min_nights' => null])->assertCreated();

    $this->getJson("/api/erp/bookings/{$booking['id']}")->assertJsonPath('data.total_price', 1200000)->assertJsonPath('data.nightly_rates', $booking['nightly_rates']);
    quoteStay('2026-12-10', '2026-12-12')->assertJsonPath('data.total_price', 4000000);
});

it('prices only the new nights when a stay is extended and all of them when it moves unit', function () {
    $id = bookStay('2026-12-10', '2026-12-12')->assertCreated()->json('data.id');
    $this->patchJson("/api/erp/units/{$this->unit}", ['base_price' => 600000, 'weekend_price' => 1000000])->assertOk();

    $this->patchJson("/api/erp/bookings/{$id}", ['check_out' => '2026-12-14'])->assertOk()->assertJsonPath('data.total_price', 2800000)
        ->assertJsonPath('data.nightly_rates', [
            ['date' => '2026-12-10', 'price' => 500000], ['date' => '2026-12-11', 'price' => 700000],
            ['date' => '2026-12-12', 'price' => 1000000], ['date' => '2026-12-13', 'price' => 600000],
        ]);
    $this->patchJson("/api/erp/bookings/{$id}", ['check_in' => '2026-12-11', 'check_out' => '2026-12-12'])->assertOk()->assertJsonPath('data.total_price', 700000);
    $this->patchJson("/api/erp/bookings/{$id}", ['unit_id' => $this->away])->assertOk()->assertJsonPath('data.total_price', 800000)
        ->assertJsonPath('data.nightly_rates', [['date' => '2026-12-11', 'price' => 800000]]);
    $this->patchJson("/api/erp/bookings/{$id}", ['guest_name' => 'Lain'])->assertOk()->assertJsonPath('data.total_price', 800000);
});

it('creates, edits and removes rates with audit records', function () {
    $id = addRate()->assertCreated()->assertJsonPath('data.unit_id', $this->unit)->assertJsonPath('data.price', 900000)
        ->assertJsonPath('data.weekend_price', 1100000)->assertJsonPath('data.min_nights', 3)->assertJsonMissingPath('data.tenant_id')->json('data.id');
    expect(str($id)->isUlid())->toBeTrue();

    addRate(['start_date' => '2026-12-31', 'end_date' => '2027-01-05'])->assertStatus(409)->assertJsonValidationErrors(['start_date']);
    addRate(['start_date' => '2027-01-01', 'end_date' => '2027-01-05', 'name' => 'Awal tahun'])->assertCreated();
    $special = addRate(['kind' => 'special', 'start_date' => '2026-12-31', 'end_date' => '2026-12-31', 'name' => 'Malam tahun baru'])->assertCreated()->json('data.id');
    addRate(['kind' => 'special', 'start_date' => '2026-12-31', 'end_date' => '2026-12-31'])->assertStatus(409);

    $this->patchJson("/api/erp/unit-rates/{$id}", ['end_date' => '2027-01-02'])->assertStatus(409);
    $this->patchJson("/api/erp/unit-rates/{$id}", ['price' => 950000, 'min_nights' => null])->assertOk()->assertJsonPath('data.price', 950000)
        ->assertJsonPath('data.min_nights', null)->assertJsonPath('data.start_date', '2026-12-20');
    $this->getJson($this->rates)->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('data.0.id', $id);
    $this->deleteJson("/api/erp/unit-rates/{$special}")->assertNoContent();
    $this->getJson($this->rates)->assertJsonCount(2, 'data');

    $logs = ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'like', 'rate.%')->orderBy('id')->get();
    expect($logs->pluck('event')->all())->toBe(['rate.created', 'rate.created', 'rate.created', 'rate.updated', 'rate.deleted'])
        ->and($logs[0]->new_values)->toEqual(['kind' => 'season', 'start_date' => '2026-12-20', 'end_date' => '2026-12-31', 'price' => 900000, 'weekend_price' => 1100000, 'min_nights' => 3])
        ->and($logs[3]->old_values)->toEqual(['price' => 900000, 'min_nights' => 3])->and($logs[3]->new_values)->toEqual(['price' => 950000, 'min_nights' => null])
        ->and($logs[0]->property_id)->toBe($this->ubud->id);
});

it('validates rates and unit prices', function () {
    addRate(['kind' => 'promo'])->assertJsonValidationErrors(['kind']);
    addRate(['end_date' => '2026-12-19'])->assertJsonValidationErrors(['end_date']);
    addRate(['price' => -1, 'weekend_price' => 'mahal', 'min_nights' => 0, 'name' => '', 'start_date' => 'besok'])
        ->assertJsonValidationErrors(['price', 'weekend_price', 'min_nights', 'name', 'start_date']);
    addRate(['name' => 'Promo www.contoh.com'])->assertJsonValidationErrors(['name']);
    addRate(['unit_id' => $this->away, 'tenant_id' => $this->other->id])->assertJsonValidationErrors(['unit_id', 'tenant_id']);
    $this->postJson('/api/erp/units/999999/rates', ['kind' => 'season', 'name' => 'x', 'start_date' => '2026-12-20', 'end_date' => '2026-12-21', 'price' => 1])->assertNotFound();

    $id = addRate()->assertCreated()->json('data.id');
    $this->patchJson("/api/erp/unit-rates/{$id}", [])->assertJsonValidationErrors(['rate']);
    $this->patchJson("/api/erp/unit-rates/{$id}", ['kind' => 'special'])->assertJsonValidationErrors(['kind']);
    $this->patchJson("/api/erp/unit-rates/{$id}", ['start_date' => '2027-01-01'])->assertJsonValidationErrors(['end_date']);
    $this->patchJson("/api/erp/units/{$this->unit}", ['min_nights' => 0])->assertJsonValidationErrors(['min_nights']);
    $this->patchJson("/api/erp/units/{$this->unit}", ['weekend_price' => -5])->assertJsonValidationErrors(['weekend_price']);

    quoteStay('2026-12-10', '2026-12-10')->assertJsonValidationErrors(['check_out']);
    quoteStay('2026-12-10', '2028-12-10')->assertJsonValidationErrors(['check_out']);
    $this->getJson("/api/erp/units/{$this->unit}/prices?from=2026-12-10")->assertJsonValidationErrors(['to']);
    $this->getJson("/api/erp/units/{$this->unit}/prices?from=2026-12-10&to=2028-12-10")->assertJsonValidationErrors(['to']);
});

it('requires units.update to set rates, inside the property scope and the workspace', function () {
    $id = addRate()->assertCreated()->json('data.id');
    $far = $this->postJson("/api/erp/units/{$this->away}/rates", ['kind' => 'season', 'name' => 'Jauh', 'start_date' => '2026-12-20', 'end_date' => '2026-12-21', 'price' => 1])->assertCreated()->json('data.id');

    actAsRateStaff(['units.view'], $this->ubud);
    $this->getJson($this->rates)->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/erp/units/{$this->away}/rates")->assertNotFound();
    $this->getJson("/api/erp/units/{$this->away}/quote?check_in=2026-12-10&check_out=2026-12-11")->assertNotFound();
    addRate(['start_date' => '2027-02-01', 'end_date' => '2027-02-02'])->assertForbidden();
    $this->patchJson("/api/erp/unit-rates/{$id}", ['price' => 1])->assertForbidden();
    $this->deleteJson("/api/erp/unit-rates/{$id}")->assertForbidden();

    actAsRateStaff(['units.view', 'units.update'], $this->ubud);
    $this->patchJson("/api/erp/unit-rates/{$id}", ['price' => 910000])->assertOk();
    $this->patchJson("/api/erp/unit-rates/{$far}", ['price' => 1])->assertNotFound();
    $this->deleteJson("/api/erp/unit-rates/{$far}")->assertNotFound();
    $this->postJson("/api/erp/units/{$this->away}/rates", ['kind' => 'season', 'name' => 'x', 'start_date' => '2027-03-01', 'end_date' => '2027-03-02', 'price' => 1])->assertNotFound();

    actAsRateStaff(['bookings.view'], $this->ubud);
    $this->getJson($this->rates)->assertForbidden();
    quoteStay('2026-12-10', '2026-12-11')->assertForbidden();

    $stranger = User::factory()->create();
    addWorkspaceMember($stranger, $this->other, 'owner');
    Sanctum::actingAs($stranger);
    $this->withHeader('X-Tenant', $this->other->slug);
    $this->getJson($this->rates)->assertNotFound();
    $this->patchJson("/api/erp/unit-rates/{$id}", ['price' => 1])->assertNotFound();
    $this->deleteJson("/api/erp/unit-rates/{$id}")->assertNotFound();
    quoteStay('2026-12-10', '2026-12-11')->assertNotFound();
    quoteStay('2026-12-10', '2026-12-11', 'public')->assertNotFound();
});

it('shows visitors prices of published units only', function () {
    addRate()->assertCreated();
    app('auth')->forgetGuards();

    $this->getJson("/api/public/units/{$this->unit}/prices?from=2026-12-19&to=2026-12-20")->assertOk()
        ->assertJsonPath('data.days.1', ['date' => '2026-12-20', 'price' => 900000, 'weekend' => false, 'min_nights' => 3])
        ->assertJsonMissingPath('data.days.0.name');
    $this->getJson('/api/public/units')->assertOk()->assertJsonPath('data.0.weekend_price', 700000)->assertJsonPath('data.0.min_nights', 1);

    Sanctum::actingAs($this->owner);
    $this->patchJson("/api/erp/units/{$this->unit}", ['is_published' => false])->assertOk();
    app('auth')->forgetGuards();
    $this->getJson("/api/public/units/{$this->unit}/prices?from=2026-12-19&to=2026-12-20")->assertNotFound();
    quoteStay('2026-12-19', '2026-12-20', 'public')->assertNotFound();
});

it('removes rates with their unit', function () {
    addRate()->assertCreated();

    $this->deleteJson("/api/erp/units/{$this->unit}")->assertNoContent();
    expect(DB::table('unit_rates')->count())->toBe(0);
});

it('lets the database refuse overlapping rates of one kind and impossible values', function () {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        $this->markTestSkipped('These constraints exist on Postgres only.');
    }
    addRate()->assertCreated();
    $insert = fn (array $values) => fn () => DB::transaction(fn () => DB::table('unit_rates')->insert([
        'ulid' => (string) str()->ulid(), 'tenant_id' => $this->tenant->id, 'unit_id' => $this->unit, 'kind' => 'season', 'name' => 'x',
        'starts_on' => '2027-03-01', 'ends_on' => '2027-03-05', 'price' => 1, ...$values,
    ]));

    expect($insert(['starts_on' => '2026-12-31', 'ends_on' => '2027-01-02']))->toThrow(fn (QueryException $exception) => expect($exception->getCode())->toBe('23P01'))
        ->and($insert(['ends_on' => '2027-02-28']))->toThrow(QueryException::class)
        ->and($insert(['min_nights' => 0]))->toThrow(QueryException::class)
        ->and($insert(['unit_id' => DB::table('units')->insertGetId(['tenant_id' => $this->other->id, 'name' => 'Lain', 'slug' => 'lain', 'base_price' => 1])]))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('units')->where('id', $this->unit)->update(['min_nights' => 0])))->toThrow(QueryException::class);
    $insert(['kind' => 'special', 'starts_on' => '2026-12-31', 'ends_on' => '2026-12-31'])();
    expect(DB::table('unit_rates')->count())->toBe(2);
});
