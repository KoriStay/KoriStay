<?php

namespace App\Actions\Admin;

use App\Http\Resources\AdminTenantResource;
use Lorisleiva\Actions\Concerns\AsAction;

class ShowTenant
{
    use AsAction;

    public function asController(string $tenant): AdminTenantResource
    {
        return new AdminTenantResource(TenantAdministration::query()->where('ulid', $tenant)->firstOrFail());
    }
}
