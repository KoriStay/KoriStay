<?php

use App\Actions\Tenancy\SeedDefaultRoles;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingCharge;
use App\Models\Property;
use App\Models\Scopes\TenantScope;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    // November 27 in Bali, still November 26 in UTC.
    $this->travelTo('2026-11-26 16:30:00');
    $this->tenant = Tenant::factory()->create(['currency_code' => 'IDR']);
    SeedDefaultRoles::run($this->tenant);
    $this->property = Property::factory()->for($this->tenant)->create(['timezone' => 'Asia/Makassar']);
    $this->unit = Unit::factory()->for($this->tenant)->create(['property_id' => $this->property->id]);
    $this->booking = Booking::factory()->checkedIn()->create(['unit_id' => $this->unit->id, 'check_in' => '2026-11-25', 'check_out' => '2026-11-29', 'total_price' => 1000000]);
    $this->owner = User::factory()->create(['name' => 'Made Suarsana']);
    addWorkspaceMember($this->owner, $this->tenant, 'owner');
    $this->withHeader('X-Tenant', $this->tenant->slug);
    Sanctum::actingAs($this->owner);
});

function addService(string $name = 'Laundry', int $price = 120000, array $extra = []): TestResponse
{
    return test()->postJson('/api/erp/services', ['name' => $name, 'price' => $price, ...$extra]);
}

function addCharge(array $body, ?Booking $booking = null): TestResponse
{
    return test()->postJson('/api/erp/bookings/'.($booking ?? test()->booking)->id.'/charges', $body);
}

function payBill(int $amount, string $kind = 'payments'): TestResponse
{
    return test()->postJson('/api/erp/bookings/'.test()->booking->id.'/'.$kind, ['amount' => $amount, 'method' => 'cash', 'note' => 'Tunai']);
}

function dropCharge(string $id): TestResponse
{
    return test()->deleteJson('/api/erp/bookings/'.test()->booking->id.'/charges/'.$id);
}

it('keeps a list of services', function () {
    $id = addService()->assertCreated()->assertJsonPath('data.is_active', true)->json('data.id');
    addService('Antar-jemput bandara', 450000, ['is_active' => false])->assertCreated();
    $this->getJson('/api/erp/services')->assertOk()->assertJsonPath('data.*.name', ['Antar-jemput bandara', 'Laundry'])->assertJsonPath('data.1', ['id' => $id, 'name' => 'Laundry', 'price' => 120000, 'is_active' => true]);

    $url = "/api/erp/services/{$id}";
    addService('LAUNDRY')->assertJsonValidationErrors(['name']);
    foreach ([['price' => -1], ['price' => 1.5], ['name' => ''], ['name' => str_repeat('a', 151)], ['is_active' => 'maybe'], ['tenant_id' => 1], []] as $wrong) {
        $this->patchJson($url, $wrong)->assertUnprocessable();
    }
    $this->postJson('/api/erp/services', ['name' => 'Spa'])->assertJsonValidationErrors(['price']);
    $this->patchJson($url, ['name' => 'laundry', 'price' => 150000])->assertOk()->assertJsonPath('data.price', 150000);
    $this->patchJson($url, ['price' => 150000])->assertOk();
    $this->deleteJson($url)->assertNoContent();
    $this->getJson('/api/erp/services')->assertJsonCount(1, 'data');
    $logs = ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'like', 'service.%')->orderBy('id')->get();
    expect($logs->pluck('event')->all())->toBe(['service.created', 'service.created', 'service.updated', 'service.deleted'])
        ->and($logs[2]->old_values)->toEqual(['name' => 'Laundry', 'price' => 120000])->and($logs[2]->new_values)->toEqual(['name' => 'laundry', 'price' => 150000]);
});

