<?php

use App\Actions\Tenancy\SeedDefaultRoles;
use App\Models\ActivityLog;
use App\Models\Property;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\User;
use App\Models\WebsiteDomain;
use App\Support\Dns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/** Answers from arrays. A name set to null is a lookup that failed, and a name that is not set has no record. */
class DomainTestDns extends Dns
{
    public array $txt = [];

    public array $addresses = [];

    public array $asked = [];

    public ?Closure $during = null;

    public function txt(string $name): ?array
    {
        $this->asked[] = $name;
        ($this->during ?? fn () => null)();

        return array_key_exists($name, $this->txt) ? $this->txt[$name] : [];
    }

    public function addresses(string $name): ?array
    {
        return array_key_exists($name, $this->addresses) ? $this->addresses[$name] : [];
    }
}

beforeEach(function () {
    $this->freezeSecond();
    // What happens after DNS is right is in WebsiteHttpsTest.
    Queue::fake();
    config(['app.sites_domain' => 'koristay.com', 'app.sites_ips' => ['203.0.113.10', '2001:DB8:0:0::10']]);
    $this->dns = new DomainTestDns;
    $this->app->instance(Dns::class, $this->dns);
    $this->tenant = Tenant::factory()->create(['slug' => 'rumah-sawah']);
    $this->other = Tenant::factory()->create(['slug' => 'villa-lain']);
    $this->owner = User::factory()->create();
    addWorkspaceMember($this->owner, $this->tenant, 'owner');
    $this->rival = User::factory()->create();
    addWorkspaceMember($this->rival, $this->other, 'owner');
    actInWorkspace($this->owner, $this->tenant);
});

function actInWorkspace(User $user, Tenant $tenant): void
{
    test()->withHeader('X-Tenant', $tenant->slug);
    Sanctum::actingAs($user);
}

function addDomain(string $domain = 'villacontoh.com'): TestResponse
{
    return test()->postJson('/api/erp/website/domains', ['domain' => $domain]);
}

function checkDomain(): TestResponse
{
    $id = test()->getJson('/api/erp/website/domains')->assertOk()->json('data.0.id');

    return test()->postJson("/api/erp/website/domains/{$id}/check");
}

/** Puts the records the console shows into DNS. */
function pointDomain(string $domain = 'villacontoh.com', bool $www = true): void
{
    $hosts = test()->getJson('/api/erp/website/domains')->assertOk()->json('data');
    test()->dns->txt["_koristay.{$domain}"] = [...test()->dns->txt["_koristay.{$domain}"] ?? ['v=spf1 -all'], $hosts[0]['records'][0]['value']];
    test()->dns->addresses[$domain] = ['203.0.113.10'];
    if ($www) {
        test()->dns->addresses["www.{$domain}"] = ['203.0.113.10', '2001:db8::10'];
    }
}

function domainStates(): array
{
    return array_map(fn (array $host) => [$host['status'], $host['failure']], test()->getJson('/api/erp/website/domains')->assertOk()->json('data'));
}

function domainLogs(string $event): array
{
    return ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', $event)->orderBy('id')->get()
        ->map(fn (ActivityLog $log) => [$log->tenant_id, $log->user_id, ($log->new_values ?? $log->old_values)['host']])->all();
}

it('adds a domain with its www version and shows the records to create', function () {
    $this->getJson('/api/erp/website/domains')->assertOk()->assertExactJson(['data' => []]);

    $hosts = addDomain(' WWW.VillaContoh.com. ')->assertCreated()->assertJsonCount(2, 'data')->json('data');
    $token = WebsiteDomain::withoutGlobalScope(TenantScope::class)->distinct()->pluck('token')->sole();
    $proof = ['type' => 'TXT', 'name' => '_koristay.villacontoh.com', 'value' => "koristay-verification={$token}"];

    expect($hosts[0])->toMatchArray(['host' => 'villacontoh.com', 'status' => 'pending', 'failure' => null, 'checked_at' => null, 'verified_at' => null])
        ->and($hosts[0]['records'])->toEqual([$proof, ['type' => 'A', 'name' => 'villacontoh.com', 'value' => '203.0.113.10'], ['type' => 'AAAA', 'name' => 'villacontoh.com', 'value' => '2001:db8::10']])
        ->and($hosts[1]['host'])->toBe('www.villacontoh.com')
        ->and($hosts[1]['records'])->toEqual([$proof, ['type' => 'CNAME', 'name' => 'www.villacontoh.com', 'value' => 'sites.koristay.com']])
        ->and(Carbon\Carbon::parse($hosts[0]['checks_until'])->equalTo(now()->addHours(72)))->toBeTrue()
        ->and(domainLogs('website.domain_added'))->toBe([[$this->tenant->id, $this->owner->id, 'villacontoh.com']])
        ->and(ActivityLog::withoutGlobalScope(TenantScope::class)->get()->toJson())->not->toContain($token);
    $this->getJson('/api/erp/website/domains')->assertOk()->assertExactJson(['data' => $hosts]);
});

