<?php

namespace App\Actions\Auth;

use App\Enums\UserStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Password;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class ForgotPassword
{
    use AsAction;

    public function rules(): array
    {
        return ['email' => ['required', 'string', 'email', 'max:255']];
    }

    public function asController(ActionRequest $request): JsonResponse
    {
        Password::sendResetLink([
            'email' => strtolower(trim($request->validated('email'))),
            'status' => UserStatus::Active->value,
        ]);

        return response()->json(['message' => 'If the account is eligible, a reset code will be emailed.'], 202);
    }
}
