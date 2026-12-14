<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Role> */
class RoleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => app(TenantContext::class)->id() ?? Tenant::factory(),
            'name' => fake()->unique()->words(3, true),
            'guard_name' => 'web',
        ];
    }
}
