<?php

namespace App\Actions\Admin;

use App\Enums\InvitationType;
use App\Enums\TenantStatus;
use App\Http\Resources\AdminTenantResource;
use App\Models\Tenant;
use App\Models\TenantInvitation;
use App\Models\User;
use App\Notifications\OwnerInvitation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

class ManageOwnerInvitation
{
    use AsAction;

    // The caller holds a tenant row lock, or just inserted the workspace in this transaction.
    public static function issue(Tenant $tenant, User $admin, string $email): void
    {
        $token = Str::random(64);
        $invite = TenantInvitation::forceCreate([
            'tenant_id' => $tenant->id,
            'invited_by' => $admin->id,
            'email' => $email,
            'type' => InvitationType::Owner,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addHours(72),
        ]);
        TenantAdministration::record($tenant, $admin, 'owner.invited', ['invitation' => $invite->ulid]);
        Notification::route('mail', $invite->email)->notify(new OwnerInvitation($tenant->name, $token));
    }

    public function asController(Request $request, string $tenant, ?string $invitation = null): AdminTenantResource
    {
        $updated = TenantAdministration::locked($tenant, function (Tenant $workspace) use ($request, $invitation) {
            abort_unless($workspace->status === TenantStatus::PendingActivation && ! $workspace->memberships()->where('is_owner', true)->exists(), 409, 'Owner onboarding is closed.');
            $open = $workspace->invitations()->where('type', InvitationType::Owner)
                ->whereNull('accepted_at')->whereNull('revoked_at')->lockForUpdate()->first();
            if ($invitation === null) {
                abort_if($open, 409, 'Resend or revoke the current invitation first.');
                $data = $request->validate(['owner_email' => ['required', 'string', 'email', 'max:255']]);
                self::issue($workspace, $request->user(), $data['owner_email']);

                return;
            }

            abort_unless($open && $open->ulid === $invitation, 404);
            $open->forceFill(['revoked_at' => now()])->save();
            TenantAdministration::record($workspace, $request->user(), 'owner.invitation_revoked', ['invitation' => $open->ulid]);
            if ($request->isMethod('post')) {
                self::issue($workspace, $request->user(), $open->email);
            }
        });

        return AdminTenantResource::fromTenant($updated);
    }
}
