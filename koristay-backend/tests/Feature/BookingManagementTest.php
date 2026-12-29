<?php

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
    $this->unit = managedUnit('kamar-taman', 750000, $this->ubud, 4);
    $this->suite = managedUnit('suite-kolam', 1200000, $this->canggu, 2);
});

function managedUnit(string $slug, int $price, Property $property, int $guests): int
{
    return test()->postJson('/api/erp/units', [
        'name' => str($slug)->headline()->toString(), 'slug' => $slug, 'base_price' => $price, 'max_guests' => $guests, 'property_id' => $property->ulid,
    ])->assertCreated()->json('data.id');
}

/**
 * @param  array<string, mixed>  $overrides
 */
function recordStay(array $overrides = []): TestResponse
{
    return test()->postJson('/api/erp/bookings', [
        'unit_id' => test()->unit, 'check_in' => '2026-12-10', 'check_out' => '2026-12-12', 'guests' => 2,
        'guest_name' => 'Ayu Lestari', 'guest_email' => 'ayu@example.com', 'guest_phone' => '+62811111111', ...$overrides,
    ]);
}

function actAsBookingStaff(array $permissions, Property ...$properties): void
{
    $id = test()->postJson('/api/erp/roles', ['name' => 'Booking staff', 'permissions' => $permissions])->assertCreated()->json('data.id');
    test()->putJson('/api/erp/staff/'.test()->member->ulid.'/roles', ['role_ids' => [$id]])->assertOk();
    test()->putJson('/api/erp/staff/'.test()->member->ulid.'/properties', [
        'property_access' => 'selected', 'property_ids' => array_map(fn (Property $property) => $property->ulid, $properties),
    ])->assertOk();
    Sanctum::actingAs(test()->staff);
}

it('moves a stay to other dates, prices it again and keeps the booking code', function () {
    $booking = recordStay()->assertCreated()->assertJsonPath('data.total_price', 1500000)->json('data');

    $this->patchJson("/api/erp/bookings/{$booking['id']}", ['check_in' => '2026-12-11', 'check_out' => '2026-12-14', 'total_price' => 1, 'status' => 'cancelled'])
        ->assertOk()->assertJsonPath('data.booking_code', $booking['booking_code'])->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.check_in', '2026-12-11')->assertJsonPath('data.check_out', '2026-12-14')->assertJsonPath('data.total_price', 2250000);

    $range = UnitOccupancy::withoutGlobalScope(TenantScope::class)->where('booking_id', $booking['id'])->sole();
    expect($range->starts_on->toDateString())->toBe('2026-12-11')->and($range->ends_on->toDateString())->toBe('2026-12-14');

    $log = ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'booking.updated')->sole();
    expect($log->old_values)->toEqual(['check_in' => '2026-12-10', 'check_out' => '2026-12-12', 'total_price' => 1500000])
        ->and($log->new_values)->toEqual(['check_in' => '2026-12-11', 'check_out' => '2026-12-14', 'total_price' => 2250000])
        ->and($log->metadata['fields'])->toBe(['check_in', 'check_out'])
        ->and($log->property_id)->toBe($this->ubud->id)->and($log->user_id)->toBe($this->owner->id);
});

it('moves a stay to another unit at that unit price and within its guest limit', function () {
    $id = recordStay(['guests' => 3])->assertCreated()->json('data.id');

    $this->patchJson("/api/erp/bookings/{$id}", ['unit_id' => $this->suite])->assertJsonValidationErrors(['guests']);
    $this->patchJson("/api/erp/bookings/{$id}", ['unit_id' => $this->suite, 'guests' => 2])->assertOk()
        ->assertJsonPath('data.unit_id', $this->suite)->assertJsonPath('data.unit_name', 'Suite Kolam')
        ->assertJsonPath('data.property_id', $this->canggu->ulid)->assertJsonPath('data.total_price', 2400000);

    expect(UnitOccupancy::withoutGlobalScope(TenantScope::class)->where('booking_id', $id)->sole()->unit_id)->toBe($this->suite);
    $log = ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'booking.updated')->sole();
    expect($log->new_values)->toEqual(['unit' => $this->suite, 'guests' => 2, 'total_price' => 2400000])->and($log->property_id)->toBe($this->canggu->id);
    recordStay()->assertCreated();
});

