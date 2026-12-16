<?php

use App\Actions\Tenancy\SeedDefaultRoles;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['name' => 'Villa Pagi', 'slug' => 'villa-pagi', 'currency_code' => 'IDR', 'timezone' => 'Asia/Jakarta']);
    $this->other = Tenant::factory()->create(['name' => 'Villa Lain', 'slug' => 'villa-lain']);
    $this->owner = User::factory()->create();
    addWorkspaceMember($this->owner, $this->tenant, 'owner');
    $this->staff = User::factory()->create();
    $this->member = TenantMember::factory()->for($this->tenant)->for($this->staff)->create();
    SeedDefaultRoles::run($this->tenant);
    $this->withHeader('X-Tenant', 'villa-pagi');
    Sanctum::actingAs($this->owner);
    $this->path = '/api/erp/settings';
});

function grantSettingsRole(string $access, string ...$permissions): void
{
    $id = test()->postJson('/api/erp/roles', ['name' => 'Manajer', 'permissions' => $permissions])->assertCreated()->json('data.id');
    $staff = '/api/erp/staff/'.test()->member->ulid;
    test()->putJson($staff.'/roles', ['role_ids' => [$id]])->assertOk();
    test()->putJson($staff.'/properties', ['property_access' => $access] + ($access === 'all' ? [] : ['property_ids' => []]))->assertOk();
    Sanctum::actingAs(test()->staff);
}

it('lets the owner read and change the business profile', function () {
    $this->getJson($this->path)->assertOk()->assertExactJson(['data' => [
        'id' => $this->tenant->ulid, 'name' => 'Villa Pagi', 'slug' => 'villa-pagi', 'email' => null, 'phone' => null,
        'country_code' => null, 'currency_code' => 'IDR', 'timezone' => 'Asia/Jakarta', 'locale' => $this->tenant->fresh()->locale,
    ]]);

    $this->patchJson($this->path, ['name' => 'Villa Sore', 'email' => 'halo@villasore.test', 'phone' => '+62811000000'])
        ->assertOk()->assertJsonPath('data.name', 'Villa Sore')->assertJsonPath('data.email', 'halo@villasore.test')->assertJsonPath('data.phone', '+62811000000');
    $this->patchJson($this->path, ['email' => null])->assertOk()->assertJsonPath('data.email', null)->assertJsonPath('data.name', 'Villa Sore');

    $this->getJson('/api/erp/workspace')->assertJsonPath('data.name', 'Villa Sore');
    expect($this->other->fresh()->name)->toBe('Villa Lain');
});

it('keeps the fields managed by the platform out of reach', function (array $input) {
    $before = $this->tenant->fresh()->getAttributes();

    $this->patchJson($this->path, ['name' => 'Villa Sore'] + $input)->assertUnprocessable()->assertJsonValidationErrors(array_keys($input));

    expect($this->tenant->fresh()->getAttributes())->toBe($before);
})->with([
    'slug' => [['slug' => 'villa-baru']],
    'currency' => [['currency_code' => 'USD']],
    'time zone' => [['timezone' => 'Asia/Jayapura']],
    'status' => [['status' => 'suspended']],
    'custom domain' => [['custom_domain' => 'villa.example']],
]);

it('rejects an empty change and invalid values', function () {
    $this->patchJson($this->path, [])->assertUnprocessable();
    $this->patchJson($this->path, ['name' => '', 'email' => 'bukan-email', 'phone' => str_repeat('1', 31)])
        ->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'phone']);
    $this->patchJson($this->path, ['name' => 'Verifikasi di https://evil.example'])->assertUnprocessable()->assertJsonValidationErrors('name');
});

it('records which fields changed without the contact details', function () {
    $this->patchJson($this->path, ['name' => 'Villa Sore', 'email' => 'rahasia@villasore.test'])->assertOk();
    $this->patchJson($this->path, ['name' => 'Villa Sore'])->assertOk();

    $log = DB::table('activity_logs')->where('event', 'tenant.updated')->sole();
    expect($log->user_id)->toBe($this->owner->id)
        ->and($log->tenant_id)->toBe($this->tenant->id)
        ->and(json_decode($log->old_values, true))->toBe(['name' => 'Villa Pagi'])
        ->and(json_decode($log->new_values, true))->toBe(['name' => 'Villa Sore'])
        ->and(json_decode($log->metadata, true)['fields'])->toContain('name', 'email')
        ->and(json_encode($log))->not->toContain('rahasia@villasore.test');
});

it('follows the settings permissions of staff', function () {
    Sanctum::actingAs($this->staff);
    $this->getJson($this->path)->assertForbidden();
    $this->patchJson($this->path, ['name' => 'Villa Sore'])->assertForbidden();

    Sanctum::actingAs($this->owner);
    grantSettingsRole('all', 'settings.view');
    $this->getJson($this->path)->assertOk();
    $this->patchJson($this->path, ['name' => 'Villa Sore'])->assertForbidden();
});

it('allows staff to change the profile only with access to every property', function (string $access, int $status) {
    grantSettingsRole($access, 'settings.view', 'settings.update');

    $this->getJson($this->path)->assertOk();
    $this->patchJson($this->path, ['name' => 'Villa Sore'])->assertStatus($status);
})->with([['all', 200], ['selected', 403]]);

it('does not open another workspace', function () {
    $this->getJson($this->path, ['X-Tenant' => 'villa-lain'])->assertForbidden();
    $this->patchJson($this->path, ['name' => 'Diambil'], ['X-Tenant' => 'villa-lain'])->assertForbidden();
    expect($this->other->fresh()->name)->toBe('Villa Lain');
});