it('adds a service to the bill at its own price', function () {
    $service = addService()->json('data.id');
    $first = addCharge(['service_id' => $service, 'quantity' => 2])->assertCreated();
    expect($first->json('data'))->toBe(['id' => $first->json('data.id'), 'service_id' => $service, 'description' => 'Laundry', 'quantity' => 2, 'unit_price' => 120000, 'amount' => 240000,
        'charged_on' => '2026-11-27', 'created_by' => ['id' => $this->owner->ulid, 'name' => 'Made Suarsana'], 'created_at' => now()->toJSON()])
        ->and($first->json('summary'))->toBe(['total_price' => 1000000, 'currency_code' => 'IDR', 'charges' => 240000, 'paid' => 0, 'refunded' => 0, 'balance_due' => 1240000, 'status' => 'unpaid']);
    foreach (['price' => 1, 'description' => 'Murah'] as $field => $value) {
        addCharge(['service_id' => $service, $field => $value])->assertUnprocessable();
    }

    // A new price or name does not change what was charged.
    $this->patchJson("/api/erp/services/{$service}", ['price' => 200000, 'name' => 'Laundry kilat'])->assertOk();
    addCharge(['description' => 'Gelas pecah', 'price' => 50000, 'charged_on' => '2026-11-25'])->assertCreated()->assertJsonPath('data.service_id', null)->assertJsonPath('data.quantity', 1);
    $list = $this->getJson("/api/erp/bookings/{$this->booking->id}/charges")->assertOk()->assertJsonPath('data.*.description', ['Gelas pecah', 'Laundry'])
        ->assertJsonPath('data.1.unit_price', 120000)->assertJsonPath('summary.charges', 290000);
    $payment = ['charges' => 290000, 'paid' => 0, 'refunded' => 0, 'balance_due' => 1290000, 'status' => 'unpaid'];
    $this->getJson("/api/erp/bookings/{$this->booking->id}")->assertJsonPath('data.payment', $payment)->assertJsonPath('data.total_price', 1000000);
    $this->getJson('/api/erp/bookings')->assertJsonPath('data.0.payment', $payment);

    // Used, so it can only be switched off.
    $this->deleteJson("/api/erp/services/{$service}")->assertConflict();
    $this->patchJson("/api/erp/services/{$service}", ['is_active' => false])->assertOk();
    addCharge(['service_id' => $service])->assertJsonValidationErrors(['service_id']);
    $logs = ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'charge.added')->orderBy('id')->get();
    expect($logs)->toHaveCount(2)->and($logs[0]->new_values)->toEqual(['amount' => 240000, 'quantity' => 2])->and($logs[0]->property_id)->toBe($this->property->id)
        ->and(json_encode($logs))->not->toContain('Gelas');
});

it('takes payments for the whole bill', function () {
    payBill(1000000)->assertCreated()->assertJsonPath('summary.status', 'paid');
    addCharge(['description' => 'Sarapan', 'price' => 75000, 'quantity' => 10])->assertCreated()->assertJsonPath('summary.status', 'partial')->assertJsonPath('summary.balance_due', 750000);
    payBill(750001)->assertJsonValidationErrors(['amount']);
    payBill(750000)->assertCreated()->assertJsonPath('summary.status', 'paid')->assertJsonPath('summary.balance_due', 0);
});

it('removes a charge until it has been paid', function () {
    $line = fn (int $price) => addCharge(['description' => 'Lainnya', 'price' => $price])->json('data.id');
    [$a, $b] = [$line(100000), $line(300000)];
    payBill(1100000)->assertCreated();
    // The guest paid the room and 100.000 more, so either line may go, but not both.
    dropCharge($b)->assertOk()->assertJsonPath('summary.charges', 100000)->assertJsonPath('summary.balance_due', 0);
    dropCharge($a)->assertConflict();
    payBill(100000, 'refunds')->assertCreated();
    dropCharge($a)->assertOk()->assertJsonPath('summary.charges', 0)->assertJsonPath('summary.status', 'paid');
    dropCharge($a)->assertNotFound();
    $logs = ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'charge.removed')->orderBy('id')->get();
    expect($logs->pluck('old_values')->all())->toEqual([['amount' => 300000, 'quantity' => 1], ['amount' => 100000, 'quantity' => 1]]);
});

it('charges guests only while it makes sense', function (string $status, int $expected) {
    $this->booking->forceFill(['status' => $status])->save();
    addCharge(['description' => 'Gelas pecah', 'price' => 50000])->assertStatus($expected);
})->with([['pending', 409], ['confirmed', 201], ['checked_in', 201], ['completed', 201], ['cancelled', 409]]);

it('puts a charge on a day of the stay', function (string $now, string $day) {
    $this->travelTo($now);
    addCharge(['description' => 'Lainnya', 'price' => 1])->assertCreated()->assertJsonPath('data.charged_on', $day);
})->with(['before' => ['2026-11-01 00:00:00', '2026-11-25'], 'during, in Bali' => ['2026-11-27 16:00:00', '2026-11-28'], 'after' => ['2026-12-05 00:00:00', '2026-11-29']]);

it('checks a charge', function (array $body, string $field) {
    addCharge(['description' => 'Lainnya', 'price' => 1, ...$body])->assertUnprocessable()->assertJsonValidationErrors([$field]);
    expect(BookingCharge::withoutGlobalScope(TenantScope::class)->count())->toBe(0);
})->with([
    'no price' => [['price' => null], 'price'], 'no description' => [['description' => null], 'description'], 'negative' => [['price' => -1], 'price'],
    'no quantity' => [['quantity' => 0], 'quantity'], 'too many' => [['quantity' => 1001], 'quantity'],
    'before the stay' => [['charged_on' => '2026-11-24'], 'charged_on'], 'after the stay' => [['charged_on' => '2026-11-30'], 'charged_on'],
    'unknown service' => [['description' => null, 'price' => null, 'service_id' => '01JQ8K9Z7V4M2T6W3N5X8Y1ABC'], 'service_id'],
    'amount of its own' => [['amount' => 1], 'amount'], 'deposit' => [['kind' => 'deposit'], 'kind'],
]);

