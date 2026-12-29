<?php

use App\Actions\Tenancy\SeedDefaultRoles;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingCharge;
use App\Models\BookingDeposit;
use App\Models\Property;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-11-29 04:00:00');
    Notification::fake();
    $this->tenant = Tenant::factory()->create(['currency_code' => 'IDR', 'timezone' => 'Asia/Makassar']);
    SeedDefaultRoles::run($this->tenant);
    $this->property = Property::factory()->for($this->tenant)->create();
    $this->unit = Unit::factory()->for($this->tenant)->create(['property_id' => $this->property->id]);
    $this->booking = Booking::factory()->checkedIn()->create(['unit_id' => $this->unit->id, 'check_in' => '2026-11-25', 'check_out' => '2026-11-29', 'total_price' => 500000, 'guest_email' => 'sarah@example.com']);
    $this->owner = User::factory()->create(['name' => 'Made Suarsana']);
    addWorkspaceMember($this->owner, $this->tenant, 'owner');
    $this->withHeader('X-Tenant', $this->tenant->slug);
    Sanctum::actingAs($this->owner);
});

function depositCall(string $action, array $body, ?Booking $booking = null): TestResponse
{
    return test()->postJson('/api/erp/bookings/'.($booking ?? test()->booking)->id.'/deposits'.($action === 'receive' ? '' : '/'.$action), $body);
}

function receiveDeposit(int $amount = 1000000): TestResponse
{
    return depositCall('receive', ['amount' => $amount, 'method' => 'cash']);
}

function checkOut(array $body = []): TestResponse
{
    return test()->postJson('/api/erp/bookings/'.test()->booking->id.'/complete', $body);
}

function settleRoom(int $amount = 500000): void
{
    test()->postJson('/api/erp/bookings/'.test()->booking->id.'/payments', ['amount' => $amount, 'method' => 'cash'])->assertCreated();
}

it('keeps a deposit apart from what the guest pays', function () {
    $entry = depositCall('receive', ['amount' => 1000000, 'method' => 'cash', 'note' => 'Uang tunai'])->assertCreated();
    expect($entry->json('data'))->toBe(['id' => $entry->json('data.id'), 'kind' => 'received', 'amount' => 1000000, 'method' => 'cash', 'note' => 'Uang tunai',
        'recorded_by' => ['id' => $this->owner->ulid, 'name' => 'Made Suarsana'], 'created_at' => now()->toJSON()])
        ->and($entry->json('summary'))->toBe(['total_price' => 500000, 'currency_code' => 'IDR', 'charges' => 0, 'paid' => 0, 'refunded' => 0, 'balance_due' => 500000, 'deposit_held' => 1000000, 'status' => 'unpaid']);
    $this->getJson("/api/erp/bookings/{$this->booking->id}")->assertJsonPath('data.payment.deposit_held', 1000000);
    $this->getJson('/api/erp/bookings')->assertJsonPath('data.0.payment.deposit_held', 1000000)->assertJsonPath('data.0.payment.balance_due', 500000);
    $this->getJson('/api/erp/reports/monthly?month=2026-11')->assertJsonPath('data.payments.received', 0);

    depositCall('return', ['amount' => 400000, 'method' => 'bank_transfer'])->assertCreated()->assertJsonPath('data.kind', 'returned')->assertJsonPath('summary.deposit_held', 600000);
    depositCall('return', ['amount' => 600001, 'method' => 'cash'])->assertJsonValidationErrors(['amount']);
    depositCall('return', ['amount' => 600000, 'method' => 'cash'])->assertCreated()->assertJsonPath('summary.deposit_held', 0);
    $this->getJson("/api/erp/bookings/{$this->booking->id}/deposits")->assertOk()->assertJsonPath('data.*.amount', [1000000, 400000, 600000])->assertJsonPath('summary.paid', 0);
});

