<?php

namespace App\Actions\Auth;

use App\Enums\UserStatus;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class ResetUserPassword
{
    use AsAction;

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'token' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:12', 'max:72', 'confirmed'],
        ];
    }

    public function asController(ActionRequest $request): JsonResponse
    {
        $credentials = $request->validated();
        $credentials['email'] = strtolower(trim($credentials['email']));
        $credentials['status'] = UserStatus::Active->value;

        $result = DB::transaction(function () use ($credentials) {
            // Serialize concurrent attempts before the broker verifies and consumes the token.
            DB::table('password_reset_tokens')->where('email', $credentials['email'])->lockForUpdate()->first();

            return Password::reset($credentials, function (User $user, string $password) {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                $user->tokens()->delete();
                ActivityLog::forceCreate(['event' => 'auth.password_reset', 'user_id' => $user->id]);
                event(new PasswordReset($user));
            });
        });
        if ($result !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['token' => ['The reset code is invalid or expired.']]);
        }

        return response()->json(['message' => 'Password reset. Please sign in again.']);
    }
}