it('does not mix currencies', function () {
    $service = addService()->json('data.id');
    $this->booking->forceFill(['currency_code' => 'USD'])->save();
    addCharge(['service_id' => $service])->assertConflict();
    addCharge(['description' => 'Laundry', 'price' => 8])->assertCreated()->assertJsonPath('summary.currency_code', 'USD');
});

it('leaves room for a hundred charges', function () {
    foreach (range(1, 100) as $n) {
        BookingCharge::forceCreate(['tenant_id' => $this->tenant->id, 'booking_id' => $this->booking->id, 'description' => "{$n}", 'amount' => 1, 'charged_on' => '2026-11-25']);
        Service::forceCreate(['tenant_id' => $this->tenant->id, 'name' => "Layanan {$n}", 'price' => 1]);
    }
    addCharge(['description' => 'Satu lagi', 'price' => 1])->assertConflict();
    addService()->assertConflict();
});

it('leaves deposits out of the bill', function () {
    $deposit = BookingCharge::forceCreate(['tenant_id' => $this->tenant->id, 'booking_id' => $this->booking->id, 'kind' => 'deposit', 'description' => 'Deposit', 'amount' => 1000000, 'charged_on' => '2026-11-25']);
    $this->getJson("/api/erp/bookings/{$this->booking->id}/charges")->assertJsonCount(0, 'data')->assertJsonPath('summary.balance_due', 1000000);
    dropCharge($deposit->ulid)->assertNotFound();
});

it('lets those who record payments charge, and those who set prices keep the list', function (string $role, array $expected) {
    $service = addService()->json('data.id');
    $line = addCharge(['service_id' => $service])->json('data.id');
    $user = User::factory()->create();
    addWorkspaceMember($user, $this->tenant, $role);
    Sanctum::actingAs($user);
    $path = "/api/erp/bookings/{$this->booking->id}/charges";
    expect([
        $this->getJson('/api/erp/services')->status(), addService('Spa')->status(), $this->patchJson("/api/erp/services/{$service}", ['price' => 1])->status(),
        $this->getJson($path)->status(), addCharge(['service_id' => $service])->status(), dropCharge($line)->status(),
    ])->toBe($expected);
})->with([
    ['manager', [200, 201, 200, 200, 201, 200]], ['front_desk', [200, 403, 403, 200, 201, 200]],
    ['accountant', [200, 403, 403, 200, 201, 200]], ['housekeeping', [200, 403, 403, 403, 403, 403]],
]);

it('stays within the properties and workspace of the person', function () {
    $service = addService()->json('data.id');
    $line = addCharge(['service_id' => $service])->json('data.id');
    $other = Booking::factory()->confirmed()->create(['unit_id' => $this->unit->id]);
    // A charge belongs to its booking.
    $this->deleteJson("/api/erp/bookings/{$other->id}/charges/{$line}")->assertNotFound();

    $staff = User::factory()->create();
    $member = addWorkspaceMember($staff, $this->tenant, 'manager');
    $away = Property::factory()->for($this->tenant)->create();
    $this->putJson("/api/erp/staff/{$member->ulid}/properties", ['property_access' => 'selected', 'property_ids' => [$away->ulid]])->assertOk();
    Sanctum::actingAs($staff);
    $this->getJson("/api/erp/bookings/{$this->booking->id}/charges")->assertNotFound();
    addCharge(['service_id' => $service])->assertNotFound();
    dropCharge($line)->assertNotFound();
    // Every property shares the list.
    addService('Spa')->assertForbidden();

    $stranger = Tenant::factory()->create();
    addWorkspaceMember($this->owner, $stranger, 'owner');
    Sanctum::actingAs($this->owner);
    $this->withHeader('X-Tenant', $stranger->slug);
    $this->getJson('/api/erp/services')->assertJsonCount(0, 'data');
    $this->patchJson("/api/erp/services/{$service}", ['price' => 1])->assertNotFound();
    addCharge(['service_id' => $service])->assertNotFound();
    $theirs = Booking::factory()->confirmed()->create(['unit_id' => Unit::factory()->for($stranger)->create()->id]);
    addCharge(['service_id' => $service], $theirs)->assertJsonValidationErrors(['service_id']);
});
