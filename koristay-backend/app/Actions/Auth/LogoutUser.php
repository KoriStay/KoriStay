<?php

namespace App\Actions\Auth;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Lorisleiva\Actions\Concerns\AsAction;

class LogoutUser
{
    use AsAction;

    public function handle(User $user): void
    {
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            DB::transaction(function () use ($token, $user) {
                $token->delete();
                ActivityLog::forceCreate(['event' => 'auth.logout', 'user_id' => $user->id]);
            });
        }
    }

    public function asController(Request $request): JsonResponse
    {
        $this->handle($request->user());

        return response()->json([
            'message' => 'Logged out successfully.',
        ]);
    }
}