it('refuses a move onto nights that another booking or a block holds', function () {
    $id = recordStay()->assertCreated()->json('data.id');
    recordStay(['check_in' => '2026-12-14', 'check_out' => '2026-12-16', 'guest_email' => 'budi@example.com'])->assertCreated();
    $this->postJson('/api/erp/availability-blocks', ['unit_id' => $this->suite, 'start_date' => '2026-12-10', 'end_date' => '2026-12-12', 'reason' => 'maintenance'])->assertCreated();

    $this->patchJson("/api/erp/bookings/{$id}", ['check_out' => '2026-12-15'])->assertStatus(409)->assertJsonValidationErrors(['check_in']);
    $this->patchJson("/api/erp/bookings/{$id}", ['unit_id' => $this->suite])->assertStatus(409);
    $this->patchJson("/api/erp/bookings/{$id}", ['check_in' => '2026-12-11', 'check_out' => '2026-12-14'])->assertOk();
    expect(Booking::withoutGlobalScope(TenantScope::class)->find($id)->check_out->toDateString())->toBe('2026-12-14');
});

it('changes guest details without touching the price or logging them', function () {
    $id = recordStay()->assertCreated()->json('data.id');

    $this->patchJson("/api/erp/bookings/{$id}", ['guest_name' => 'Ayu L. Rahasia', 'guest_email' => 'AYU.Baru@Example.com', 'guest_phone' => null, 'locale' => 'en', 'guests' => 3])
        ->assertOk()->assertJsonPath('data.guest_name', 'Ayu L. Rahasia')->assertJsonPath('data.guest_email', 'ayu.baru@example.com')
        ->assertJsonPath('data.guest_phone', null)->assertJsonPath('data.locale', 'en')->assertJsonPath('data.guests', 3)->assertJsonPath('data.total_price', 1500000);

    $log = ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'booking.updated')->sole();
    expect($log->metadata['fields'])->toEqualCanonicalizing(['guest_name', 'guest_email', 'guest_phone', 'locale', 'guests'])
        ->and($log->new_values)->toEqual(['guests' => 3])
        ->and(json_encode($log))->not->toContain('Rahasia')->not->toContain('ayu.baru');
    $this->patchJson("/api/erp/bookings/{$id}", ['guests' => 3])->assertOk();
    expect(ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'booking.updated')->count())->toBe(1);
});

it('keeps an internal note for staff only', function () {
    $booking = recordStay(['internal_note' => 'Minta kasur tambahan'])->assertCreated()->assertJsonPath('data.internal_note', 'Minta kasur tambahan')->json('data');

    $this->patchJson("/api/erp/bookings/{$booking['id']}", ['internal_note' => 'Datang malam, sudah transfer'])->assertOk()
        ->assertJsonPath('data.internal_note', 'Datang malam, sudah transfer');
    $this->getJson("/api/erp/bookings/{$booking['id']}")->assertJsonPath('data.internal_note', 'Datang malam, sudah transfer');
    $this->getJson('/api/erp/bookings')->assertJsonPath('data.0.internal_note', 'Datang malam, sudah transfer');
    $this->postJson('/api/public/bookings/lookup', ['booking_code' => $booking['booking_code'], 'guest_email' => 'ayu@example.com'])
        ->assertOk()->assertJsonMissingPath('data.internal_note')->assertDontSee('sudah transfer');
    $this->postJson('/api/public/bookings', [
        'unit_id' => $this->unit, 'check_in' => '2026-12-20', 'check_out' => '2026-12-21', 'guests' => 1, 'guest_name' => 'Tamu',
        'guest_email' => 'tamu@example.com', 'guest_phone' => '+62822222222', 'internal_note' => 'dari tamu',
    ])->assertCreated();
    expect(Booking::withoutGlobalScope(TenantScope::class)->where('guest_email', 'tamu@example.com')->sole()->internal_note)->toBeNull()
        ->and(json_encode(ActivityLog::withoutGlobalScope(TenantScope::class)->get()))->not->toContain('transfer');
    $this->patchJson("/api/erp/bookings/{$booking['id']}", ['internal_note' => str_repeat('a', 2001)])->assertJsonValidationErrors(['internal_note']);
});

it('limits what can change once the stay has started or ended', function () {
    $id = recordStay()->assertCreated()->json('data.id');
    $this->postJson("/api/erp/bookings/{$id}/check-in")->assertOk();

    $this->patchJson("/api/erp/bookings/{$id}", ['check_in' => '2026-12-09'])->assertJsonValidationErrors(['check_in']);
    $this->patchJson("/api/erp/bookings/{$id}", ['check_in' => '2026-12-10', 'check_out' => '2026-12-13'])->assertOk()->assertJsonPath('data.total_price', 2250000);
    $this->postJson("/api/erp/bookings/{$id}/complete", ['reason' => 'Dibayar nanti'])->assertOk();
    $this->patchJson("/api/erp/bookings/{$id}", ['check_out' => '2026-12-14'])->assertStatus(409);
    $this->patchJson("/api/erp/bookings/{$id}", ['guest_name' => 'Lain'])->assertStatus(409);
    $this->patchJson("/api/erp/bookings/{$id}", ['internal_note' => 'Meninggalkan charger'])->assertOk()->assertJsonPath('data.status', 'completed');

    $cancelled = recordStay(['check_in' => '2026-12-20', 'check_out' => '2026-12-21'])->assertCreated()->json('data.id');
    $this->postJson("/api/erp/bookings/{$cancelled}/cancel")->assertOk();
    $this->patchJson("/api/erp/bookings/{$cancelled}", ['check_out' => '2026-12-22'])->assertStatus(409);
    expect(UnitOccupancy::withoutGlobalScope(TenantScope::class)->where('booking_id', $cancelled)->exists())->toBeFalse();
});

