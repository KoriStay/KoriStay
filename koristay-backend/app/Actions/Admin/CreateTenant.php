<?php

namespace App\Actions\Admin;

use App\Actions\Tenancy\SeedDefaultRoles;
use App\Http\Resources\AdminTenantResource;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class CreateTenant
{
    use AsAction;

    public function rules(): array
    {
        return [...TenantProfile::rules(), 'owner_email' => ['required', 'string', 'email', 'max:255']];
    }

    public function handle(User $admin, array $profile, string $email): Tenant
    {
        return DB::transaction(function () use ($admin, $profile, $email) {
            try {
                $tenant = Tenant::create($profile);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['slug' => ['This workspace slug is already in use.']]);
            }
            TenantAdministration::record($tenant, $admin, 'tenant.created');
            SeedDefaultRoles::run($tenant);
            ManageOwnerInvitation::issue($tenant, $admin, $email);

            return $tenant;
        });
    }

    public function asController(ActionRequest $request): JsonResponse
    {
        $profile = $request->validated();
        $email = $profile['owner_email'];
        unset($profile['owner_email']);
        $tenant = $this->handle($request->user(), $profile, $email);

        return AdminTenantResource::fromTenant($tenant)->response()->setStatusCode(201);
    }
}
