<?php

use App\Models\Tenant;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Schema;

uses(DatabaseMigrations::class);

it('creates the final workspace schema from scratch and rolls back in dependency order', function () {
    expect(Schema::hasColumn('users', 'tenant_id'))->toBeFalse()
        ->and(Schema::hasColumn('tenants', 'is_active'))->toBeFalse();
    $this->seed();
    expect(Tenant::count())->toBe(2);
    $this->artisan('migrate:rollback')->assertSuccessful();
    foreach (['users', 'tenants', 'roles', 'tenant_members', 'tenant_invitations', 'properties', 'property_members', 'activity_logs', 'bookings', 'units', 'payments'] as $table) {
        expect(Schema::hasTable($table))->toBeFalse();
    }
    $this->artisan('migrate')->assertSuccessful();
    $this->seed();
    expect(Tenant::count())->toBe(2);
});
