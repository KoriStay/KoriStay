<?php

namespace Database\Factories;

use App\Models\ActivityLog;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ActivityLog> */
class ActivityLogFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => app(TenantContext::class)->id() ?? Tenant::factory(),
            'event' => 'admin.tenant_accessed',
            'user_id' => User::factory(),
        ];
    }
}
