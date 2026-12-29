<?php

use App\Actions\Booking\CancelExpiredPendingBookings;
use App\Actions\Tenancy\SeedDefaultRoles;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Property;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\UnitOccupancy;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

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
    $this->unit = blockTestUnit('kamar-taman', $this->ubud);
    $this->path = '/api/erp/availability-blocks';
});

function blockTestUnit(string $slug, Property $property): int
{
    return test()->postJson('/api/erp/units', ['name' => Str::headline($slug), 'slug' => $slug, 'base_price' => 750000, 'property_id' => $property->ulid])
        ->assertCreated()->json('data.id');
}

/**
 * @param  array<string, mixed>  $overrides
 */
function postBlock(array $overrides = []): TestResponse
{
    return test()->postJson(test()->path, [
        'unit_id' => test()->unit, 'start_date' => '2026-12-10', 'end_date' => '2026-12-13', 'reason' => 'maintenance', ...$overrides,
    ]);
}

/**
 * @param  array<string, mixed>  $overrides
 */
function postStay(array $overrides = [], string $path = '/api/erp/bookings'): TestResponse
{
    return test()->postJson($path, [
        'unit_id' => test()->unit, 'check_in' => '2026-12-10', 'check_out' => '2026-12-13', 'guests' => 2,
        'guest_name' => 'Tamu', 'guest_email' => 'tamu@example.com', 'guest_phone' => '+6281234567890', ...$overrides,
    ]);
}

function actAsBlockStaff(array $permissions, Property ...$properties): void
{
    $id = test()->postJson('/api/erp/roles', ['name' => 'Block staff', 'permissions' => $permissions])->assertCreated()->json('data.id');
    test()->putJson('/api/erp/staff/'.test()->member->ulid.'/roles', ['role_ids' => [$id]])->assertOk();
    test()->putJson('/api/erp/staff/'.test()->member->ulid.'/properties', [
        'property_access' => 'selected', 'property_ids' => array_map(fn (Property $property) => $property->ulid, $properties),
    ])->assertOk();
    Sanctum::actingAs(test()->staff);
}

it('creates, edits and removes a block with audit records', function () {
    $response = postBlock(['note' => 'Ganti pompa kolam'])->assertCreated()
        ->assertJsonPath('data.kind', 'block')->assertJsonPath('data.unit_id', $this->unit)->assertJsonPath('data.unit_name', 'Kamar Taman')
        ->assertJsonPath('data.property_id', $this->ubud->ulid)->assertJsonPath('data.start_date', '2026-12-10')
        ->assertJsonPath('data.end_date', '2026-12-13')->assertJsonPath('data.reason', 'maintenance')->assertJsonPath('data.note', 'Ganti pompa kolam')
        ->assertJsonMissingPath('data.tenant_id')->assertJsonMissingPath('data.booking_id');
    $id = $response->json('data.id');
    expect(Str::isUlid($id))->toBeTrue();

    $this->patchJson("{$this->path}/{$id}", ['end_date' => '2026-12-15', 'reason' => 'owner_use'])->assertOk()
        ->assertJsonPath('data.start_date', '2026-12-10')->assertJsonPath('data.end_date', '2026-12-15')->assertJsonPath('data.reason', 'owner_use')
        ->assertJsonPath('data.note', 'Ganti pompa kolam');
    $this->getJson($this->path)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
    $this->deleteJson("{$this->path}/{$id}")->assertNoContent();
    $this->getJson($this->path)->assertOk()->assertJsonCount(0, 'data');

    $logs = ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'like', 'block.%')->orderBy('id')->get();
    expect($logs->pluck('event')->all())->toBe(['block.created', 'block.updated', 'block.deleted'])
        ->and($logs[0]->property_id)->toBe($this->ubud->id)
        ->and($logs[0]->new_values)->toEqual(['start_date' => '2026-12-10', 'end_date' => '2026-12-13', 'reason' => 'maintenance'])
        ->and($logs[1]->metadata['fields'])->toBe(['end_date', 'reason'])
        ->and($logs[1]->old_values['end_date'])->toBe('2026-12-13')
        ->and(json_encode($logs->all()))->not->toContain('pompa');
});

