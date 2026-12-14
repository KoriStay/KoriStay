<?php

namespace App\Actions\Auth;

use App\Models\ActivityLog;
use App\Models\TenantInvitation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class RegisterViaInvitation
{
    use AsAction;

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'string', 'max:255'],
            'token' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:12', 'max:72', 'confirmed'],
        ];
    }

    public function asController(ActionRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = UseInvitation::run($data['token'], strtolower(trim($data['email'])), function (TenantInvitation $invite) use ($data) {
            $user = User::firstOrCreate(['email' => $invite->email], ['name' => $data['name'], 'password' => $data['password']]);
            if (! $user->wasRecentlyCreated) {
                throw ValidationException::withMessages(['email' => ['Sign in to accept this invitation.']]);
            }
            ActivityLog::forceCreate(['user_id' => $user->id, 'event' => 'auth.registered']);

            return $user;
        });

        $user->sendEmailVerificationNotification();

        return response()->json(['message' => 'Verify your email and sign in to accept the invitation.'], 201);
    }
}
