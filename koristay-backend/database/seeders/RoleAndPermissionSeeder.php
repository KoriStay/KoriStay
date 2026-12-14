<?php

namespace Database\Seeders;

use App\Actions\Tenancy\SeedDefaultRoles;
use App\Models\Tenant;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class RoleAndPermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $guard = 'web';

        $permissions = [
            // Units (Villas / Rooms)
            'units.view',
            'units.create',
            'units.update',
            'units.delete',

            // Bookings
            'bookings.view',
            'bookings.create',
            'bookings.update',
            'bookings.cancel',
            'bookings.check-in',

            // Payments
            'payments.view',
            'payments.record',
            'payments.refund',

            'dashboard.view',
            'properties.view', 'properties.create', 'properties.update', 'properties.delete',
            'staff.view', 'staff.invite', 'staff.update', 'staff.remove',
            'roles.view', 'roles.create', 'roles.update', 'roles.delete',
            'settings.view', 'settings.update', 'activity-logs.view',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => $guard]);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function seedTenantRoles(Tenant $tenant): void
    {
        SeedDefaultRoles::run($tenant);
    }
}