it('refuses bookings on blocked nights from the website and from staff', function () {
    postBlock()->assertCreated();

    postStay()->assertStatus(409)->assertJsonValidationErrors(['check_in']);
    postStay(['check_in' => '2026-12-12', 'check_out' => '2026-12-14'], '/api/public/bookings')->assertStatus(409);
    expect(Booking::withoutGlobalScope(TenantScope::class)->count())->toBe(0);
});

it('refuses a block over nights that a booking holds', function () {
    postStay()->assertCreated();

    postBlock(['start_date' => '2026-12-12', 'end_date' => '2026-12-14'])->assertStatus(409)->assertJsonValidationErrors(['start_date']);
    expect(UnitOccupancy::withoutGlobalScope(TenantScope::class)->where('kind', 'block')->count())->toBe(0);
});

it('lets a stay and a block meet on the same day', function () {
    postStay()->assertCreated();
    postBlock(['start_date' => '2026-12-13', 'end_date' => '2026-12-15'])->assertCreated();
    postStay(['check_in' => '2026-12-15', 'check_out' => '2026-12-16'])->assertCreated();
    postBlock(['start_date' => '2026-12-08', 'end_date' => '2026-12-10'])->assertCreated();
});

it('opens the nights again when a booking is cancelled, completed early or expires', function () {
    $id = postStay()->assertCreated()->json('data.id');
    $this->postJson("/api/erp/bookings/{$id}/cancel")->assertOk();
    $block = postBlock()->assertCreated()->json('data.id');
    $this->deleteJson("{$this->path}/{$block}")->assertNoContent();

    postStay(path: '/api/public/bookings')->assertCreated();
    expect(UnitOccupancy::withoutGlobalScope(TenantScope::class)->count())->toBe(1);
    $this->travel(61)->minutes();
    expect(CancelExpiredPendingBookings::run())->toBe(1)
        ->and(UnitOccupancy::withoutGlobalScope(TenantScope::class)->count())->toBe(0);
    postBlock()->assertCreated();
});

it('keeps the occupancy of a booking in step with its status', function () {
    $id = postStay()->assertCreated()->json('data.id');
    $range = fn () => UnitOccupancy::withoutGlobalScope(TenantScope::class)->where('booking_id', $id)->first();

    expect($range()->kind->value)->toBe('booking')->and($range()->starts_on->toDateString())->toBe('2026-12-10')
        ->and($range()->ends_on->toDateString())->toBe('2026-12-13')->and($range()->tenant_id)->toBe($this->tenant->id);
    $this->postJson("/api/erp/bookings/{$id}/check-in")->assertOk();
    expect($range())->not->toBeNull();
    $this->postJson("/api/erp/bookings/{$id}/complete", ['reason' => 'Dibayar nanti'])->assertOk();
    expect($range())->toBeNull();
});

it('moves a block only onto free nights', function () {
    $block = postBlock()->assertCreated()->json('data.id');
    postStay(['check_in' => '2026-12-15', 'check_out' => '2026-12-17'])->assertCreated();

    $this->patchJson("{$this->path}/{$block}", ['end_date' => '2026-12-16'])->assertStatus(409);
    $this->patchJson("{$this->path}/{$block}", ['start_date' => '2026-12-11', 'end_date' => '2026-12-15'])->assertOk();
    $this->patchJson("{$this->path}/{$block}", ['note' => null])->assertOk()->assertJsonPath('data.start_date', '2026-12-11');
});

