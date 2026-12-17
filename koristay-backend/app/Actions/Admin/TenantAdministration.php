<?php

namespace App\Actions\Admin;

use App\Enums\InvitationType;
use App\Models\ActivityLog;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\User;
use App\Support\PlanUsage;
use App\Support\TenantContext;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class TenantAdministration
{
    // The platform has no selected workspace. Load only ownership data, pending invitations and how full the plan is.
    public static function query(): Builder
    {
        return Tenant::query()->withCount(PlanUsage::counts())->with([
            'memberships' => fn ($query) => $query->withoutGlobalScope(TenantScope::class)->where('is_owner', true)
                ->select(['id', 'tenant_id', 'user_id'])->with('user:id,ulid,name,email'),
            'invitations' => fn ($query) => $query->withoutGlobalScope(TenantScope::class)->where('type', InvitationType::Owner)
                ->whereNull('accepted_at')->whereNull('revoked_at')->select(['id', 'tenant_id', 'ulid', 'email', 'expires_at']),
        ]);
    }

    public static function locked(string $ulid, Closure $operation, bool $archived = false): Tenant
    {
        return DB::transaction(function () use ($ulid, $operation, $archived) {
            $query = $archived ? Tenant::onlyTrashed() : Tenant::query();
            $tenant = $query->where('ulid', $ulid)->lockForUpdate()->firstOrFail();
            $context = app(TenantContext::class);
            $previous = $context->get();
            $context->setTenant($tenant);
            try {
                $operation($tenant);

                return $tenant;
            } finally {
                $context->setTenant($previous);
            }
        });
    }

    public static function record(Tenant $tenant, User $actor, string $event, array $metadata = []): void
    {
        [$old, $new] = match ($event) {
            'tenant.created' => [[], $tenant->getAttributes()],
            'tenant.updated', 'tenant.reactivated', 'tenant.suspended' => [$tenant->getPrevious(), $tenant->getChanges()],
            'tenant.archived' => [['archived' => false], ['archived' => true]],
            'tenant.restored' => [['archived' => true], ['archived' => false]],
            'tenant.ownership_transferred' => [['owner_id' => $metadata['previous_owner']], ['owner_id' => $metadata['new_owner']]],
            default => [[], []],
        };
        ActivityLog::record($event, $actor, $tenant, $tenant->id, old: $old, new: $new, metadata: $metadata);
    }
}
