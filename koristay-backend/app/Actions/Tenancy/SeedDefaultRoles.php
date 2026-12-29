<?php

namespace App\Actions\Tenancy;

use App\Models\Role;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Support\PermissionCatalog;
use Lorisleiva\Actions\Concerns\AsAction;
use Spatie\Permission\Models\Permission;

class SeedDefaultRoles
{
    use AsAction;

    public function handle(Tenant $tenant): void
    {
        PermissionCatalog::seed();
        $defaults = [
            // Runs the place day to day, and can hand out the other roles because it has all of their permissions.
            // Settings, roles, the activity log, deleting units and adding or deleting properties stay with the owner.
            'manager' => [
                'dashboard.view', 'reports.view', 'units.view', 'units.create', 'units.update', 'properties.view', 'properties.update',
                'bookings.view', 'bookings.create', 'bookings.update', 'bookings.cancel', 'bookings.check-in', 'availability.manage',
                'payments.view', 'payments.record', 'payments.refund', 'housekeeping.view', 'housekeeping.update', 'housekeeping.resolve',
                'website.view', 'website.update', 'website.publish', 'staff.view', 'staff.invite', 'staff.update', 'staff.remove',
                'roles.view', 'settings.view',
            ],
            'front_desk' => ['units.view', 'bookings.view', 'bookings.create', 'bookings.update', 'bookings.cancel', 'bookings.check-in', 'payments.view', 'payments.record', 'housekeeping.view'],
            // Accepting a transfer proof also confirms the booking, so that stays with the front desk.
            'accountant' => ['reports.view', 'units.view', 'bookings.view', 'payments.view', 'payments.record', 'payments.refund'],
            'housekeeping' => ['units.view', 'bookings.view', 'housekeeping.view', 'housekeeping.update'],
        ];
        $names = array_unique(array_merge(...array_values($defaults)));
        $permissionsByName = Permission::where('guard_name', 'web')->whereIn('name', $names)->get()->toBase()->keyBy('name');
        foreach ($defaults as $name => $permissions) {
            // A role of the owner's own, such as "Manager", is left as it is.
            if (Role::withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenant->id)->whereRaw('lower(name) = ?', [$name])->exists()) {
                continue;
            }

            $role = Role::forceCreate(['tenant_id' => $tenant->id, 'name' => $name, 'guard_name' => 'web']);
            $role->syncPermissions($permissionsByName->only($permissions)->values());
        }
    }
}