it('validates block input', function () {
    postBlock(['end_date' => '2026-12-10'])->assertJsonValidationErrors(['end_date']);
    postBlock(['end_date' => '2027-12-12'])->assertJsonValidationErrors(['end_date']);
    postBlock(['reason' => 'holiday'])->assertJsonValidationErrors(['reason']);
    postBlock(['start_date' => '10-12-2026'])->assertJsonValidationErrors(['start_date']);
    postBlock(['note' => str_repeat('a', 501)])->assertJsonValidationErrors(['note']);
    postBlock(['kind' => 'booking', 'tenant_id' => $this->other->id, 'booking_id' => 1])->assertJsonValidationErrors(['kind', 'tenant_id', 'booking_id']);
    postBlock(['unit_id' => 999999])->assertJsonValidationErrors(['unit_id']);

    $block = postBlock()->assertCreated()->json('data.id');
    $this->patchJson("{$this->path}/{$block}", [])->assertJsonValidationErrors(['block']);
    $this->patchJson("{$this->path}/{$block}", ['unit_id' => $this->unit])->assertJsonValidationErrors(['unit_id']);
    $this->patchJson("{$this->path}/{$block}", ['start_date' => '2026-12-13'])->assertJsonValidationErrors(['end_date']);
});

it('requires availability.manage to change blocks and bookings.view to read them', function () {
    $block = postBlock()->assertCreated()->json('data.id');

    actAsBlockStaff(['bookings.view'], $this->ubud);
    $this->getJson($this->path)->assertOk()->assertJsonCount(1, 'data');
    postBlock(['start_date' => '2026-12-20', 'end_date' => '2026-12-21'])->assertForbidden();
    $this->patchJson("{$this->path}/{$block}", ['reason' => 'other'])->assertForbidden();
    $this->deleteJson("{$this->path}/{$block}")->assertForbidden();

    Sanctum::actingAs($this->owner);
    $this->putJson('/api/erp/staff/'.$this->member->ulid.'/roles', ['role_ids' => []])->assertOk();
    Sanctum::actingAs($this->staff);
    $this->getJson($this->path)->assertForbidden();
});

it('limits staff to blocks of their own properties', function () {
    $cangguUnit = blockTestUnit('kamar-pantai', $this->canggu);
    $ubudBlock = postBlock()->assertCreated()->json('data.id');
    $cangguBlock = postBlock(['unit_id' => $cangguUnit])->assertCreated()->json('data.id');

    actAsBlockStaff(['bookings.view', 'availability.manage'], $this->ubud);
    $this->getJson($this->path)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $ubudBlock);
    $this->getJson($this->path.'?filter[unit_id]='.$cangguUnit)->assertOk()->assertJsonCount(0, 'data');
    postBlock(['unit_id' => $cangguUnit, 'start_date' => '2026-12-20', 'end_date' => '2026-12-21'])->assertJsonValidationErrors(['unit_id']);
    $this->patchJson("{$this->path}/{$cangguBlock}", ['reason' => 'other'])->assertNotFound();
    $this->deleteJson("{$this->path}/{$cangguBlock}")->assertNotFound();
    $this->patchJson("{$this->path}/{$ubudBlock}", ['reason' => 'other'])->assertOk();
});

it('keeps blocks inside their workspace', function () {
    $block = postBlock()->assertCreated()->json('data.id');
    $stranger = User::factory()->create();
    addWorkspaceMember($stranger, $this->other, 'owner');
    Sanctum::actingAs($stranger);
    $this->withHeader('X-Tenant', $this->other->slug);

    $this->getJson($this->path)->assertOk()->assertJsonCount(0, 'data');
    postBlock()->assertJsonValidationErrors(['unit_id']);
    $this->patchJson("{$this->path}/{$block}", ['reason' => 'other'])->assertNotFound();
    $this->deleteJson("{$this->path}/{$block}")->assertNotFound();
    $this->getJson("/api/public/units/{$this->unit}/availability?from=2026-12-01&to=2026-12-31")->assertNotFound();
});

