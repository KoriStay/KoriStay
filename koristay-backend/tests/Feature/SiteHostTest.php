<?php

use App\Models\ActivityLog;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.sites_domain' => 'koristay.com']);
    $this->tenant = Tenant::factory()->create(['slug' => 'rumah-sawah']);
});

function resolveHost(?string $host): TestResponse
{
    return test()->getJson('/api/public/sites/resolve'.($host === null ? '' : '?host='.urlencode($host)));
}

it('gives each new workspace its slug without hyphens as subdomain, numbered when taken or reserved', function () {
    $archived = Tenant::factory()->create(['slug' => 'rumahsawah-lama', 'subdomain' => 'rumahsawah2']);
    $archived->delete();

    expect($this->tenant->subdomain)->toBe('rumahsawah')
        ->and(Tenant::factory()->create(['slug' => 'rumahsawah'])->subdomain)->toBe('rumahsawah3')
        ->and(Tenant::factory()->create(['slug' => 'www'])->subdomain)->toBe('www2')
        ->and(Tenant::factory()->create(['slug' => 'ab'])->subdomain)->toBe('ab2')
        ->and(Tenant::factory()->create(['slug' => str_repeat('a-', 40).'b'])->subdomain)->toBe(str_repeat('a', 40).'b');

    Sanctum::actingAs(User::factory()->create(['is_super_admin' => true]));
    $this->postJson('/api/admin/tenants', ['name' => 'Bali Luxury', 'slug' => 'bali-luxury', 'country_code' => 'ID', 'currency_code' => 'IDR', 'timezone' => 'Asia/Makassar', 'owner_email' => 'owner@example.com'])
        ->assertCreated()->assertJsonPath('data.subdomain', 'baliluxury');
});

it('tells the villa website which workspace a host belongs to', function (string $host) {
    resolveHost($host)->assertOk()->assertExactJson(['data' => ['tenant' => 'rumah-sawah', 'primary_host' => 'rumahsawah.koristay.com']]);
})->with(['rumahsawah.koristay.com', 'RumahSawah.KoriStay.com', 'rumahsawah.koristay.com:443', 'rumahsawah.koristay.com.']);

it('knows no host outside active workspace subdomains', function (string $host) {
    Tenant::factory()->create(['slug' => 'tutup', 'status' => 'suspended']);
    Tenant::factory()->create(['slug' => 'baru', 'status' => 'pending_activation']);
    $archived = Tenant::factory()->create(['slug' => 'arsip']);
    $archived->delete();

    resolveHost($host)->assertNotFound()->assertJsonPath('message', 'This site does not exist.');
})->with([
    'unknown subdomain' => 'villalain.koristay.com',
    'platform domain' => 'koristay.com',
    'reserved subdomain' => 'www.koristay.com',
    'nested subdomain' => 'www.rumahsawah.koristay.com',
    'other domain' => 'rumahsawah.koristay.com.evil.test',
    'domain that only ends alike' => 'rumahsawahkoristay.com',
    'slug instead of subdomain' => 'rumah-sawah.koristay.com',
    'suspended workspace' => 'tutup.koristay.com',
    'workspace waiting for its owner' => 'baru.koristay.com',
    'archived workspace' => 'arsip.koristay.com',
]);

it('needs a host to resolve and no longer takes a domain as X-Tenant', function () {
    resolveHost(null)->assertJsonValidationErrors(['host']);
    resolveHost(str_repeat('a', 256))->assertJsonValidationErrors(['host']);
    $this->getJson('/api/public/units', ['X-Tenant' => 'rumahsawah.koristay.com'])->assertForbidden();
});

it('lets only super admins change the subdomain, and logs it', function () {
    $admin = User::factory()->create(['is_super_admin' => true]);
    $other = Tenant::factory()->create(['slug' => 'villa-lain']);
    $path = "/api/admin/tenants/{$this->tenant->ulid}/website/subdomain";

    $owner = User::factory()->create();
    $this->seed(RoleAndPermissionSeeder::class);
    addWorkspaceMember($owner, $this->tenant, 'owner');
    Sanctum::actingAs($owner);
    $this->putJson($path, ['subdomain' => 'sawah'])->assertForbidden();
    $this->getJson('/api/erp/website', ['X-Tenant' => 'rumah-sawah'])->assertOk()->assertJsonPath('data.primary_host', 'rumahsawah.koristay.com');

    Sanctum::actingAs($admin);
    $this->putJson($path, ['subdomain' => 'Sawah'])->assertJsonValidationErrors(['subdomain' => 'Use 3 to 63 lowercase letters or digits.']);
    $this->putJson($path, ['subdomain' => 'ru-mah'])->assertJsonValidationErrors(['subdomain']);
    $this->putJson($path, ['subdomain' => 'ab'])->assertJsonValidationErrors(['subdomain']);
    $this->putJson($path, ['subdomain' => 'admin'])->assertJsonValidationErrors(['subdomain' => 'This subdomain is reserved.']);
    $this->putJson($path, ['subdomain' => 'villalain'])->assertJsonValidationErrors(['subdomain' => 'This subdomain is already in use.']);
    $this->putJson($path, ['subdomain' => 'sawah', 'slug' => 'sawah'])->assertJsonValidationErrors(['slug']);
    expect(ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'tenant.subdomain_changed')->count())->toBe(0);

    $this->putJson($path, ['subdomain' => 'sawah'])->assertOk()->assertJsonPath('data.subdomain', 'sawah')->assertJsonPath('data.slug', 'rumah-sawah');
    $this->putJson($path, ['subdomain' => 'sawah'])->assertOk();
    $log = ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'tenant.subdomain_changed')->sole();
    expect($log->tenant_id)->toBe($this->tenant->id)
        ->and($log->old_values)->toBe(['subdomain' => 'rumahsawah'])
        ->and($log->new_values)->toBe(['subdomain' => 'sawah']);

    // The old address is free at once, and is not redirected.
    resolveHost('rumahsawah.koristay.com')->assertNotFound();
    resolveHost('sawah.koristay.com')->assertOk()->assertJsonPath('data.primary_host', 'sawah.koristay.com');
    $this->putJson("/api/admin/tenants/{$other->ulid}/website/subdomain", ['subdomain' => 'rumahsawah'])->assertOk();
});
