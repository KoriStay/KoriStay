<?php

namespace App\Actions\Tenancy;

use App\Models\Role;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use Lorisleiva\Actions\Concerns\AsAction;
use Spatie\Permission\Models\Permission;

class SeedDefaultRoles
{
    use AsAction;

    public function handle(Tenant $tenant): void
    {
        $defaults = [
            'front_desk' => ['units.view', 'bookings.view', 'bookings.create', 'bookings.update', 'bookings.cancel', 'bookings.check-in', 'payments.view', 'payments.record'],
            'housekeeping' => ['units.view', 'bookings.view'],
        ];
        $names = array_unique(array_merge(...array_values($defaults)));
        $permissionsByName = Permission::where('guard_name', 'web')->whereIn('name', $names)->get()->toBase()->keyBy('name');
        foreach (array_diff($names, $permissionsByName->keys()->all()) as $name) {
            $permissionsByName[$name] = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        foreach ($defaults as $name => $permissions) {
            $role = Role::withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenant->id)->firstWhere('name', $name);
            if ($role) {
                continue;
            }

            $role = Role::forceCreate(['tenant_id' => $tenant->id, 'name' => $name, 'guard_name' => 'web']);
            $role->syncPermissions($permissionsByName->only($permissions)->values());
        }
    }
}