it('filters blocks by unit, property and dates', function () {
    $cangguUnit = blockTestUnit('kamar-pantai', $this->canggu);
    $first = postBlock()->assertCreated()->json('data.id');
    $second = postBlock(['unit_id' => $cangguUnit, 'start_date' => '2026-12-20', 'end_date' => '2026-12-22'])->assertCreated()->json('data.id');

    $this->getJson($this->path.'?filter[property_id]='.$this->canggu->ulid)->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $second);
    $this->getJson($this->path.'?filter[unit_id]='.$this->unit)->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first);
    $this->getJson($this->path.'?filter[from]=2026-12-13&filter[to]=2026-12-19')->assertJsonCount(0, 'data');
    $this->getJson($this->path.'?filter[from]=2026-12-12&filter[to]=2026-12-20')->assertJsonCount(2, 'data');
    $this->getJson($this->path.'?filter[from]=kemarin')->assertJsonValidationErrors(['filter.from']);
});

it('shows visitors which nights are taken without saying why', function () {
    postBlock(['note' => 'Rahasia'])->assertCreated();
    postStay(['check_in' => '2026-12-20', 'check_out' => '2026-12-22'])->assertCreated();
    postStay(['check_in' => '2027-02-01', 'check_out' => '2027-02-03'])->assertCreated();
    app('auth')->forgetGuards();

    $response = $this->getJson("/api/public/units/{$this->unit}/availability?from=2026-12-13&to=2026-12-20")->assertOk()
        ->assertJsonPath('data.unit_id', $this->unit)->assertJsonCount(1, 'data.unavailable')
        ->assertJsonPath('data.unavailable.0', ['start_date' => '2026-12-20', 'end_date' => '2026-12-22']);
    expect($response->getContent())->not->toContain('Rahasia')->not->toContain('tamu@example.com');

    $this->getJson("/api/public/units/{$this->unit}/availability?from=2026-12-12&to=2026-12-31")->assertJsonCount(2, 'data.unavailable')
        ->assertJsonPath('data.unavailable.0.start_date', '2026-12-10');
    $this->getJson("/api/public/units/{$this->unit}/availability?from=2026-12-01&to=2028-12-31")->assertJsonValidationErrors(['to']);
    $this->getJson("/api/public/units/{$this->unit}/availability")->assertJsonValidationErrors(['from', 'to']);
});

it('hides the availability of an unpublished unit', function () {
    $this->patchJson("/api/erp/units/{$this->unit}", ['is_published' => false])->assertOk();

    $this->getJson("/api/public/units/{$this->unit}/availability?from=2026-12-01&to=2026-12-31")->assertNotFound();
});

it('removes blocks with their unit', function () {
    postBlock()->assertCreated();

    $this->deleteJson("/api/erp/units/{$this->unit}")->assertNoContent();
    expect(UnitOccupancy::withoutGlobalScope(TenantScope::class)->count())->toBe(0);
});

