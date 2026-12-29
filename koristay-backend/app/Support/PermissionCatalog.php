<?php

namespace App\Support;

use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

final class PermissionCatalog
{
    public const NAMES = [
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
        'availability.manage',

        // Cleaning and repairs
        'housekeeping.view',
        'housekeeping.update',
        'housekeeping.resolve',

        // Payments
        'payments.view',
        'payments.record',
        'payments.refund',

        'dashboard.view',
        'reports.view',
        'properties.view', 'properties.create', 'properties.update', 'properties.delete',
        'staff.view', 'staff.invite', 'staff.update', 'staff.remove',
        'roles.view', 'roles.create', 'roles.update', 'roles.delete',
        'settings.view', 'settings.update', 'activity-logs.view',
        'website.view', 'website.update', 'website.publish',
    ];

    public static function seed(): void
    {
        $existing = Permission::where('guard_name', 'web')->pluck('name')->all();
        $missing = array_diff(self::NAMES, $existing);
        if ($missing) {
            $now = now();
            Permission::insertOrIgnore(array_map(fn ($name) => [
                'name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now,
            ], array_values($missing)));
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }
}
