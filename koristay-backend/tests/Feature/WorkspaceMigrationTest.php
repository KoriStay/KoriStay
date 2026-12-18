<?php

use App\Enums\TenantPlan;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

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

it('leaves workspaces from before plans existed without a limit they did not agree to', function () {
    $migration = ['--path' => 'database/migrations/2026_12_17_000005_add_plan_to_tenants_table.php'];
    $this->artisan('migrate:rollback', $migration)->assertSuccessful();
    DB::table('tenants')->insert(['ulid' => (string) Str::ulid(), 'name' => 'Villa Lama', 'slug' => 'villa-lama', 'subdomain' => 'villalama', 'status' => 'active']);
    $this->artisan('migrate', $migration)->assertSuccessful();

    $tenant = Tenant::sole();
    expect($tenant->plan)->toBe(TenantPlan::Business)->and($tenant->is_trial)->toBeFalse()->and($tenant->planEnded())->toBeFalse();
});
