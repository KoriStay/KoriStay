<?php

use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['slug' => 'villa-a']);
    $this->unit = Unit::factory()->for($this->tenant)->create(['name' => 'Unit A']);
});

function publicUnits(array $headers): TestResponse
{
    return test()->getJson('/api/public/units', $headers);
}

it('resolves the tenant from the slug in X-Tenant', function () {
    publicUnits(['X-Tenant' => 'villa-a'])
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Unit A');
});

it('rejects an unknown tenant', function () {
    publicUnits(['X-Tenant' => 'nobody'])->assertForbidden();
});

it('rejects an inactive tenant', function () {
    $this->tenant->forceFill(['status' => 'suspended'])->save();

    publicUnits(['X-Tenant' => 'villa-a'])->assertForbidden();
});

it('rejects staff whose tenant was deactivated after they logged in', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $staff = User::factory()->create();
    addWorkspaceMember($staff, $this->tenant, 'owner');
    $this->tenant->forceFill(['status' => 'suspended'])->save();
    Sanctum::actingAs($staff->fresh());

    $this->getJson('/api/erp/units', ['X-Tenant' => 'villa-a'])
        ->assertForbidden()
        ->assertJsonPath('message', 'Your organization is not active or unavailable.');
});

it('resolves each slug to its own tenant', function () {
    Tenant::factory()->create(['slug' => 'villa-b']);

    publicUnits(['X-Tenant' => 'villa-b'])->assertOk()->assertJsonCount(0, 'data');
});
