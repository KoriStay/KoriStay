<?php

namespace App\Actions\Auth;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsAction;

class GetCurrentUser
{
    use AsAction;

    public function handle(User $user): array
    {
        return [
            'user' => [
                'id' => $user->ulid,
                'name' => $user->name,
                'email' => $user->email,
                'email_verified' => $user->hasVerifiedEmail(),
                'is_super_admin' => $user->is_super_admin,
            ],
            'workspaces' => $user->workspaces()
                ->orderBy('tenants.id')
                ->get(['tenants.id', 'tenants.ulid', 'tenants.slug', 'tenants.name'])
                ->map(fn (Tenant $workspace) => [
                    'id' => $workspace->ulid,
                    'slug' => $workspace->slug,
                    'name' => $workspace->name,
                    'is_owner' => (bool) $workspace->pivot->is_owner,
                ]),
        ];
    }

    public function asController(Request $request): JsonResponse
    {
        return response()->json($this->handle($request->user()));
    }
}