it('stores international names in punycode', function () {
    addDomain('Viläsawah.co.id')->assertCreated()->assertJsonPath('data.*.host', ['xn--vilsawah-2za.co.id', 'www.xn--vilsawah-2za.co.id']);
});

it('refuses anything but a domain name of the owner', function (string $domain, string $message) {
    addDomain($domain)->assertJsonValidationErrors(['domain' => $message]);
    expect(WebsiteDomain::withoutGlobalScope(TenantScope::class)->count())->toBe(0);
})->with([
    'address of a page' => ['https://villacontoh.com/', 'Enter only the domain name'],
    'one word' => ['villacontoh', 'Enter only the domain name'],
    'www of a top-level domain' => ['www.com', 'Enter only the domain name'],
    'server address' => ['203.0.113.10', 'Enter only the domain name'],
    'underscore' => ['villa_contoh.com', 'Enter only the domain name'],
    'no room for the TXT name' => [implode('.', array_fill(0, 4, str_repeat('a', 60))).'.com', 'Enter only the domain name'],
    'platform domain' => ['koristay.com', 'KoriStay addresses'],
    'subdomain of the platform' => ['rumahsawah.koristay.com', 'KoriStay addresses'],
]);

it('keeps one domain per workspace, and needs the server addresses to be configured', function () {
    $this->postJson('/api/erp/website/domains', ['domain' => 'villacontoh.com', 'status' => 'active'])->assertJsonValidationErrors(['status']);
    addDomain()->assertCreated();
    addDomain('villalain.com')->assertConflict()->assertJsonPath('message', 'This workspace already has a domain. Remove it first.');

    actInWorkspace($this->rival, $this->other);
    config(['app.sites_ips' => []]);
    addDomain('villalain.com')->assertStatus(503)->assertJsonPath('message', 'Custom domains are not available yet.');
});

it('verifies each host once its own records are right', function () {
    addDomain()->assertCreated();
    checkDomain()->assertOk()->assertJsonPath('data.0.failure', 'ownership')->assertJsonPath('data.1.failure', 'ownership');

    pointDomain(www: false);
    checkDomain()->assertOk()->assertJsonPath('data.0.status', 'dns_verified')->assertJsonPath('data.0.failure', null)->assertJsonPath('data.0.checks_until', null)
        ->assertJsonPath('data.1.status', 'pending')->assertJsonPath('data.1.failure', 'address');
    expect($this->getJson('/api/erp/website/domains')->json('data.0.verified_at'))->not->toBeNull();

    pointDomain();
    checkDomain()->assertOk();
    checkDomain()->assertOk();
    expect(domainStates())->toBe([['dns_verified', null], ['dns_verified', null]])
        ->and(domainLogs('website.domain_verified'))->toBe([[$this->tenant->id, $this->owner->id, 'villacontoh.com'], [$this->tenant->id, $this->owner->id, 'www.villacontoh.com']]);
});

