<?php

use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Support\TenantContext;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);

    $this->tenantA = Tenant::factory()->create(['name' => 'Villa A', 'slug' => 'villa-a']);
    $this->tenantB = Tenant::factory()->create(['name' => 'Villa B', 'slug' => 'villa-b']);

    app(TenantContext::class)->setTenant($this->tenantA);
    Unit::create(['name' => 'Unit A', 'slug' => 'unit-a', 'base_price' => 100000]);

    app(TenantContext::class)->setTenant($this->tenantB);
    Unit::create(['name' => 'Unit B', 'slug' => 'unit-b', 'base_price' => 200000]);

    app()->forgetInstance(TenantContext::class);
    setPermissionsTeamId(null);

    $this->tenantlessUser = User::forceCreate([
        'name' => 'No Tenant',
        'email' => 'no-tenant@example.com',
        'password' => 'password123',
    ])->fresh();
});

it('rejects a tenantless user on erp routes even with a role in the requested tenant', function () {
    app(RoleAndPermissionSeeder::class)->seedTenantRoles($this->tenantA);
    setPermissionsTeamId($this->tenantA->id);
    $this->tenantlessUser->assignRole('front_desk');
    setPermissionsTeamId(null);

    Sanctum::actingAs(User::find($this->tenantlessUser->id));

    $this->getJson('/api/erp/units', ['X-Tenant' => 'villa-a'])->assertForbidden();
});

it('rejects a tenantless user on erp routes without a role', function () {
    Sanctum::actingAs($this->tenantlessUser);

    $this->getJson('/api/erp/units', ['X-Tenant' => 'villa-a'])->assertForbidden();
});

it('still lets a tenantless user read public routes through the tenant header', function () {
    Sanctum::actingAs($this->tenantlessUser);

    $this->getJson('/api/public/units', ['X-Tenant' => 'villa-b'])
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Unit B');
});

it('rejects a staff request for a different workspace without membership', function () {
    $staff = User::forceCreate([
        'name' => 'Staff A',
        'email' => 'staff-a@example.com',
        'password' => 'password123',
    ]);
    addWorkspaceMember($staff, $this->tenantA, 'owner');
    setPermissionsTeamId(null);

    Sanctum::actingAs(User::find($staff->id));

    $this->getJson('/api/erp/units', ['X-Tenant' => 'villa-b'])
        ->assertForbidden();
});

it('requires an explicit workspace and clears privileges between requests', function () {
    $user = $this->tenantlessUser;
    addWorkspaceMember($user, $this->tenantA, 'owner');
    addWorkspaceMember($user, $this->tenantB);
    Sanctum::actingAs($user);
    $this->getJson('/api/erp/units')->assertForbidden();
    $this->getJson('/api/erp/units', ['X-Tenant' => 'villa-a'])->assertOk()->assertJsonPath('data.0.name', 'Unit A');
    $this->getJson('/api/erp/units', ['X-Tenant' => 'villa-b'])->assertForbidden();
    $this->getJson('/api/erp/units', ['X-Tenant' => 'villa-a'])->assertOk();
    expect(app(TenantContext::class)->id())->toBeNull()->and(getPermissionsTeamId())->toBeNull();
});

it('honours active staff roles only in their own workspace', function () {
    $user = $this->tenantlessUser;
    addWorkspaceMember($user, $this->tenantA, 'front_desk');
    $staff = addWorkspaceMember($user, $this->tenantB, 'housekeeping');
    Sanctum::actingAs($user);
    $this->getJson('/api/erp/units', ['X-Tenant' => 'villa-a'])->assertOk()->assertJsonPath('data.0.name', 'Unit A');
    $this->getJson('/api/erp/units', ['X-Tenant' => 'villa-b'])->assertOk()->assertJsonPath('data.0.name', 'Unit B');
    $staff->forceFill(['status' => 'suspended'])->save();
    $this->getJson('/api/erp/units', ['X-Tenant' => 'villa-b'])->assertForbidden();
    $this->getJson('/api/erp/units', ['X-Tenant' => 'villa-a'])->assertOk();
});

it('records the real super admin when entering a tenant without membership', function () {
    $user = User::factory()->create(['is_super_admin' => true]);
    Sanctum::actingAs($user);
    $this->getJson('/api/erp/units', ['X-Tenant' => 'villa-b'])->assertOk()->assertJsonPath('data.0.name', 'Unit B');
    $this->assertDatabaseHas('activity_logs', ['user_id' => $user->id, 'tenant_id' => $this->tenantB->id, 'event' => 'admin.tenant_accessed']);
});

it('logs in globally and returns public workspace identifiers', function () {
    $user = $this->tenantlessUser;
    addWorkspaceMember($user, $this->tenantA, 'owner');
    addWorkspaceMember($user, $this->tenantB, 'front_desk');
    $this->postJson('/api/auth/login', ['email' => strtoupper($user->email), 'password' => 'password123'])
        ->assertOk()->assertJsonPath('user.id', $user->ulid)->assertJsonCount(2, 'workspaces')
        ->assertJsonFragment(['id' => $this->tenantA->ulid, 'is_owner' => true])
        ->assertJsonFragment(['id' => $this->tenantB->ulid, 'is_owner' => false]);
});

it('blocks suspended accounts across workspaces', function () {
    $user = $this->tenantlessUser;
    addWorkspaceMember($user, $this->tenantA, 'owner');
    $user->forceFill(['status' => 'suspended'])->save();
    $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password123'])->assertUnprocessable();
    Sanctum::actingAs($user);
    $this->getJson('/api/erp/units', ['X-Tenant' => 'villa-a'])->assertForbidden();
});
