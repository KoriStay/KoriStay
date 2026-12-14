<?php

namespace Database\Factories;

use App\Models\Property;
use App\Models\PropertyMember;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PropertyMember> */
class PropertyMemberFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => app(TenantContext::class)->id() ?? Tenant::factory(),
            'tenant_member_id' => fn (array $attributes) => TenantMember::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'property_id' => fn (array $attributes) => Property::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
        ];
    }
}