it('explains what is wrong with the records', function (Closure $break, string $failure) {
    addDomain()->assertCreated();
    pointDomain();
    $break($this->dns);

    checkDomain()->assertOk()->assertJsonPath('data.0.status', 'pending')->assertJsonPath('data.0.failure', $failure);
})->with([
    'token of someone else' => [fn (DomainTestDns $dns) => $dns->txt['_koristay.villacontoh.com'] = ['koristay-verification=salah'], 'ownership'],
    'token on the domain itself' => [function (DomainTestDns $dns) {
        $dns->txt = ['villacontoh.com' => $dns->txt['_koristay.villacontoh.com']];
    }, 'ownership'],
    'no address' => [fn (DomainTestDns $dns) => $dns->addresses['villacontoh.com'] = [], 'address'],
    'other server' => [fn (DomainTestDns $dns) => $dns->addresses['villacontoh.com'] = ['198.51.100.7'], 'address'],
    'old address left behind' => [fn (DomainTestDns $dns) => $dns->addresses['villacontoh.com'] = ['203.0.113.10', '198.51.100.7'], 'address'],
    'old IPv6 address left behind' => [fn (DomainTestDns $dns) => $dns->addresses['villacontoh.com'] = ['203.0.113.10', '2001:db8::99'], 'address'],
    'no answer for the token' => [fn (DomainTestDns $dns) => $dns->txt['_koristay.villacontoh.com'] = null, 'lookup'],
    'no answer for the address' => [fn (DomainTestDns $dns) => $dns->addresses['villacontoh.com'] = null, 'lookup'],
]);

it('takes verification back when the records are gone, but not when DNS does not answer', function () {
    addDomain()->assertCreated();
    pointDomain();
    checkDomain()->assertOk();

    $this->dns->txt['_koristay.villacontoh.com'] = null;
    checkDomain()->assertOk();
    expect(domainStates())->toBe([['dns_verified', null], ['dns_verified', null]]);

    $this->dns->txt = [];
    checkDomain()->assertOk()->assertJsonPath('data.0.verified_at', null)->assertJsonPath('data.0.checks_until', fn (?string $until) => $until !== null);
    expect(domainStates())->toBe([['pending', 'ownership'], ['pending', 'ownership']]);
});

it('gives a domain to the workspace that proves it, not to the one that typed it first', function () {
    addDomain()->assertCreated();
    actInWorkspace($this->rival, $this->other);
    addDomain()->assertCreated();
    pointDomain();
    checkDomain()->assertOk();
    expect(domainStates())->toBe([['dns_verified', null], ['dns_verified', null]]);

    // Even with its own token in DNS, the first workspace comes too late.
    actInWorkspace($this->owner, $this->tenant);
    pointDomain();
    checkDomain()->assertOk();
    expect(domainStates())->toBe([['pending', 'taken'], ['pending', 'taken']])
        ->and(domainLogs('website.domain_verified'))->toHaveCount(2);

    $id = $this->getJson('/api/erp/website/domains')->json('data.0.id');
    $this->deleteJson("/api/erp/website/domains/{$id}")->assertNoContent();
    addDomain()->assertJsonValidationErrors(['domain' => 'This domain is already in use.']);
});

it('looks at pending hosts of active workspaces for 72 hours, until someone asks again', function () {
    addDomain()->assertCreated();
    $this->artisan('websites:check-domains')->assertSuccessful()->expectsOutput('Checked the domains of 1 workspace(s).');
    expect(domainStates())->toBe([['pending', 'ownership'], ['pending', 'ownership']]);

    $this->travel(73)->hours();
    pointDomain(www: false);
    $this->artisan('websites:check-domains')->expectsOutput('Checked the domains of 0 workspace(s).');
    expect(domainStates()[0])->toBe(['pending', 'ownership']);

    $this->dns->txt['_koristay.villacontoh.com'] = [];
    checkDomain()->assertOk();
    $this->travel(71)->hours();
    pointDomain(www: false);
    $this->tenant->forceFill(['status' => 'suspended'])->save();
    $this->artisan('websites:check-domains')->expectsOutput('Checked the domains of 0 workspace(s).');
    $this->tenant->forceFill(['status' => 'active'])->save();
    $this->artisan('websites:check-domains')->expectsOutput('Checked the domains of 1 workspace(s).');
    expect(domainStates())->toBe([['dns_verified', null], ['pending', 'address']])
        ->and(domainLogs('website.domain_verified'))->toBe([[$this->tenant->id, null, 'villacontoh.com']]);

    // The scheduler leaves the verified host alone while it still waits for www.
    $this->dns->addresses = [];
    $this->artisan('websites:check-domains')->assertSuccessful();
    expect(domainStates())->toBe([['dns_verified', null], ['pending', 'address']]);
});

