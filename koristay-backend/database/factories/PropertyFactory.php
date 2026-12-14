<?php

namespace Database\Factories;

use App\Models\Property;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Property> */
class PropertyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => app(TenantContext::class)->id() ?? Tenant::factory(),
            'code' => fake()->unique()->bothify('???-####'),
            'name' => fake()->company(),
            'slug' => fake()->unique()->slug(),
            'type' => 'villa',
            'status' => 'draft',
        ];
    }
}
