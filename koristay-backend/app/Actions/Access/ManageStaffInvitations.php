<?php

namespace App\Actions\Access;

use App\Enums\InvitationType;
use App\Enums\TenantMemberStatus;
use App\Http\Resources\StaffInvitationResource;
use App\Models\TenantInvitation;
use App\Models\TenantMember;
use App\Notifications\StaffInvitation;
use App\Support\PlanUsage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

class ManageStaffInvitations
{
    use AsAction;

    public function asController(Request $request, ?string $invitation = null): StaffInvitationResource|AnonymousResourceCollection|Response
    {
        $open = TenantInvitation::where('type', InvitationType::Staff)->whereNull('accepted_at')->whereNull('revoked_at');
        if ($request->isMethod('get')) {
            if ($term = WorkspaceAccess::search($request)) {
                $open->whereLike('email', $term);
            }

            return StaffInvitationResource::collection($open->with('role')->orderByDesc('id')
                ->paginate(WorkspaceAccess::pageSize($request))->withQueryString());
        }
        WorkspaceAccess::only($request, $invitation ? [] : ['email', 'role_id']);

        return WorkspaceAccess::change($request, 'staff.invite', function (WorkspaceAccess $access) use ($open, $invitation, $request) {
            if ($invitation) {
                $previous = $open->where('ulid', $invitation)->with('role.permissions')->lockForUpdate()->firstOrFail();
                abort_unless($access->full() || $previous->invited_by === $access->actor->id, 403);
                $previous->forceFill(['revoked_at' => now()])->save();
                $access->record('staff.invitation_revoked', $previous);
                if ($request->isMethod('delete')) {
                    return response()->noContent();
                }
                $role = $previous->role;
                $access->checkRoles([$role]);
                $email = $previous->email;
            } else {
                $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255'], 'role_id' => ['required', 'ulid']]);
                $email = strtolower(trim($data['email']));
                $role = $access->roles([$data['role_id']])->sole();
                abort_if($open->where('email', $email)->exists(), 409, 'Resend or revoke the existing invitation.');
            }
            abort_if(TenantMember::whereHas('user', fn ($q) => $q->where('email', $email))
                ->where(fn ($q) => $q->where('status', TenantMemberStatus::Active)->orWhere('is_owner', true))->exists(),
                409, 'This account is already a member.');
            PlanUsage::ensureRoom($access->tenant, 'staff');

            $token = Str::random(64);
            $invite = TenantInvitation::forceCreate([
                'type' => InvitationType::Staff, 'email' => $email, 'role_id' => $role->id,
                'invited_by' => $access->actor->id, 'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addHours(72),
            ]);
            $access->record('staff.invited', $invite, ['role' => $role->ulid]);
            Notification::route('mail', $email)->notify(new StaffInvitation($access->tenant->name, $token));

            return new StaffInvitationResource($invite->setRelation('role', $role));
        });
    }
}
