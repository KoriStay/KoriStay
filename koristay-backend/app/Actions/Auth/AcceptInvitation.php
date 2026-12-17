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
use App\Support\PlanUsage;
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
            if (! $owner) {
                // The plan may have changed since the invitation, which already holds a place of its own.
                PlanUsage::ensureRoom($tenant, 'staff', held: 1);
            }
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
                $tenant->status = TenantStatus::Active;
                // The free trial starts once the owner can use it, not while the invitation waits.
                if ($tenant->is_trial && $tenant->plan_ends_on === null) {
                    $tenant->plan_ends_on = now($tenant->timezone)->addDays(Tenant::TRIAL_DAYS)->toDateString();
                }
                $tenant->save();
            } else {
                $user->assignRole($invite->role);
            }
            $invite->forceFill(['accepted_at' => now()])->save();
            ActivityLog::record($owner ? 'tenant.activated' : 'staff.joined', $user, $invite, $tenant->id,
                old: $owner ? ['status' => TenantStatus::PendingActivation->value] : [],
                new: $owner ? array_filter(['status' => TenantStatus::Active->value, 'plan_ends_on' => $tenant->plan_ends_on?->toDateString()]) : ['property_access' => 'selected', 'role_ids' => [$invite->role->ulid], 'property_ids' => []]);

            return ['id' => $tenant->ulid, 'slug' => $tenant->slug, 'name' => $tenant->name, 'is_owner' => $owner];
        });

        return response()->json(['data' => $workspace]);
    }
}