it('settles a part of the bill with the deposit', function () {
    receiveDeposit()->assertCreated();
    settleRoom();
    $this->postJson("/api/erp/bookings/{$this->booking->id}/charges", ['description' => 'Gelas pecah', 'price' => 150000])->assertCreated();

    depositCall('use', ['amount' => 150000])->assertJsonValidationErrors(['note']);
    depositCall('use', ['amount' => 150001, 'note' => 'Gelas pecah'])->assertJsonValidationErrors(['amount']);
    depositCall('use', ['amount' => 150000, 'method' => 'cash', 'note' => 'Gelas pecah'])->assertJsonValidationErrors(['method']);
    depositCall('use', ['amount' => 150000, 'note' => 'Gelas pecah'])->assertCreated()->assertJsonPath('data.kind', 'used')->assertJsonPath('data.method', null)
        ->assertJsonPath('summary.balance_due', 0)->assertJsonPath('summary.status', 'paid')->assertJsonPath('summary.deposit_held', 850000);
    // It is a payment now, with the same reason.
    $this->getJson("/api/erp/bookings/{$this->booking->id}/payments")->assertJsonCount(2, 'data')->assertJsonPath('data.1.method', 'deposit')
        ->assertJsonPath('data.1.amount', 150000)->assertJsonPath('data.1.note', 'Gelas pecah');
    $this->getJson('/api/erp/reports/monthly?month=2026-11')->assertJsonPath('data.payments.received', 650000);
    expect(DB::table('booking_deposits')->where('kind', 'used')->value('payment_id'))->toBe(DB::table('payments')->where('method', 'deposit')->value('id'));
    // Nobody can claim a deposit as an ordinary payment.
    $this->postJson("/api/erp/bookings/{$this->booking->id}/payments", ['amount' => 1, 'method' => 'deposit'])->assertJsonValidationErrors(['method']);

    $logs = ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'like', 'deposit.%')->orderBy('id')->get();
    expect($logs->pluck('event')->all())->toBe(['deposit.received', 'deposit.used'])->and($logs->pluck('new_values')->all())->toEqual([['amount' => 1000000, 'method' => 'cash'], ['amount' => 150000]])
        ->and($logs[0]->property_id)->toBe($this->property->id)->and(json_encode($logs))->not->toContain('Gelas');
});

it('never uses more than the deposit', function () {
    receiveDeposit(100000)->assertCreated();
    depositCall('use', ['amount' => 100001, 'note' => 'Kamar'])->assertJsonValidationErrors(['amount']);
    depositCall('use', ['amount' => 100000, 'note' => 'Kamar'])->assertCreated()->assertJsonPath('summary.balance_due', 400000)->assertJsonPath('summary.deposit_held', 0);
    depositCall('use', ['amount' => 1, 'note' => 'Kamar'])->assertJsonValidationErrors(['amount']);
});

it('follows the stay', function (string $status, int $receive, int $return, int $use) {
    BookingDeposit::forceCreate(['tenant_id' => $this->tenant->id, 'booking_id' => $this->booking->id, 'kind' => 'received', 'amount' => 1000, 'method' => 'cash']);
    $this->booking->forceFill(['status' => $status])->save();
    receiveDeposit()->assertStatus($receive);
    depositCall('return', ['amount' => 1, 'method' => 'cash'])->assertStatus($return);
    depositCall('use', ['amount' => 1, 'note' => 'Kerusakan'])->assertStatus($use);
})->with([['pending', 409, 201, 409], ['confirmed', 201, 201, 201], ['checked_in', 201, 201, 201], ['completed', 409, 201, 201], ['cancelled', 409, 201, 409]]);

it('checks an entry', function (array $body, string $field) {
    depositCall('receive', ['amount' => 1, 'method' => 'cash', ...$body])->assertUnprocessable()->assertJsonValidationErrors([$field]);
})->with([[['amount' => 0], 'amount'], [['amount' => null], 'amount'], [['method' => null], 'method'], [['method' => 'gateway'], 'method'], [['method' => 'deposit'], 'method'],
    [['note' => str_repeat('a', 501)], 'note'], [['kind' => 'used'], 'kind'], [['recorded_by' => 1], 'recorded_by']]);

it('asks why a guest leaves with money open', function (int $paid, int $deposit) {
    if ($paid) {
        settleRoom($paid);
    }
    if ($deposit) {
        receiveDeposit($deposit)->assertCreated();
    }
    checkOut()->assertJsonValidationErrors(['reason']);
    checkOut(['reason' => '   '])->assertJsonValidationErrors(['reason']);
    checkOut(['reason' => str_repeat('a', 501)])->assertJsonValidationErrors(['reason']);
    expect($this->booking->fresh()->status->value)->toBe('checked_in');
    checkOut(['reason' => 'Dibayar perusahaan akhir bulan'])->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.unsettled_reason', 'Dibayar perusahaan akhir bulan');
    expect(json_encode(ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'booking.status_changed')->get()))->not->toContain('perusahaan');
})->with(['nothing paid' => [0, 0], 'partly paid' => [499999, 0], 'deposit still here' => [500000, 1]]);

