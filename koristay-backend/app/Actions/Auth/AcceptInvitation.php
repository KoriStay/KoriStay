<?php

namespace App\Actions\Auth;

use App\Enums\InvitationType;
use App\Enums\TenantMemberStatus;
use App\Enums\TenantStatus;
use App\Enums\UserStatus;
use App\Models\ActivityLog;
use App\Models\Tenant;
use App\Models\TenantInvitation;
use App\Models\TenantMember;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class AcceptInvitation
{
    use AsAction;

    public function rules(): array
    {
        return ['token' => ['required', 'string', 'max:255']];
    }

    public function asController(ActionRequest $request): JsonResponse
    {
        $account = $request->user();
        abort_unless($account->hasVerifiedEmail(), 403);
        $workspace = UseInvitation::run($request->validated()['token'], $account->email, function (TenantInvitation $invite, Tenant $tenant) use ($account) {
            $user = User::where('status', UserStatus::Active)->where('email', $invite->email)->whereNotNull('email_verified_at')->lockForUpdate()->find($account->id);
            abort_unless($user, 403);
            $member = $user->memberships()->lockForUpdate()->first();
            if ($member && ($member->status === TenantMemberStatus::Active || $member->is_owner)) {
                throw ValidationException::withMessages(['token' => ['This workspace membership is already active.']]);
            }

            $owner = $invite->type === InvitationType::Owner;
            $member?->propertyMembers()->delete();
            $user->roles()->detach();
            $user->permissions()->detach();
            $member ??= new TenantMember;
            $member->forceFill([
                'user_id' => $user->id,
                'is_owner' => $owner,
                'status' => TenantMemberStatus::Active,
                'property_access' => $owner ? 'all' : 'selected',
                'joined_at' => now(),
            ])->save();

            if ($owner) {
                $tenant->forceFill(['status' => TenantStatus::Active])->save();
            } else {
                $user->assignRole($invite->role);
            }
            $invite->forceFill(['accepted_at' => now()])->save();
            ActivityLog::record($owner ? 'tenant.activated' : 'staff.joined', $user, $invite, $tenant->id,
                old: $owner ? ['status' => TenantStatus::PendingActivation->value] : [],
                new: $owner ? ['status' => TenantStatus::Active->value] : ['property_access' => 'selected', 'role_ids' => [$invite->role->ulid], 'property_ids' => []]);

            return ['id' => $tenant->ulid, 'slug' => $tenant->slug, 'name' => $tenant->name, 'is_owner' => $owner];
        });

        return response()->json(['data' => $workspace]);
    }
}
