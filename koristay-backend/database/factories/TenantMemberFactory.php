<?php

namespace Database\Factories;

use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TenantMember> */
class TenantMemberFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => app(TenantContext::class)->id() ?? Tenant::factory(),
            'user_id' => User::factory(),
            'status' => 'active',
            'property_access' => 'selected',
            'is_owner' => false,
            'joined_at' => now(),
        ];
    }

    public function owner(): static
    {
        return $this->state(['is_owner' => true, 'property_access' => 'all']);
    }
}