it('checks the other workspaces when one check breaks', function () {
    addDomain('satu.com')->assertCreated();
    actInWorkspace($this->rival, $this->other);
    addDomain('dua.com')->assertCreated();
    pointDomain('dua.com');
    $this->dns->during = fn () => end($this->dns->asked) === '_koristay.satu.com' ? throw new RuntimeException('DNS broke') : null;

    $this->artisan('websites:check-domains')->assertSuccessful();
    expect(domainStates())->toBe([['dns_verified', null], ['dns_verified', null]]);
});

it('removes both hosts at once, also while a check waits for DNS', function () {
    addDomain()->assertCreated();
    $first = WebsiteDomain::withoutGlobalScope(TenantScope::class)->first()->token;
    $www = $this->getJson('/api/erp/website/domains')->json('data.1.id');
    $this->deleteJson("/api/erp/website/domains/{$www}")->assertNoContent();
    $this->deleteJson("/api/erp/website/domains/{$www}")->assertNotFound();
    expect(domainStates())->toBe([])
        ->and(domainLogs('website.domain_removed'))->toBe([[$this->tenant->id, $this->owner->id, 'villacontoh.com']]);

    addDomain()->assertCreated();
    expect(WebsiteDomain::withoutGlobalScope(TenantScope::class)->first()->token)->not->toBe($first);
    pointDomain();
    $this->dns->during = fn () => WebsiteDomain::withoutGlobalScope(TenantScope::class)->delete();
    checkDomain()->assertOk()->assertExactJson(['data' => []]);
    expect(domainLogs('website.domain_verified'))->toBe([]);
});

it('keeps domains inside their workspace', function () {
    addDomain()->assertCreated();
    $id = $this->getJson('/api/erp/website/domains')->json('data.0.id');

    actInWorkspace($this->rival, $this->other);
    $this->getJson('/api/erp/website/domains')->assertOk()->assertExactJson(['data' => []]);
    $this->postJson("/api/erp/website/domains/{$id}/check")->assertNotFound();
    $this->deleteJson("/api/erp/website/domains/{$id}")->assertNotFound();
    expect($this->dns->asked)->toBe([]);

    actInWorkspace($this->owner, $this->tenant);
    expect(domainStates())->toHaveCount(2);
});

it('is only for staff who may publish and hold every property', function () {
    SeedDefaultRoles::run($this->tenant);
    addDomain()->assertCreated();
    $id = $this->getJson('/api/erp/website/domains')->json('data.0.id');
    $staff = User::factory()->create();
    $member = TenantMember::factory()->for($this->tenant)->for($staff)->create();
    $property = Property::factory()->for($this->tenant)->create();
    $grant = function (array $permissions, array $properties) use ($staff, $member) {
        actInWorkspace($this->owner, $this->tenant);
        $role = $this->postJson('/api/erp/roles', ['name' => 'Web '.Str::random(6), 'permissions' => $permissions])->assertCreated()->json('data.id');
        $this->putJson("/api/erp/staff/{$member->ulid}/roles", ['role_ids' => [$role]])->assertOk();
        $this->putJson("/api/erp/staff/{$member->ulid}/properties", $properties)->assertOk();
        actInWorkspace($staff, $this->tenant);
    };
    $calls = fn (): array => [
        $this->getJson('/api/erp/website/domains')->status(), addDomain('lain.com')->status(),
        $this->postJson("/api/erp/website/domains/{$id}/check")->status(), $this->deleteJson("/api/erp/website/domains/{$id}")->status(),
    ];

    $grant(['website.view', 'website.update'], ['property_access' => 'all']);
    expect($calls())->toBe([403, 403, 403, 403]);
    $grant(['website.view', 'website.publish'], ['property_access' => 'selected', 'property_ids' => [$property->ulid]]);
    expect($calls())->toBe([403, 403, 403, 403]);
    $grant(['website.view', 'website.publish'], ['property_access' => 'all']);
    expect($calls())->toBe([200, 409, 200, 204]);
});
