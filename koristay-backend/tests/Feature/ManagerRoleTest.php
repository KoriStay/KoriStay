<?php

use App\Actions\Tenancy\SeedDefaultRoles;
use App\Models\Booking;
use App\Models\Property;
use App\Models\Role;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\TenantInvitation;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
    $this->tenant = Tenant::factory()->create(['plan' => 'business']);
    $this->property = Property::factory()->for($this->tenant)->create();
    $this->unit = Unit::factory()->for($this->tenant)->create(['property_id' => $this->property->id]);
    $this->owner = User::factory()->create();
    $this->ownerMember = addWorkspaceMember($this->owner, $this->tenant, 'owner');
    $this->manager = User::factory()->create();
    $this->managerMember = addWorkspaceMember($this->manager, $this->tenant, 'manager');
    $this->withHeader('X-Tenant', $this->tenant->slug);
    Sanctum::actingAs($this->manager);
});

function defaultRole(string $name): Role
{
    return Role::withoutGlobalScope(TenantScope::class)->where('tenant_id', test()->tenant->id)->where('name', $name)->sole();
}

it('has every permission of the other default roles', function () {
    $permissions = fn (string $role) => defaultRole($role)->permissions()->pluck('name')->all();
    expect(array_diff([...$permissions('front_desk'), ...$permissions('accountant'), ...$permissions('housekeeping')], $permissions('manager')))->toBe([]);
});

it('runs the place day to day', function () {
    $booking = Booking::factory()->confirmed()->create(['unit_id' => $this->unit->id]);
    $unit = $this->unit->id;
    foreach ([
        ['get', 'dashboard'], ['get', 'reports/monthly'], ['get', 'settings'], ['get', 'bank-accounts'], ['get', 'roles'], ['get', 'staff'], ['get', 'calendar-feeds'], ['get', 'website'], ['get', 'guests'], ['get', 'properties'],
        ['patch', "units/{$unit}", ['base_price' => 900000]],
        ['patch', "properties/{$this->property->ulid}", ['city' => 'Ubud']],
        ['post', "units/{$unit}/rates", ['kind' => 'special', 'name' => 'Natal', 'start_date' => '2030-12-24', 'end_date' => '2030-12-25', 'price' => 1500000]],
        ['post', 'availability-blocks', ['unit_id' => $unit, 'start_date' => '2029-01-10', 'end_date' => '2029-01-12', 'reason' => 'maintenance']],
        ['post', 'calendar-feeds', ['unit_id' => $unit, 'channel' => 'airbnb']],
        ['post', "bookings/{$booking->id}/payments", ['amount' => 100000, 'method' => 'cash']],
        ['post', "bookings/{$booking->id}/refunds", ['amount' => 50000, 'method' => 'cash', 'note' => 'Pindah tanggal']],
        ['patch', "housekeeping/{$unit}", ['status' => 'cleaning']],
        ['post', 'units', ['name' => 'Kamar Baru', 'slug' => 'kamar-baru', 'base_price' => 500000]],
    ] as $call) {
        [$method, $path, $body] = [...$call, []];
        $response = $this->json($method, "/api/erp/{$path}", $body);
        expect($response->status())->toBeIn([200, 201], "{$method} {$path}: {$response->getContent()}");
    }
    $website = $this->getJson('/api/erp/website')->json('data');
    $revision = $this->patchJson('/api/erp/website/draft', ['revision' => $website['revision'], 'content' => $website['draft']])->assertOk()->json('data.revision');
    // Without a photo the website is not complete, but the manager got as far as the check.
    $this->postJson('/api/erp/website/publish', ['revision' => $revision])->assertUnprocessable();

    $report = $this->postJson('/api/erp/maintenance-reports', ['unit_id' => $unit, 'description' => 'Lampu mati'])->assertCreated()->json('data.id');
    $this->postJson("/api/erp/maintenance-reports/{$report}/resolve")->assertOk();
    $desk = User::factory()->create();
    addWorkspaceMember($desk, $this->tenant, 'front_desk');
    Sanctum::actingAs($desk);
    $change = $this->postJson('/api/erp/change-requests', ['area' => 'price', 'unit_id' => $unit, 'body' => 'Harga Natal'])->assertCreated()->json('data.id');
    Sanctum::actingAs($this->manager);
    $this->postJson("/api/erp/change-requests/{$change}/done")->assertOk();
});

it('leaves the rest to the owner', function () {
    $role = defaultRole('front_desk')->ulid;
    foreach ([
        ['patch', 'settings', ['name' => 'Nama lain']],
        ['post', 'bank-accounts', ['bank_name' => 'BCA', 'account_number' => '7710223841', 'account_holder' => 'Bukan Pemilik']],
        ['post', 'roles', ['name' => 'Peran', 'permissions' => []]],
        ['patch', "roles/{$role}", ['name' => 'Peran']],
        ['delete', "roles/{$role}"],
        ['delete', "units/{$this->unit->id}"],
        ['post', 'properties', ['name' => 'Canggu']],
        ['delete', "properties/{$this->property->ulid}"],
        ['get', 'activity-logs'],
        ['put', "staff/{$this->managerMember->ulid}/roles", ['role_ids' => []]],
        ['delete', "staff/{$this->managerMember->ulid}"],
    ] as $call) {
        [$method, $path, $body] = [...$call, []];
        $response = $this->json($method, "/api/erp/{$path}", $body);
        expect($response->status())->toBe(403, "{$method} {$path}: {$response->getContent()}");
    }
    // The owner is not even in the list of staff.
    $this->deleteJson("/api/erp/staff/{$this->ownerMember->ulid}")->assertNotFound();
    $this->putJson("/api/erp/staff/{$this->ownerMember->ulid}/roles", ['role_ids' => []])->assertNotFound();
    $this->getJson('/api/admin/tenants')->assertForbidden();
});

