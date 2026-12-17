<?php

namespace App\Actions\Auth;

use App\Enums\PropertyAccess;
use App\Models\Property;
use App\Support\PlanUsage;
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

        $propertyIds = $access === PropertyAccess::All ? null : Property::query()
            ->whereIn('id', $member->propertyMembers()->select('property_id'))
            ->orderBy('id')
            ->pluck('ulid');

        // Totals cover every property, so staff only get the ones they could count in their own lists.
        $usage = [];
        foreach (PlanUsage::of($tenant->loadCount(PlanUsage::counts())) as $resource => $used) {
            $visible = $permissions->contains($resource.'.view') && ($resource === 'staff' || $access === PropertyAccess::All);
            $usage[$resource] = $visible ? $used : null;
        }

        return response()->json(['data' => [
            'id' => $tenant->ulid,
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'timezone' => $tenant->timezone,
            'currency_code' => $tenant->currency_code,
            'locale' => $tenant->locale,
            'is_super_admin' => $user->is_super_admin,
            'is_owner' => $member?->is_owner ?? false,
            'roles' => $full ? [] : $user->getRoleNames()->sort()->values(),
            'permissions' => $permissions->unique()->sort()->values(),
            'property_access' => $access->value,
            'property_ids' => $propertyIds,
            'plan' => PlanUsage::describe($tenant, $usage),
        ]]);
    }
}
