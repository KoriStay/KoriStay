<?php

namespace Database\Seeders;

use App\Actions\Tenancy\SeedDefaultRoles;
use App\Models\Tenant;
use App\Support\PermissionCatalog;
use Illuminate\Database\Seeder;

class RoleAndPermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        PermissionCatalog::seed();
    }

    public function seedTenantRoles(Tenant $tenant): void
    {
        SeedDefaultRoles::run($tenant);
    }
}