it('manages staff up to its own rights', function () {
    $invite = fn (string $email, Role $role) => $this->postJson('/api/erp/staff/invitations', ['email' => $email, 'role_id' => $role->ulid]);
    $invite('desk@example.com', defaultRole('front_desk'))->assertSuccessful();
    $invite('kamar@example.com', defaultRole('housekeeping'))->assertSuccessful();

    Sanctum::actingAs($this->owner);
    $this->postJson('/api/erp/roles', ['name' => 'Admin', 'permissions' => ['settings.update']])->assertCreated();
    Sanctum::actingAs($this->manager);
    $admin = Role::withoutGlobalScope(TenantScope::class)->where('name', 'Admin')->sole();
    $invite('admin@example.com', $admin)->assertForbidden();

    $cleaner = addWorkspaceMember(User::factory()->create(), $this->tenant, 'housekeeping');
    $this->putJson("/api/erp/staff/{$cleaner->ulid}/roles", ['role_ids' => [defaultRole('front_desk')->ulid]])->assertOk();
    $this->putJson("/api/erp/staff/{$cleaner->ulid}/roles", ['role_ids' => [$admin->ulid]])->assertForbidden();
    $this->deleteJson("/api/erp/staff/{$cleaner->ulid}")->assertNoContent();
    expect(TenantInvitation::withoutGlobalScope(TenantScope::class)->count())->toBe(2);
});

it('lets the accountant follow the money without changing a stay', function () {
    $booking = Booking::factory()->confirmed()->create(['unit_id' => $this->unit->id, 'total_price' => 500000]);
    $accountant = User::factory()->create();
    addWorkspaceMember($accountant, $this->tenant, 'accountant');
    Sanctum::actingAs($accountant);
    $unit = $this->unit->id;
    foreach ([
        ['get', 'reports/monthly', 200], ['get', 'units', 200], ['get', 'bookings', 200], ['get', "bookings/{$booking->id}/payments", 200],
        ['post', "bookings/{$booking->id}/payments", 201, ['amount' => 100000, 'method' => 'bank_transfer']],
        ['post', "bookings/{$booking->id}/refunds", 201, ['amount' => 50000, 'method' => 'cash', 'note' => 'Lebih bayar']],
        ['patch', "bookings/{$booking->id}", 403, ['guests' => 1]], ['post', "bookings/{$booking->id}/cancel", 403], ['post', "bookings/{$booking->id}/check-in", 403],
        ['post', 'bookings', 403, ['unit_id' => $unit]], ['patch', "units/{$unit}", 403, ['base_price' => 1]], ['post', 'availability-blocks', 403, ['unit_id' => $unit]],
        ['get', 'housekeeping', 403], ['get', 'staff', 403], ['get', 'settings', 403], ['get', 'website', 403], ['get', 'dashboard', 403], ['get', 'activity-logs', 403],
    ] as $call) {
        [$method, $path, $status, $body] = [...$call, []];
        $response = $this->json($method, "/api/erp/{$path}", $body);
        expect($response->status())->toBe($status, "{$method} {$path}: {$response->getContent()}");
    }
});

it('works only in its own properties', function () {
    $other = Property::factory()->for($this->tenant)->create();
    $away = Unit::factory()->for($this->tenant)->create(['property_id' => $other->id]);
    Sanctum::actingAs($this->owner);
    $this->putJson("/api/erp/staff/{$this->managerMember->ulid}/properties", ['property_access' => 'selected', 'property_ids' => [$this->property->ulid]])->assertOk();
    Sanctum::actingAs($this->manager);
    $this->patchJson("/api/erp/units/{$this->unit->id}", ['base_price' => 900000])->assertOk();
    $this->patchJson("/api/erp/units/{$away->id}", ['base_price' => 900000])->assertNotFound();
    // The website shows every property.
    $this->getJson('/api/erp/website')->assertForbidden();
});

it('adds what is missing and leaves roles of the owner alone', function () {
    $tenant = Tenant::factory()->create();
    Role::forceCreate(['tenant_id' => $tenant->id, 'name' => 'Manager', 'guard_name' => 'web']);
    SeedDefaultRoles::run($tenant);
    SeedDefaultRoles::run($tenant);
    $roles = Role::withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenant->id)->withCount('permissions')->orderBy('id')->pluck('permissions_count', 'name')->all();
    expect($roles)->toBe(['Manager' => 0, 'front_desk' => 9, 'accountant' => 6, 'housekeeping' => 4]);
});