it('asks nothing when all is settled', function (array $body) {
    settleRoom();
    receiveDeposit(1000)->assertCreated();
    depositCall('return', ['amount' => 1000, 'method' => 'cash'])->assertCreated();
    checkOut($body)->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.unsettled_reason', null);
})->with(['no reason' => [[]], 'a reason nobody needs' => [['reason' => 'Tidak perlu']]]);

it('needs no reason for other changes', function () {
    $this->postJson("/api/erp/bookings/{$this->booking->id}/complete", ['status' => 'cancelled'])->assertJsonValidationErrors(['status']);
    $booking = Booking::factory()->confirmed()->create(['unit_id' => $this->unit->id, 'total_price' => 100]);
    $this->postJson("/api/erp/bookings/{$booking->id}/check-in")->assertOk()->assertJsonPath('data.unsettled_reason', null);
});

it('shows the guest the extra charges, but no deposit or reason', function () {
    foreach ([['Laundry', 2, 240000, '2026-11-27'], ['Antar-jemput bandara', 1, 450000, '2026-11-25']] as [$name, $quantity, $amount, $day]) {
        BookingCharge::forceCreate(['tenant_id' => $this->tenant->id, 'booking_id' => $this->booking->id, 'description' => $name, 'quantity' => $quantity, 'amount' => $amount, 'charged_on' => $day]);
    }
    receiveDeposit()->assertCreated();
    checkOut(['reason' => 'Ditagih nanti'])->assertOk();
    app('auth')->forgetGuards();
    $found = $this->postJson('/api/public/bookings/lookup', ['booking_code' => $this->booking->booking_code, 'guest_email' => 'sarah@example.com'])->assertOk()->assertJsonPath('data.total_price', 500000)
        ->assertJsonPath('data.charges', [
            ['description' => 'Antar-jemput bandara', 'quantity' => 1, 'amount' => 450000, 'charged_on' => '2026-11-25'],
            ['description' => 'Laundry', 'quantity' => 2, 'amount' => 240000, 'charged_on' => '2026-11-27'],
        ]);
    expect($found->json('data'))->not->toHaveKeys(['payment', 'unsettled_reason', 'deposits'])->and($found->getContent())->not->toContain('Ditagih nanti');
});

it('is for staff who record payments, within their properties', function (string $role, int $read, int $write) {
    $user = User::factory()->create();
    $member = addWorkspaceMember($user, $this->tenant, $role);
    $path = "/api/erp/bookings/{$this->booking->id}/deposits";
    Sanctum::actingAs($user);
    $this->getJson($path)->assertStatus($read);
    receiveDeposit()->assertStatus($write);
    foreach (['return' => ['amount' => 1, 'method' => 'cash'], 'use' => ['amount' => 1, 'note' => 'Kerusakan']] as $action => $body) {
        depositCall($action, $body)->assertStatus($write);
    }

    Sanctum::actingAs($this->owner);
    $away = Property::factory()->for($this->tenant)->create();
    $this->putJson("/api/erp/staff/{$member->ulid}/properties", ['property_access' => 'selected', 'property_ids' => [$away->ulid]])->assertOk();
    Sanctum::actingAs($user->fresh());
    $this->getJson($path)->assertStatus($read === 200 ? 404 : 403);
    receiveDeposit()->assertStatus($write === 201 ? 404 : 403);
})->with([['manager', 200, 201], ['front_desk', 200, 201], ['accountant', 200, 201], ['housekeeping', 403, 403]]);

it('refuses entries that do not add up', function (Closure $entry) {
    $row = fn (array $values) => BookingDeposit::forceCreate(['tenant_id' => $this->tenant->id, 'booking_id' => $this->booking->id, 'kind' => 'received', 'amount' => 1, 'method' => 'cash', ...$values]);
    expect(fn () => $row($entry()))->toThrow(QueryException::class);
})->with([
    'nothing' => [fn () => ['amount' => 0]], 'received without a method' => [fn () => ['method' => null]], 'used without a payment' => [fn () => ['kind' => 'used', 'method' => null, 'note' => 'a']],
])->skip(fn () => DB::getDriverName() !== 'pgsql', 'SQLite has no check constraints here.');