describe('on Postgres', function () {
    beforeEach(function () {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('The exclusion constraint exists on Postgres only.');
        }
    });

    it('rejects an overlapping range that skips the application check', function (string $kind) {
        postBlock()->assertCreated();
        $booking = $kind === 'booking' ? Booking::withoutGlobalScope(TenantScope::class)->insertGetId([
            'tenant_id' => $this->tenant->id, 'unit_id' => $this->unit, 'booking_code' => 'KS-RAW111', 'guest_name' => 'Tamu',
            'guest_email' => 'tamu@example.com', 'guests' => 2, 'check_in' => '2026-12-20', 'check_out' => '2026-12-21', 'total_price' => 1,
        ]) : null;
        $event = null;
        if ($kind === 'external') {
            $feed = DB::table('calendar_feeds')->insertGetId(['ulid' => (string) Str::ulid(), 'tenant_id' => $this->tenant->id, 'unit_id' => $this->unit, 'channel' => 'other', 'token' => 'raw']);
            $event = DB::table('calendar_events')->insertGetId(['ulid' => (string) Str::ulid(), 'tenant_id' => $this->tenant->id, 'calendar_feed_id' => $feed,
                'uid' => 'raw', 'starts_on' => '2026-12-12', 'ends_on' => '2026-12-14']);
        }

        expect(fn () => DB::table('unit_occupancies')->insert([
            'ulid' => (string) Str::ulid(), 'tenant_id' => $this->tenant->id, 'unit_id' => $this->unit, 'booking_id' => $booking, 'calendar_event_id' => $event,
            'kind' => $kind, 'starts_on' => '2026-12-12', 'ends_on' => '2026-12-14',
        ]))->toThrow(fn (QueryException $exception) => expect($exception->getCode())->toBe('23P01'));
    })->with(['booking', 'block', 'external']);

    it('rejects a range that ends before it starts and a booking range without its booking', function () {
        $insert = fn (array $values) => fn () => DB::transaction(fn () => DB::table('unit_occupancies')->insert([
            'ulid' => (string) Str::ulid(), 'tenant_id' => $this->tenant->id, 'unit_id' => $this->unit, 'kind' => 'block',
            'starts_on' => '2026-12-12', 'ends_on' => '2026-12-14', ...$values,
        ]));

        expect($insert(['ends_on' => '2026-12-12']))->toThrow(QueryException::class)
            ->and($insert(['kind' => 'booking']))->toThrow(QueryException::class)
            ->and($insert(['unit_id' => blockTestUnitOf($this->other)]))->toThrow(QueryException::class);
    });

    it('makes bookings for one unit wait for each other', function (Closure $request) {
        // Not through the API, because this test's own transaction would keep the lock.
        $booking = Booking::factory()->confirmed()->create(['unit_id' => $this->unit, 'check_in' => '2027-01-10', 'check_out' => '2027-01-12'])->id;
        $other = blockTestUnit('kamar-lain', $this->ubud);
        config(['database.connections.second' => config('database.connections.pgsql')]);
        $second = DB::connection('second');
        $second->beginTransaction();

        try {
            $second->statement("SET LOCAL lock_timeout = '300ms'");
            // Someone else is booking this unit at the moment.
            DB::usingConnection('second', fn () => UnitOccupancy::lockNights($this->unit));
            DB::statement("SET LOCAL lock_timeout = '300ms'");
            $this->withoutExceptionHandling();
            expect(fn () => $request($booking))->toThrow(fn (QueryException $exception) => expect($exception->getCode())->toBe('55P03'));

            // Another unit and a change that keeps the nights go on.
            postStay(['unit_id' => $other])->assertCreated();
            $this->patchJson("/api/erp/bookings/{$booking}", ['internal_note' => 'Datang malam'])->assertOk();
        } finally {
            $second->rollBack();
        }
        expect($request($booking)->status())->toBeIn([200, 201]);
    })->with([
        'guest' => [fn () => postStay(path: '/api/public/bookings')],
        'staff' => [fn () => postStay()],
        'new dates' => [fn (int $booking) => test()->patchJson("/api/erp/bookings/{$booking}", ['check_in' => '2026-12-10', 'check_out' => '2026-12-12'])],
    ]);

    it('makes a move wait for the unit it goes to', function () {
        $there = blockTestUnit('kamar-lain', $this->ubud);
        $booking = Booking::factory()->confirmed()->create(['unit_id' => $this->unit, 'check_in' => '2026-12-10', 'check_out' => '2026-12-13'])->id;
        config(['database.connections.second' => config('database.connections.pgsql')]);
        $second = DB::connection('second');
        $second->beginTransaction();

        try {
            $second->statement("SET LOCAL lock_timeout = '300ms'");
            DB::usingConnection('second', fn () => UnitOccupancy::lockNights($there));
            DB::statement("SET LOCAL lock_timeout = '300ms'");
            $this->withoutExceptionHandling();
            expect(fn () => $this->patchJson("/api/erp/bookings/{$booking}", ['unit_id' => $there]))
                ->toThrow(fn (QueryException $exception) => expect($exception->getCode())->toBe('55P03'));
        } finally {
            $second->rollBack();
        }
        $this->patchJson("/api/erp/bookings/{$booking}", ['unit_id' => $there])->assertOk();
    });

    it('lets only one of two simultaneous requests take the same night', function () {
        // The test's own connection sits in a transaction other sessions cannot see, so both sides use their own.
        config(['database.connections.first' => config('database.connections.pgsql'), 'database.connections.second' => config('database.connections.pgsql')]);
        $first = DB::connection('first');
        $second = DB::connection('second');
        $slug = 'race-'.Str::lower(Str::random(8));
        $tenant = $first->table('tenants')->insertGetId(['ulid' => (string) Str::ulid(), 'name' => 'Race', 'slug' => $slug, 'subdomain' => str_replace('-', '', $slug), 'status' => 'active']);
        $unit = $first->table('units')->insertGetId(['tenant_id' => $tenant, 'name' => 'Race', 'slug' => 'race', 'base_price' => 1]);
        $range = fn (string $kind, ?int $booking = null) => [
            'ulid' => (string) Str::ulid(), 'tenant_id' => $tenant, 'unit_id' => $unit, 'booking_id' => $booking,
            'kind' => $kind, 'starts_on' => '2026-12-10', 'ends_on' => '2026-12-13',
        ];

        try {
            // A staff member blocks the nights but has not committed yet.
            $first->beginTransaction();
            $first->table('unit_occupancies')->insert($range('block'));

            // A guest books the same nights at that moment. Postgres makes the booking wait instead of letting it through.
            $second->beginTransaction();
            $second->statement("SET LOCAL lock_timeout = '300ms'");
            $booking = $second->table('bookings')->insertGetId([
                'tenant_id' => $tenant, 'unit_id' => $unit, 'booking_code' => 'KS-'.Str::upper(Str::random(6)), 'guest_name' => 'Tamu',
                'guest_email' => 'tamu@example.com', 'guests' => 2, 'check_in' => '2026-12-12', 'check_out' => '2026-12-14', 'total_price' => 1,
            ]);
            $overlap = [...$range('booking', $booking), 'starts_on' => '2026-12-12', 'ends_on' => '2026-12-14'];
            expect(fn () => $second->table('unit_occupancies')->insert($overlap))
                ->toThrow(fn (QueryException $exception) => expect($exception->getCode())->toBe('55P03'));
            $second->rollBack();

            // Once the block is committed the booking is refused outright, and nothing of it remains.
            $first->commit();
            $second->beginTransaction();
            $booking = $second->table('bookings')->insertGetId([
                'tenant_id' => $tenant, 'unit_id' => $unit, 'booking_code' => 'KS-'.Str::upper(Str::random(6)), 'guest_name' => 'Tamu',
                'guest_email' => 'tamu@example.com', 'guests' => 2, 'check_in' => '2026-12-12', 'check_out' => '2026-12-14', 'total_price' => 1,
            ]);
            expect(fn () => $second->table('unit_occupancies')->insert([...$overlap, 'ulid' => (string) Str::ulid(), 'booking_id' => $booking]))
                ->toThrow(fn (QueryException $exception) => expect($exception->getCode())->toBe('23P01'));
            $second->rollBack();

            expect($first->table('unit_occupancies')->where('unit_id', $unit)->count())->toBe(1)
                ->and($first->table('bookings')->where('unit_id', $unit)->count())->toBe(0);
        } finally {
            foreach ([$first, $second] as $connection) {
                while ($connection->transactionLevel() > 0) {
                    $connection->rollBack();
                }
            }
            $first->table('unit_occupancies')->where('tenant_id', $tenant)->delete();
            $first->table('units')->where('tenant_id', $tenant)->delete();
            $first->table('tenants')->where('id', $tenant)->delete();
            DB::purge('first');
            DB::purge('second');
        }
    });
});

function blockTestUnitOf(Tenant $tenant): int
{
    return DB::table('units')->insertGetId(['tenant_id' => $tenant->id, 'name' => 'Lain', 'slug' => 'lain', 'base_price' => 1]);
}