it('refuses to change a website booking whose hold has run out', function () {
    $this->postJson('/api/public/bookings', [
        'unit_id' => $this->unit, 'check_in' => '2026-12-20', 'check_out' => '2026-12-21', 'guests' => 1,
        'guest_name' => 'Tamu', 'guest_email' => 'tamu@example.com', 'guest_phone' => '+62822222222',
    ])->assertCreated();
    $id = Booking::withoutGlobalScope(TenantScope::class)->sole()->id;

    $this->patchJson("/api/erp/bookings/{$id}", ['check_out' => '2026-12-22'])->assertOk()->assertJsonPath('data.status', 'pending');
    $this->travel(61)->minutes();
    $this->patchJson("/api/erp/bookings/{$id}", ['check_out' => '2026-12-23'])->assertStatus(409);
});

it('validates changes', function () {
    $id = recordStay()->assertCreated()->json('data.id');

    $this->patchJson("/api/erp/bookings/{$id}", [])->assertJsonValidationErrors(['booking']);
    $this->patchJson("/api/erp/bookings/{$id}", ['total_price' => 1, 'status' => 'cancelled', 'source' => 'villa_web'])->assertJsonValidationErrors(['booking']);
    $this->patchJson("/api/erp/bookings/{$id}", ['check_out' => '2026-12-10'])->assertJsonValidationErrors(['check_out']);
    $this->patchJson("/api/erp/bookings/{$id}", ['check_in' => '2026-12-12'])->assertJsonValidationErrors(['check_out']);
    $this->patchJson("/api/erp/bookings/{$id}", ['check_in' => 'besok', 'guests' => 0, 'guest_email' => 'bukan-email', 'locale' => 'fr', 'unit_id' => 'a'])
        ->assertJsonValidationErrors(['check_in', 'guests', 'guest_email', 'locale', 'unit_id']);
    $this->patchJson("/api/erp/bookings/{$id}", ['unit_id' => 999999])->assertJsonValidationErrors(['unit_id']);
    $this->patchJson('/api/erp/bookings/999999', ['guests' => 1])->assertNotFound();
});

it('requires bookings.update and stays inside the property scope and the workspace', function () {
    $id = recordStay()->assertCreated()->json('data.id');
    $away = recordStay(['unit_id' => $this->suite])->assertCreated()->json('data.id');

    actAsBookingStaff(['bookings.view'], $this->ubud);
    $this->patchJson("/api/erp/bookings/{$id}", ['guests' => 1])->assertForbidden();

    Sanctum::actingAs($this->owner);
    $role = $this->postJson('/api/erp/roles', ['name' => 'Front office', 'permissions' => ['bookings.view', 'bookings.update']])->assertCreated()->json('data.id');
    $this->putJson('/api/erp/staff/'.$this->member->ulid.'/roles', ['role_ids' => [$role]])->assertOk();
    Sanctum::actingAs($this->staff);
    $this->patchJson("/api/erp/bookings/{$id}", ['guests' => 1])->assertOk();
    $this->patchJson("/api/erp/bookings/{$away}", ['guests' => 1])->assertNotFound();
    $this->patchJson("/api/erp/bookings/{$id}", ['unit_id' => $this->suite, 'check_in' => '2026-12-20', 'check_out' => '2026-12-21'])->assertJsonValidationErrors(['unit_id']);
    $this->getJson('/api/erp/guests')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.bookings', 1);

    $stranger = User::factory()->create();
    addWorkspaceMember($stranger, $this->other, 'owner');
    Sanctum::actingAs($stranger);
    $this->withHeader('X-Tenant', $this->other->slug);
    $this->patchJson("/api/erp/bookings/{$id}", ['guests' => 1])->assertNotFound();
    $this->getJson('/api/erp/guests')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/erp/bookings?filter[search]=ayu')->assertOk()->assertJsonCount(0, 'data');
});

