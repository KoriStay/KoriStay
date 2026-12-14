<?php

namespace Database\Seeders;

use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoTenantSeeder extends Seeder
{
    public function run(): void
    {
        // Villa 1: Canggu
        $canggu = Tenant::firstOrCreate(
            ['slug' => 'kori-canggu'],
            [
                'name' => 'Villa Kori Canggu',
                'theme_config' => ['primary_color' => '#1E3A2F', 'template' => 'tropical-minimal'],
            ]
        );

        $ownerCanggu = User::where('email', 'owner@koricanggu.test')->first() ?? User::forceCreate([
            'email' => 'owner@koricanggu.test',
            'name' => 'Made Canggu',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
        ]);
        $this->seedMembership($canggu, $ownerCanggu);

        Unit::withoutGlobalScopes()->firstOrCreate(
            ['tenant_id' => $canggu->id, 'slug' => 'ocean-pool-villa'],
            [
                'name' => 'Ocean Pool Villa',
                'description' => '2-bedroom private pool villa 5 minutes from Batu Bolong.',
                'base_price' => 2500000,
                'max_guests' => 4,
                'amenities' => ['private_pool', 'wifi', 'kitchen', 'ac'],
                'is_published' => true,
            ]
        );

        // Villa 2: Ubud
        $ubud = Tenant::firstOrCreate(
            ['slug' => 'ubud-jungle'],
            [
                'name' => 'Ubud Jungle Retreat',
                'theme_config' => ['primary_color' => '#3B2F2F', 'template' => 'wooden-sanctuary'],
            ]
        );

        $ownerUbud = User::where('email', 'owner@ubudjungle.test')->first() ?? User::forceCreate([
            'email' => 'owner@ubudjungle.test',
            'name' => 'Wayan Ubud',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
        ]);
        $this->seedMembership($ubud, $ownerUbud);

        Unit::withoutGlobalScopes()->firstOrCreate(
            ['tenant_id' => $ubud->id, 'slug' => 'valley-bamboo-suite'],
            [
                'name' => 'Valley Bamboo Suite',
                'description' => 'Eco-luxury bamboo suite overlooking Ayung river valley.',
                'base_price' => 1800000,
                'max_guests' => 2,
                'amenities' => ['valley_view', 'breakfast', 'wifi', 'bathtub'],
                'is_published' => true,
            ]
        );
    }

    private function seedMembership(Tenant $tenant, User $owner): void
    {
        app(RoleAndPermissionSeeder::class)->seedTenantRoles($tenant);
        $members = TenantMember::withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenant->id);
        if ($members->exists()) {
            return;
        }
        TenantMember::forceCreate([
            'tenant_id' => $tenant->id,
            'user_id' => $owner->id,
            'is_owner' => true,
            'property_access' => 'all',
        ]);
        $tenant->forceFill(['status' => 'active'])->save();
    }
}
