<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/**
 * @return array<string, int>
 */
function seededCounts(): array
{
    return [
        'permissions' => Permission::count(),
        'roles' => Role::count(),
        'tenants' => Tenant::count(),
        'users' => User::count(),
    ];
}

it('seeds the demo data', function () {
    $this->seed();

    expect(seededCounts())->toBe(['permissions' => 32, 'roles' => 4, 'tenants' => 2, 'users' => 5]);
});

it('can run the seeders again without errors or duplicates', function () {
    $this->seed();
    $this->seed();

    expect(seededCounts())->toBe(['permissions' => 32, 'roles' => 4, 'tenants' => 2, 'users' => 5]);
});

it('seeds a super admin who can open the platform administration', function () {
    $this->seed();

    $this->postJson('/api/auth/login', ['email' => 'admin@koristay.test', 'password' => 'password'])
        ->assertOk()->assertJsonPath('user.is_super_admin', true);

    Sanctum::actingAs(User::where('is_super_admin', true)->sole());
    $this->getJson('/api/admin/tenants')->assertOk()->assertJsonPath('meta.total', 2);
});

it('keeps accounts with a known password off every server', function (string $environment) {
    $this->app->detectEnvironment(fn () => $environment);
    $this->artisan('db:seed', ['--force' => true])->assertSuccessful();

    expect(User::count())->toBe(0)->and(Tenant::count())->toBe(0)->and(Permission::count())->toBe(32);
})->with(['production', 'staging', 'demo']);