it('finds bookings by guest or code and lists one guest history', function () {
    $first = recordStay()->assertCreated()->json('data');
    recordStay(['check_in' => '2026-12-20', 'check_out' => '2026-12-22', 'guest_email' => 'AYU@example.com', 'guest_name' => 'Ayu L.'])->assertCreated();
    recordStay(['unit_id' => $this->suite, 'guest_name' => 'Budi Santoso', 'guest_email' => 'budi@example.com', 'guest_phone' => '+62833333333'])->assertCreated();
    $path = '/api/erp/bookings?filter[search]=';

    $this->getJson($path.'LESTARI')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first['id']);
    $this->getJson($path.'budi@')->assertJsonCount(1, 'data')->assertJsonPath('data.0.guest_name', 'Budi Santoso');
    $this->getJson($path.urlencode('+62833'))->assertJsonCount(1, 'data');
    $this->getJson($path.strtolower($first['booking_code']))->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first['id']);
    $this->getJson($path.'tidak-ada')->assertJsonCount(0, 'data');
    $this->getJson($path.'ayu&filter[status]=confirmed&filter[stay_from]=2026-12-19')->assertJsonCount(1, 'data');
    $this->getJson($path.str_repeat('a', 101))->assertJsonValidationErrors(['filter.search']);
    $this->getJson('/api/erp/bookings?filter[guest_email]=Ayu@Example.com')->assertJsonCount(2, 'data');
    $this->getJson('/api/erp/bookings?filter[guest_email]=ayu')->assertJsonValidationErrors(['filter.guest_email']);
});

it('lists guests with their latest details and stay counts', function () {
    recordStay()->assertCreated();
    $cancelled = recordStay(['check_in' => '2026-12-20', 'check_out' => '2026-12-22', 'guest_name' => 'Ayu L.', 'guest_phone' => '+62899999999'])->assertCreated()->json('data.id');
    $this->postJson("/api/erp/bookings/{$cancelled}/cancel")->assertOk();
    recordStay(['unit_id' => $this->suite, 'guest_name' => 'Budi Santoso', 'guest_email' => 'budi@example.com', 'guest_phone' => null])->assertCreated();

    $this->getJson('/api/erp/guests')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0', ['email' => 'budi@example.com', 'name' => 'Budi Santoso', 'phone' => null, 'bookings' => 1, 'stays' => 1, 'last_check_in' => '2026-12-10'])
        ->assertJsonPath('data.1', ['email' => 'ayu@example.com', 'name' => 'Ayu L.', 'phone' => '+62899999999', 'bookings' => 2, 'stays' => 1, 'last_check_in' => '2026-12-10']);
    $this->getJson('/api/erp/guests?search=lestari')->assertJsonCount(1, 'data')->assertJsonPath('data.0.email', 'ayu@example.com')->assertJsonPath('data.0.bookings', 2);
    $this->getJson('/api/erp/guests?per_page=1&page=2')->assertJsonCount(1, 'data')->assertJsonPath('data.0.email', 'ayu@example.com');

    actAsBookingStaff(['units.view'], $this->ubud);
    $this->getJson('/api/erp/guests')->assertForbidden();
});

it('requires a phone number for bookings from a villa website only', function () {
    $stay = ['unit_id' => $this->unit, 'check_in' => '2026-12-20', 'check_out' => '2026-12-21', 'guests' => 1, 'guest_name' => 'Tamu', 'guest_email' => 'tamu@example.com'];

    $this->postJson('/api/public/bookings', $stay)->assertJsonValidationErrors(['guest_phone']);
    $this->postJson('/api/public/bookings', $stay + ['guest_phone' => '123'])->assertJsonValidationErrors(['guest_phone']);
    $this->postJson('/api/erp/bookings', $stay)->assertCreated();
});

it('lets the database refuse a move that skips the application check', function () {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        $this->markTestSkipped('The exclusion constraint exists on Postgres only.');
    }
    $id = recordStay()->assertCreated()->json('data.id');
    $this->postJson('/api/erp/availability-blocks', ['unit_id' => $this->suite, 'start_date' => '2026-12-10', 'end_date' => '2026-12-12', 'reason' => 'owner_use'])->assertCreated();
    $booking = Booking::withoutGlobalScope(TenantScope::class)->findOrFail($id);
    $booking->unit_id = $this->suite;

    expect(fn () => DB::transaction(fn () => $booking->save()))->toThrow(fn (QueryException $exception) => expect($exception->getCode())->toBe('23P01'));
    expect(Booking::withoutGlobalScope(TenantScope::class)->findOrFail($id)->unit_id)->toBe($this->unit);
});
