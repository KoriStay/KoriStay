<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantInvitation;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TenantInvitation> */
class TenantInvitationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => app(TenantContext::class)->id() ?? Tenant::factory(),
            'email' => fake()->safeEmail(),
            'type' => 'owner',
            'invited_by' => User::factory(),
            'token_hash' => hash('sha256', random_bytes(32)),
            'expires_at' => now()->addHours(72),
        ];
    }

    public function staff(): static
    {
        return $this->state([
            'type' => 'staff',
            'role_id' => fn (array $attributes) => Role::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
        ]);
    }
}
