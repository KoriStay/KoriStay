<?php

namespace App\Actions\Auth;

use App\Enums\InvitationType;
use App\Enums\TenantMemberStatus;
use App\Enums\TenantStatus;
use App\Enums\UserStatus;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\TenantInvitation;
use App\Support\TenantContext;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

class UseInvitation
{
    use AsAction;

    public function handle(string $token, string $email, Closure $operation): mixed
    {
        $hash = hash('sha256', $token);
        // A global account has no active tenant here. Only the matching secret can select the workspace.
        $id = TenantInvitation::withoutGlobalScope(TenantScope::class)->where('token_hash', $hash)->value('tenant_id');
        if (! $id) {
            $this->reject();
        }

        return DB::transaction(function () use ($hash, $id, $email, $operation) {
            $tenant = Tenant::lockForUpdate()->find($id);
            if (! $tenant) {
                $this->reject();
            }
            $context = app(TenantContext::class);
            $previous = $context->get();
            $context->setTenant($tenant);
            try {
                $invitation = $tenant->invitations()->where('token_hash', $hash)
                    ->where('email', $email)->whereNull('accepted_at')->whereNull('revoked_at')
                    ->where('expires_at', '>', now())->lockForUpdate()->first();

                if (! $invitation || ! $this->canGrant($tenant, $invitation)) {
                    $this->reject();
                }

                return $operation($invitation, $tenant);
            } finally {
                $context->setTenant($previous);
            }
        });
    }

    private function canGrant(Tenant $tenant, TenantInvitation $invitation): bool
    {
        $sender = $invitation->inviter()->lockForUpdate()->first();
        if (! $sender || $sender->status !== UserStatus::Active || ! $sender->hasVerifiedEmail()) {
            return false;
        }
        if ($invitation->type === InvitationType::Owner) {
            return $sender->is_super_admin && $tenant->status === TenantStatus::PendingActivation
                && ! $invitation->role_id && ! $tenant->memberships()->where('is_owner', true)->exists();
        }

        $role = $invitation->role()->where('guard_name', 'web')->lockForUpdate()->first();
        if ($tenant->status !== TenantStatus::Active || ! $role) {
            return false;
        }
        $invitation->setRelation('role', $role);
        if ($sender->is_super_admin) {
            return true;
        }
        $membership = $sender->memberships()->where('status', TenantMemberStatus::Active)->lockForUpdate()->first();
        if (! $membership) {
            return false;
        }
        if ($membership->is_owner) {
            return true;
        }

        $permissions = $sender->getPermissionsViaRoles();

        return $permissions->contains('name', 'staff.invite') && $role->permissions()->whereNotIn('permissions.id', $permissions->pluck('id'))->doesntExist();
    }

    private function reject(): never
    {
        throw ValidationException::withMessages(['token' => ['This invitation is not available.']]);
    }
}
