<?php

namespace App\Support;

use App\Enums\PropertyAccess;
use App\Enums\TenantMemberStatus;
use App\Enums\UserStatus;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Who gets an email about something in a property. */
final class StaffRecipients
{
    /**
     * The owner, and active staff who work in the property and hold one of the permissions.
     *
     * @param  list<string>  $permissions
     * @return Collection<int, User>
     */
    public static function with(Tenant $tenant, ?int $propertyId, array $permissions): Collection
    {
        // Permissions come through roles only, see User::hasPermissionTo().
        $holders = DB::table('model_has_roles as held')
            ->join('role_has_permissions as granted', 'granted.role_id', '=', 'held.role_id')
            ->join('permissions', 'permissions.id', '=', 'granted.permission_id')
            ->where('held.tenant_id', $tenant->id)->where('held.model_type', (new User)->getMorphClass())
            ->whereIn('permissions.name', $permissions)->select('held.model_id');

        return User::query()->where('status', UserStatus::Active)->whereNotNull('email_verified_at')
            ->whereHas('memberships', fn (Builder $members) => $members->withoutGlobalScope(TenantScope::class)
                ->where('tenant_id', $tenant->id)->where('status', TenantMemberStatus::Active)
                ->where(fn (Builder $member) => $member->where('is_owner', true)->orWhere(fn (Builder $staff) => $staff
                    ->whereIn('user_id', $holders)
                    ->where(fn (Builder $place) => $place->where('property_access', PropertyAccess::All)
                        ->orWhereHas('propertyMembers', fn (Builder $assigned) => $assigned->withoutGlobalScope(TenantScope::class)->where('property_id', $propertyId))))))
            ->get();
    }
}
