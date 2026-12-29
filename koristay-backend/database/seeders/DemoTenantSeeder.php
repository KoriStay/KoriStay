<?php

namespace Database\Seeders;

use App\Enums\TenantPlan;
use App\Models\Role;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\Unit;
use App\Models\User;
use App\Support\AmenityCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoTenantSeeder extends Seeder
{
    public function run(): void
    {
        // Demo accounts share a known password, so they never reach a server.
        if (! app()->environment('local', 'testing')) {
            return;
        }

        if (! User::where('email', 'admin@koristay.test')->exists()) {
            User::forceCreate([
                'email' => 'admin@koristay.test',
                'name' => 'Admin KoriStay',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
                'is_super_admin' => true,
            ]);
        }

        // Villa 1: Canggu
        $canggu = Tenant::where('slug', 'kori-canggu')->first() ?? Tenant::forceCreate([
            'slug' => 'kori-canggu',
            'subdomain' => 'koricanggu',
            'name' => 'Villa Kori Canggu',
            'theme_config' => ['primary_color' => '#1E3A2F', 'template' => 'tropical-minimal'],
        ]);

        $ownerCanggu = User::where('email', 'owner@koricanggu.test')->first() ?? User::forceCreate([
            'email' => 'owner@koricanggu.test',
            'name' => 'Made Canggu',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
        ]);
        $this->seedMembership($canggu, $ownerCanggu, TenantPlan::Professional);
        $this->seedStaff($canggu, 'staf@koricanggu.test', 'Putu Canggu');

        $this->seedUnit($canggu, 'ocean-pool-villa', ['private_pool', 'wifi', 'kitchen', 'ac'], [
            'name' => 'Ocean Pool Villa',
            'description' => '2-bedroom private pool villa 5 minutes from Batu Bolong.',
            'base_price' => 2500000,
            'max_guests' => 4,
            'is_published' => true,
        ]);

        // Villa 2: Ubud
        $ubud = Tenant::where('slug', 'ubud-jungle')->first() ?? Tenant::forceCreate([
            'slug' => 'ubud-jungle',
            'subdomain' => 'ubudjungle',
            'name' => 'Ubud Jungle Retreat',
            'theme_config' => ['primary_color' => '#3B2F2F', 'template' => 'wooden-sanctuary'],
        ]);

        $ownerUbud = User::where('email', 'owner@ubudjungle.test')->first() ?? User::forceCreate([
            'email' => 'owner@ubudjungle.test',
            'name' => 'Wayan Ubud',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
        ]);
        $this->seedMembership($ubud, $ownerUbud, TenantPlan::Starter);

        $this->seedUnit($ubud, 'valley-bamboo-suite', ['valley_view', 'breakfast', 'wifi', 'bathtub'], [
            'name' => 'Valley Bamboo Suite',
            'description' => 'Eco-luxury bamboo suite overlooking Ayung river valley.',
            'base_price' => 1800000,
            'max_guests' => 2,
            'is_published' => true,
        ]);
    }

    /**
     * @param  list<string>  $amenities
     * @param  array<string, mixed>  $profile
     */
    private function seedUnit(Tenant $tenant, string $slug, array $amenities, array $profile): void
    {
        $unit = Unit::withoutGlobalScopes()->firstOrCreate(['tenant_id' => $tenant->id, 'slug' => $slug], $profile);
        if ($unit->wasRecentlyCreated) {
            $unit->amenityList()->sync(array_fill_keys(AmenityCatalog::fromNames($tenant->id, $amenities), ['tenant_id' => $tenant->id]));
        }
    }

    /**
     * A front desk account that sees every property, so the demo units without a property stay visible to it.
     */
    private function seedStaff(Tenant $tenant, string $email, string $name): void
    {
        $staff = User::where('email', $email)->first() ?? User::forceCreate([
            'email' => $email,
            'name' => $name,
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
        ]);
        if (TenantMember::withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenant->id)->where('user_id', $staff->id)->exists()) {
            return;
        }
        TenantMember::forceCreate([
            'tenant_id' => $tenant->id,
            'user_id' => $staff->id,
            'property_access' => 'all',
        ]);

        // Role assignments are stored per workspace, which Spatie reads from the current team.
        $previous = getPermissionsTeamId();
        setPermissionsTeamId($tenant->id);
        $staff->assignRole(Role::withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenant->id)->where('name', 'front_desk')->firstOrFail());
        setPermissionsTeamId($previous);
    }

    private function seedMembership(Tenant $tenant, User $owner, TenantPlan $plan): void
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
        // Not a trial, so the demo villas keep working in a database that is older than a month.
        $tenant->forceFill(['status' => 'active', 'plan' => $plan, 'is_trial' => false])->save();
    }
}
