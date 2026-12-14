<?php

namespace App\Actions\Auth;

use App\Enums\UserStatus;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

class VerifyUserEmail
{
    use AsAction;

    public function asController(string $ulid, string $hash): JsonResponse
    {
        DB::transaction(function () use ($ulid, $hash) {
            $user = User::where('ulid', $ulid)->where('status', UserStatus::Active)->lockForUpdate()->firstOrFail();
            abort_unless(hash_equals(sha1($user->getEmailForVerification()), $hash), 403);
            if (! $user->hasVerifiedEmail()) {
                $user->markEmailAsVerified();
                ActivityLog::forceCreate(['event' => 'auth.email_verified', 'user_id' => $user->id]);
                event(new Verified($user));
            }
        });

        return response()->json(['message' => 'Email verified.']);
    }
}
