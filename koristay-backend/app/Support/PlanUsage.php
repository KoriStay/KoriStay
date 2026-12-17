<?php

namespace App\Support;

use App\Enums\InvitationType;
use App\Enums\TenantMemberStatus;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * How much of its plan a workspace uses. A limit only stops additions, so moving to a smaller plan never removes
 * or hides what is already there.
 */
final class PlanUsage
{
    /**
     * Counts for Tenant::withCount() and loadCount(). The platform lists workspaces without selecting one, and the
     * relation already keeps each count inside its own workspace.
     *
     * @return array<string, Closure>
     */
    public static function counts(): array
    {
        return [
            'properties' => fn (Builder $query) => $query->withoutGlobalScope(TenantScope::class),
            'units' => fn (Builder $query) => $query->withoutGlobalScope(TenantScope::class),
            'memberships as staff_count' => fn (Builder $query) => $query->withoutGlobalScope(TenantScope::class)
                ->where('is_owner', false)->where('status', TenantMemberStatus::Active),
            // An open invitation holds its place, or a workspace could invite more people than its plan has room for.
            'invitations as invited_count' => fn (Builder $query) => $query->withoutGlobalScope(TenantScope::class)
                ->where('type', InvitationType::Staff)->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now()),
        ];
    }

    /**
     * @param  Tenant  $tenant  loaded with counts()
     * @return array{properties: int, units: int, staff: int}
     */
    public static function of(Tenant $tenant): array
    {
        return [
            'properties' => $tenant->properties_count,
            'units' => $tenant->units_count,
            'staff' => $tenant->staff_count + $tenant->invited_count,
        ];
    }

    /**
     * Call this with the tenant row locked, so two requests cannot both take the last place.
     *
     * @param  'properties'|'units'|'staff'  $resource
     * @param  int  $held  places already counted for whoever is being added
     */
    public static function ensureRoom(Tenant $tenant, string $resource, int $held = 0): void
    {
        abort_if($tenant->planEnded(), 402, 'The plan of this workspace has ended.');

        $limit = $tenant->plan->limits()[$resource];
        if ($limit === null) {
            return;
        }
        $used = self::of($tenant->loadCount(self::counts()))[$resource] - $held;
        abort_if($used >= $limit, 402, "The {$tenant->plan->value} plan has no room for more {$resource}.");
    }

    /**
     * @param  array<string, ?int>  $usage
     * @return array{name: string, is_trial: bool, ends_on: ?string, ended: bool, limits: array<string, ?int>, usage: array<string, ?int>}
     */
    public static function describe(Tenant $tenant, array $usage): array
    {
        return [
            'name' => $tenant->plan->value,
            'is_trial' => $tenant->is_trial,
            'ends_on' => $tenant->plan_ends_on?->toDateString(),
            'ended' => $tenant->planEnded(),
            'limits' => $tenant->plan->limits(),
            'usage' => $usage,
        ];
    }
}
