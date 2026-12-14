<?php

namespace App\Actions\Auth;

use App\Enums\PropertyAccess;
use App\Models\Property;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsAction;
use Spatie\Permission\Models\Permission;

class GetCurrentWorkspace
{
    use AsAction;

    public function asController(Request $request, TenantContext $context): JsonResponse
    {
        $tenant = $context->get();
        $member = $request->attributes->get('membership');
        $user = $request->user();
        $full = $user->is_super_admin || $member?->is_owner;
        $access = $full ? PropertyAccess::All : $member->property_access;
        $permissions = $full
            ? Permission::where('guard_name', 'web')->pluck('name')
            : $user->getPermissionsViaRoles()->pluck('name');

        if ($access === PropertyAccess::Selected) {
            $permissions = $permissions->reject(fn (string $permission) => str_starts_with($permission, 'units.') || str_starts_with($permission, 'bookings.'));
        }

        $propertyIds = $access === PropertyAccess::All ? null : Property::query()
            ->whereIn('id', $member->propertyMembers()->select('property_id'))
            ->orderBy('id')
            ->pluck('ulid');

        return response()->json(['data' => [
            'id' => $tenant->ulid,
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'is_super_admin' => $user->is_super_admin,
            'is_owner' => $member?->is_owner ?? false,
            'roles' => $full ? [] : $user->getRoleNames()->sort()->values(),
            'permissions' => $permissions->unique()->sort()->values(),
            'property_access' => $access->value,
            'property_ids' => $propertyIds,
        ]]);
    }
}
