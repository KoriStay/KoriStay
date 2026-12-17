<?php

namespace App\Actions\Auth;

use App\Enums\UserStatus;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class LoginUser
{
    use AsAction;

    public const SESSION_HOURS = 8;

    public const REMEMBERED_DAYS = 30;

    public function handle(string $email, string $password, ?string $deviceName = null, bool $remember = false): JsonResponse
    {
        $user = (new Timebox)->call(function (Timebox $timer) use ($email, $password) {
            $user = User::where('email', strtolower(trim($email)))->first();
            if (! $user || $user->status !== UserStatus::Active || ! Hash::check($password, $user->password)) {
                $this->reject();
            }
            $timer->returnEarly();

            return $user;
        }, 200000);

        // A platform administrator reaches every workspace, so that account always signs in again after a working day.
        $expiresAt = $remember && ! $user->is_super_admin ? now()->addDays(self::REMEMBERED_DAYS) : now()->addHours(self::SESSION_HOURS);

        $token = DB::transaction(function () use ($user, $deviceName, $expiresAt) {
            // A concurrent password reset must invalidate the credentials just checked.
            $current = User::lockForUpdate()->find($user->id);
            if (! $current || $current->status !== UserStatus::Active || ! hash_equals($user->password, $current->password)) {
                $this->reject();
            }
            $user->forceFill(['last_login_at' => now()])->save();
            ActivityLog::forceCreate(['event' => 'auth.login', 'user_id' => $user->id]);

            return $user->createToken($deviceName ?? 'api', expiresAt: $expiresAt)->plainTextToken;
        });

        return response()->json(['token' => $token, 'expires_at' => $expiresAt, ...GetCurrentUser::run($user)]);
    }

    private function reject(): never
    {
        throw ValidationException::withMessages(['email' => ['The provided credentials are incorrect.']]);
    }

    /**
     * Get the validation rules for the action.
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8'],
            'device_name' => ['nullable', 'string', 'max:100'],
            'remember' => ['sometimes', 'boolean'],
        ];
    }

    public function asController(ActionRequest $request): JsonResponse
    {
        $validated = $request->validated();

        return $this->handle(
            email: $validated['email'],
            password: $validated['password'],
            deviceName: $validated['device_name'] ?? null,
            remember: $request->boolean('remember'),
        );
    }
}
