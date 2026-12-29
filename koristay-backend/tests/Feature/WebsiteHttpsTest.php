<?php

use App\Actions\Tenancy\SeedDefaultRoles;
use App\Actions\Website\ActivateWebsiteDomains;
use App\Models\ActivityLog;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\User;
use App\Models\WebsiteDomain;
use App\Notifications\OwnerDomainFailed;
use App\Support\Dns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/** Every host points to KoriStay and shows its token, unless a test says otherwise. */
class HttpsTestDns extends Dns
{
    public ?array $address = ['203.0.113.10'];

    /** @var list<string> Hosts without the records. */
    public array $gone = [];

    public array $tokens = ['koristay-verification=token'];

    public int $lookups = 0;

    public function txt(string $name): ?array
    {
        return $this->tokens;
    }

    public function addresses(string $name): ?array
    {
        $this->lookups++;

        return in_array($name, $this->gone, true) ? [] : $this->address;
    }
}

beforeEach(function () {
    $this->freezeSecond();
    Notification::fake();
    config(['app.sites_domain' => 'koristay.com', 'app.sites_ips' => ['203.0.113.10', '2001:db8::10'], 'app.sites_tls_token' => 'proxy-secret']);
    $this->app->instance(Dns::class, $this->dns = new HttpsTestDns);
    $this->tenant = Tenant::factory()->create(['slug' => 'rumah-sawah', 'name' => 'Rumah Sawah']);
    $this->owner = User::factory()->create();
    addWorkspaceMember($this->owner, $this->tenant, 'owner');
    Sanctum::actingAs($this->owner);
    $this->withHeader('X-Tenant', 'rumah-sawah');
    // The website answers like the real one: it sends guests to the primary host.
    $this->probes = [];
    $this->answer = fn (string $host) => Http::response('', 301, ['Location' => 'https://rumahsawah.koristay.com/']);
    Http::fake(function (Request $request, array $options) {
        $this->probes[] = [$request->url(), $options];

        return ($this->answer)(parse_url($request->url(), PHP_URL_HOST));
    });
});

function domainRow(string $host, string $status, array $extra = [], ?Tenant $tenant = null): WebsiteDomain
{
    $row = (new WebsiteDomain)->forceFill($extra + [
        'tenant_id' => ($tenant ?? test()->tenant)->id, 'host' => $host, 'www' => str_starts_with($host, 'www.'), 'token' => 'token',
        'status' => $status, 'verified_at' => $status === 'pending' ? null : now(), 'checked_at' => now(),
        'checks_until' => match ($status) {
            'pending' => now()->addHours(72), 'ssl_pending' => now()->addHours(24), default => null
        },
    ]);
    $row->save();

    return $row;
}

/** @return array<string, array{string, ?string, bool}> */
function hostStates(): array
{
    return WebsiteDomain::withoutGlobalScope(TenantScope::class)->orderBy('id')->get()
        ->mapWithKeys(fn (WebsiteDomain $domain) => [$domain->host => [$domain->status->value, $domain->failure?->value, $domain->is_primary]])->all();
}

function httpsLogs(): array
{
    return ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'like', 'website.%')->orderBy('id')->get()
        ->map(fn (ActivityLog $log) => [$log->event, $log->user_id, ...array_values($log->old_values ?? []), ...array_values($log->new_values ?? [])])->all();
}

/** Asks like the website's server does, without a workspace header. */
function whereGuestsGo(string $host): ?string
{
    return test()->call('GET', '/api/public/sites/resolve', ['host' => $host])->json('data.primary_host');
}

function runDomainChecks(): void
{
    test()->artisan('websites:check-domains')->assertSuccessful();
}

it('waits for the certificate, then makes the domain the primary host', function () {
    domainRow('villacontoh.com', 'dns_verified');
    domainRow('www.villacontoh.com', 'dns_verified');
    $during = [];
    $this->answer = function (string $host) use (&$during) {
        $during[$host] = [hostStates()[$host][0], whereGuestsGo($host)];

        return Http::response('', 301, ['Location' => 'https://rumahsawah.koristay.com/']);
    };
    expect(whereGuestsGo('villacontoh.com'))->toBeNull();

    ActivateWebsiteDomains::run($this->tenant->id);

    expect($during)->toBe(['villacontoh.com' => ['ssl_pending', 'rumahsawah.koristay.com'], 'www.villacontoh.com' => ['ssl_pending', 'rumahsawah.koristay.com']])
        ->and(hostStates())->toBe(['villacontoh.com' => ['active', null, true], 'www.villacontoh.com' => ['active', null, false]])
        ->and(array_map(whereGuestsGo(...), ['villacontoh.com', 'WWW.villacontoh.com:443', 'rumahsawah.koristay.com']))->toBe(['villacontoh.com', 'villacontoh.com', 'villacontoh.com'])
        ->and(httpsLogs())->toBe([
            ['website.domain_activated', null, 'villacontoh.com'], ['website.domain_activated', null, 'www.villacontoh.com'],
            ['website.primary_host_changed', null, 'rumahsawah.koristay.com', 'villacontoh.com'],
        ]);
    $this->getJson('/api/erp/website')->assertOk()->assertJsonPath('data.primary_host', 'villacontoh.com');
    $this->getJson('/api/erp/website/domains')->assertOk()->assertJsonPath('data.*.is_primary', [true, false])->assertJsonPath('data.*.checks_until', [null, null]);

    // The check only ever connects to KoriStay's own server, does not follow redirects and wants a valid certificate.
    [$url, $options] = $this->probes[0];
    expect($url)->toBe('https://villacontoh.com/')
        ->and($options['curl'][CURLOPT_RESOLVE])->toBe(['villacontoh.com:443:203.0.113.10,[2001:db8::10]'])
        ->and($options['allow_redirects'])->toBeFalse()
        ->and($options['verify'] ?? true)->toBeTrue();
});

it('keeps guests on the subdomain until the website answers over HTTPS', function (Closure $answer) {
    domainRow('villacontoh.com', 'dns_verified');
    $this->answer = $answer;
    ActivateWebsiteDomains::run($this->tenant->id);

    expect(hostStates())->toBe(['villacontoh.com' => ['ssl_pending', null, false]])
        ->and(whereGuestsGo('villacontoh.com'))->toBe('rumahsawah.koristay.com')
        ->and(httpsLogs())->toBe([]);
    $this->getJson('/api/erp/website/domains')->assertJsonPath('data.0.checks_until', now()->addHours(24)->toJSON());
})->with([
    'no valid certificate' => [fn () => Http::failedConnection('SSL certificate problem')],
    'a page' => [fn () => Http::response('Welcome')],
    'website is down' => [fn () => Http::response('', 502)],
    'temporary redirect' => [fn () => Http::response('', 302, ['Location' => 'https://rumahsawah.koristay.com/'])],
    'redirect without HTTPS' => [fn () => Http::response('', 301, ['Location' => 'http://rumahsawah.koristay.com/'])],
    'redirect to another website' => [fn () => Http::response('', 301, ['Location' => 'https://villalain.koristay.com/'])],
    'redirect without an address' => [fn () => Http::response('', 301)],
]);

it('accepts a website that still remembers the previous primary host', function () {
    domainRow('villacontoh.com', 'active', ['is_primary' => true]);
    domainRow('www.villacontoh.com', 'ssl_pending');
    ActivateWebsiteDomains::run($this->tenant->id);
    $this->answer = fn () => Http::response('', 301, ['Location' => 'https://villacontoh.com/']);
    expect(hostStates()['www.villacontoh.com'])->toBe(['active', null, false])
        ->and(whereGuestsGo('www.villacontoh.com'))->toBe('villacontoh.com');

    WebsiteDomain::withoutGlobalScope(TenantScope::class)->where('www', true)->update(['status' => 'ssl_pending', 'checks_until' => now()->addHour()]);
    ActivateWebsiteDomains::run($this->tenant->id);
    expect(hostStates()['www.villacontoh.com'])->toBe(['active', null, false]);
});

it('tries again with growing pauses, and tells the owner after a day', function () {
    domainRow('villacontoh.com', 'dns_verified');
    domainRow('www.villacontoh.com', 'dns_verified');
    $this->answer = fn () => Http::failedConnection();
    $start = now()->toImmutable();
    $attempts = [];
    for ($minute = 0; $minute <= 1500; $minute += 10) {
        $this->travelTo($start->addMinutes($minute));
        $before = count($this->probes);
        runDomainChecks();
        if (count($this->probes) > $before) {
            $attempts[] = $minute;
        }
    }

    expect(array_slice($attempts, 0, 7))->toBe([0, 10, 20, 40, 80, 140, 200])
        ->and(count($attempts))->toBeLessThan(35)
        ->and(end($attempts))->toBeGreaterThan(1440)
        ->and(hostStates())->toBe(['villacontoh.com' => ['failing', 'ssl', false], 'www.villacontoh.com' => ['failing', 'ssl', false]])
        ->and(whereGuestsGo('villacontoh.com'))->toBeNull()
        ->and(httpsLogs())->toBe([['website.domain_failed', null, 'villacontoh.com', 'ssl'], ['website.domain_failed', null, 'www.villacontoh.com', 'ssl']]);
    Notification::assertSentToTimes($this->owner, OwnerDomainFailed::class, 1);
    Notification::assertSentTo($this->owner, function (OwnerDomainFailed $mail) {
        $message = $mail->toMail($this->owner);
        expect($message->subject)->toBe('Domain villacontoh.com dan www.villacontoh.com perlu diperiksa')
            ->and(implode(' ', $message->introLines))->toContain('Sertifikat HTTPS', 'Rumah Sawah', 'CAA', 'rumahsawah.koristay.com');

        return true;
    });
});

it('starts again at the DNS records when someone presses check', function () {
    $row = domainRow('villacontoh.com', 'failing', ['failure' => 'ssl']);
    $this->postJson("/api/erp/website/domains/{$row->ulid}/check")->assertOk()->assertJsonPath('data.0.status', 'active');
    expect(array_column(httpsLogs(), 0))->toBe(['website.domain_verified', 'website.domain_activated', 'website.primary_host_changed']);

    $row->fresh()->forceFill(['status' => 'failing', 'failure' => 'dns', 'is_primary' => false])->save();
    $this->dns->gone = ['villacontoh.com'];
    $this->postJson("/api/erp/website/domains/{$row->ulid}/check")->assertOk()
        ->assertJsonPath('data.0.status', 'pending')->assertJsonPath('data.0.failure', 'address')->assertJsonPath('data.0.checks_until', now()->addHours(72)->toJSON());
});

it('looks for the certificate at once when someone presses check, but only while DNS is right', function () {
    $row = domainRow('villacontoh.com', 'ssl_pending');
    $this->answer = fn () => Http::failedConnection();
    runDomainChecks();
    $probes = count($this->probes);
    runDomainChecks();
    expect($this->probes)->toHaveCount($probes);
    $check = fn () => $this->postJson("/api/erp/website/domains/{$row->ulid}/check")->assertOk();
    $check()->assertJsonPath('data.0.status', 'ssl_pending');
    expect($this->probes)->toHaveCount($probes + 1);

    $this->dns->address = null;
    $check()->assertJsonPath('data.0.status', 'ssl_pending');
    $this->dns->address = ['198.51.100.7'];
    $check()->assertJsonPath('data.0.status', 'pending')->assertJsonPath('data.0.failure', 'address');
    expect($this->probes)->toHaveCount($probes + 2);
});

it('lets go of a domain that points elsewhere for three days', function (?array $address, string $warning) {
    domainRow('villacontoh.com', 'active', ['is_primary' => true]);
    // The proof may go once the domain works.
    $this->dns->tokens = [];
    $this->travel(1)->day();
    runDomainChecks();
    expect(hostStates()['villacontoh.com'])->toBe(['active', null, true]);

    $this->dns->address = $address;
    $this->travel(1)->day();
    runDomainChecks();
    $until = now()->addDays(3)->toJSON();
    foreach ([1, 1] as $days) {
        expect(hostStates()['villacontoh.com'])->toBe(['active', $warning, true]);
        $this->getJson('/api/erp/website/domains')->assertJsonPath('data.0.checks_until', $until);
        $this->travel($days)->day();
        runDomainChecks();
    }
    Notification::assertNothingSent();
    expect(whereGuestsGo('rumahsawah.koristay.com'))->toBe('villacontoh.com');

    $this->travel(1)->day();
    $this->travel(1)->second();
    runDomainChecks();
    expect(hostStates()['villacontoh.com'])->toBe(['failing', 'dns', false])
        ->and(whereGuestsGo('rumahsawah.koristay.com'))->toBe('rumahsawah.koristay.com')
        ->and(whereGuestsGo('villacontoh.com'))->toBeNull()
        ->and(httpsLogs())->toBe([['website.domain_failed', null, 'villacontoh.com', 'dns'], ['website.primary_host_changed', null, 'villacontoh.com', 'rumahsawah.koristay.com']]);
    Notification::assertSentToTimes($this->owner, OwnerDomainFailed::class, 1);
    Notification::assertSentTo($this->owner, fn (OwnerDomainFailed $mail) => str_contains(implode(' ', $mail->toMail($this->owner)->introLines), 'tiga hari tidak mengarah ke KoriStay'));
    $this->travel(2)->days();
    runDomainChecks();
    Notification::assertSentToTimes($this->owner, OwnerDomainFailed::class, 1);
})->with([
    'other server' => [['198.51.100.7'], 'address'],
    'domain that ran out' => [null, 'lookup'],
]);

it('forgives a domain that comes back in time, and looks once a day', function () {
    domainRow('villacontoh.com', 'active', ['is_primary' => true]);
    $this->travel(23)->hours();
    runDomainChecks();
    expect($this->dns->lookups)->toBe(0);
    $this->travel(1)->hour();
    $this->dns->gone = ['villacontoh.com'];
    runDomainChecks();
    runDomainChecks();
    expect($this->dns->lookups)->toBe(1);

    $this->dns->gone = [];
    $this->travel(1)->day();
    runDomainChecks();
    expect(hostStates()['villacontoh.com'])->toBe(['active', null, true]);

    // A later problem gets its own three days.
    $this->dns->gone = ['villacontoh.com'];
    $this->travel(4)->days();
    runDomainChecks();
    expect(hostStates()['villacontoh.com'])->toBe(['active', 'address', true]);
});

it('stops looking for a www version that was never set up', function () {
    domainRow('villacontoh.com', 'active', ['is_primary' => true]);
    domainRow('www.villacontoh.com', 'pending');
    $this->travel(4)->days();
    runDomainChecks();
    expect(hostStates())->toBe(['villacontoh.com' => ['active', null, true], 'www.villacontoh.com' => ['pending', null, false]])
        ->and($this->dns->lookups)->toBe(1);
});

it('moves guests to the other host of the domain when one of them fails', function () {
    domainRow('villacontoh.com', 'active', ['is_primary' => true, 'failure' => 'address', 'checks_until' => now()->subMinute(), 'checked_at' => now()->subDay()]);
    domainRow('www.villacontoh.com', 'active');
    $this->dns->gone = ['villacontoh.com'];
    runDomainChecks();

    expect(hostStates())->toBe(['villacontoh.com' => ['failing', 'dns', false], 'www.villacontoh.com' => ['active', null, true]])
        ->and(whereGuestsGo('rumahsawah.koristay.com'))->toBe('www.villacontoh.com');
});

it('judges no domain without the addresses of its own server', function () {
    config(['app.sites_ips' => []]);
    $row = domainRow('villacontoh.com', 'active', ['is_primary' => true, 'failure' => 'address', 'checks_until' => now()->subMinute(), 'checked_at' => now()->subDays(2)]);
    $this->artisan('websites:check-domains')->assertSuccessful()->expectsOutput('SITES_IPS is not set, so no domain was checked.');
    $this->postJson("/api/erp/website/domains/{$row->ulid}/check")->assertStatus(503);
    expect(hostStates()['villacontoh.com'])->toBe(['active', 'address', true]);
});

it('leaves domains of a closed workspace alone', function () {
    domainRow('villacontoh.com', 'active', ['is_primary' => true, 'checked_at' => now()->subDays(9)]);
    domainRow('www.villacontoh.com', 'dns_verified');
    $this->tenant->forceFill(['status' => 'suspended'])->save();
    runDomainChecks();
    ActivateWebsiteDomains::run($this->tenant->id);

    expect($this->dns->lookups)->toBe(0)->and($this->probes)->toBe([])
        ->and(whereGuestsGo('villacontoh.com'))->toBeNull();
});

it('survives a domain that is removed while it waits for the certificate', function () {
    domainRow('villacontoh.com', 'dns_verified');
    $this->answer = function () {
        WebsiteDomain::withoutGlobalScope(TenantScope::class)->delete();

        return Http::response('', 301, ['Location' => 'https://rumahsawah.koristay.com/']);
    };
    ActivateWebsiteDomains::run($this->tenant->id);
    expect(hostStates())->toBe([])->and(httpsLogs())->toBe([]);
});

it('lets the owner choose between the domain and its www version', function () {
    $apex = domainRow('villacontoh.com', 'active', ['is_primary' => true]);
    $www = domainRow('www.villacontoh.com', 'ssl_pending');
    $choose = fn (WebsiteDomain $row, array $body = []): TestResponse => $this->postJson("/api/erp/website/domains/{$row->ulid}/primary", $body);
    $choose($www)->assertConflict()->assertJsonPath('message', 'This host is not active yet.');
    $choose($www, ['is_primary' => true])->assertJsonValidationErrors(['is_primary']);

    $www->forceFill(['status' => 'active'])->save();
    $choose($www)->assertOk()->assertJsonPath('data.*.is_primary', [false, true]);
    $choose($www)->assertOk();
    expect(whereGuestsGo('villacontoh.com'))->toBe('www.villacontoh.com')
        ->and(httpsLogs())->toBe([['website.primary_host_changed', $this->owner->id, 'villacontoh.com', 'www.villacontoh.com']]);

    // The choice stays when the other host becomes active later.
    $apex->fresh()->forceFill(['status' => 'ssl_pending', 'checks_until' => now()->addDay()])->save();
    ActivateWebsiteDomains::run($this->tenant->id);
    expect(hostStates()['villacontoh.com'])->toBe(['active', null, false]);
    $this->travel(2)->days();
    runDomainChecks();
    expect(whereGuestsGo('villacontoh.com'))->toBe('www.villacontoh.com');

    $other = Tenant::factory()->create(['slug' => 'villa-lain']);
    addWorkspaceMember($this->owner, $other, 'owner');
    $this->withHeader('X-Tenant', 'villa-lain');
    $choose($apex)->assertNotFound();

    SeedDefaultRoles::run($this->tenant);
    $this->withHeader('X-Tenant', 'rumah-sawah');
    $role = $this->postJson('/api/erp/roles', ['name' => 'Editor', 'permissions' => ['website.view', 'website.update']])->assertCreated()->json('data.id');
    $staff = User::factory()->create();
    $member = TenantMember::factory()->for($this->tenant)->for($staff)->create(['property_access' => 'all']);
    $this->putJson("/api/erp/staff/{$member->ulid}/roles", ['role_ids' => [$role]])->assertOk();
    Sanctum::actingAs($staff);
    $choose($apex)->assertForbidden();
});

it('sends guests back to the subdomain when the domain is removed', function () {
    $row = domainRow('villacontoh.com', 'active', ['is_primary' => true]);
    $this->deleteJson("/api/erp/website/domains/{$row->ulid}")->assertNoContent();
    expect(whereGuestsGo('rumahsawah.koristay.com'))->toBe('rumahsawah.koristay.com')->and(whereGuestsGo('villacontoh.com'))->toBeNull();
});

it('gives a failed domain to a workspace that proves it', function () {
    $old = domainRow('villacontoh.com', 'failing', ['failure' => 'dns']);
    $other = Tenant::factory()->create(['slug' => 'villa-baru']);
    addWorkspaceMember($this->owner, $other, 'owner');
    $this->withHeader('X-Tenant', 'villa-baru');
    $id = $this->postJson('/api/erp/website/domains', ['domain' => 'villacontoh.com'])->assertCreated()->json('data.0.id');
    $this->dns->tokens[] = 'koristay-verification='.WebsiteDomain::withoutGlobalScope(TenantScope::class)->where('ulid', $id)->value('token');
    $this->answer = fn () => Http::response('', 301, ['Location' => 'https://villabaru.koristay.com/']);
    $this->postJson("/api/erp/website/domains/{$id}/check")->assertOk()->assertJsonPath('data.0.status', 'active');

    $this->withHeader('X-Tenant', 'rumah-sawah');
    $this->postJson("/api/erp/website/domains/{$old->ulid}/check")->assertOk()->assertJsonPath('data.0.status', 'pending')->assertJsonPath('data.0.failure', 'taken');
    expect($this->getJson('/api/public/sites/resolve?host=villacontoh.com')->json('data.tenant'))->toBe('villa-baru');
});

it('lets the proxy get certificates only for hosts that proved themselves', function () {
    foreach (['pending', 'dns_verified', 'ssl_pending', 'active', 'failing', 'disabled'] as $i => $status) {
        domainRow("{$status}.example.com", $status, tenant: Tenant::factory()->create());
    }
    $ask = fn (string $query, string $token = 'proxy-secret') => $this->getJson("/api/internal/site-certificates/{$token}{$query}")->status();

    expect(array_map(fn (string $status) => $ask("?domain={$status}.example.com"), ['pending', 'dns_verified', 'ssl_pending', 'active', 'failing', 'disabled']))
        ->toBe([404, 204, 204, 204, 404, 404])
        ->and($ask('?domain=ACTIVE.example.com'))->toBe(204)
        ->and([$ask('?domain=lain.com'), $ask(''), $ask('?domain[]=active.example.com'), $ask('?domain=active.example.com', 'salah')])->toBe([404, 404, 404, 404]);
    // The proxy asks for all guests without signing in, so the limit per visitor does not count.
    $this->app['auth']->forgetGuards();
    for ($i = 0; $i < 70; $i++) {
        $last = $ask('?domain=active.example.com');
    }
    expect($last)->toBe(204);

    config(['app.sites_tls_token' => null]);
    expect($ask('?domain=active.example.com'))->toBe(404)->and($ask('?domain=active.example.com', '%20'))->toBe(404);
});

it('shows super admins every domain', function () {
    domainRow('villacontoh.com', 'active', ['is_primary' => true]);
    $archived = Tenant::factory()->create(['slug' => 'arsip', 'name' => 'Villa Arsip']);
    domainRow('villalama.com', 'failing', ['failure' => 'dns'], $archived);
    $archived->delete();
    $this->getJson('/api/admin/domains')->assertForbidden();

    Sanctum::actingAs(User::factory()->create(['is_super_admin' => true]));
    $list = $this->getJson('/api/admin/domains')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 2);
    expect($list->json('data.0'))->toMatchArray(['host' => 'villacontoh.com', 'status' => 'active', 'is_primary' => true, 'failure' => null])
        ->and($list->json('data.0.tenant'))->toBe(['id' => $this->tenant->ulid, 'name' => 'Rumah Sawah', 'slug' => 'rumah-sawah', 'status' => 'active', 'archived_at' => null])
        ->and($list->json('data.1.tenant.archived_at'))->not->toBeNull()
        ->and($list->getContent())->not->toContain('token');
    $hosts = fn (string $query) => $this->getJson('/api/admin/domains?'.$query)->assertOk()->json('data.*.host');
    expect($hosts('status=failing'))->toBe(['villalama.com'])
        ->and($hosts('search=CONTOH'))->toBe(['villacontoh.com'])
        ->and($hosts('search=arsip'))->toBe(['villalama.com'])
        ->and($hosts('search=arsip&status=active'))->toBe([])
        ->and($hosts('per_page=1&page=2'))->toBe(['villalama.com']);
    $this->getJson('/api/admin/domains?status=salah')->assertJsonValidationErrors(['status']);
});

it('lets super admins turn a domain off, and only they turn it on again', function () {
    $apex = domainRow('villacontoh.com', 'active', ['is_primary' => true]);
    $www = domainRow('www.villacontoh.com', 'pending');
    $this->postJson("/api/admin/domains/{$apex->ulid}/disable")->assertForbidden();
    $admin = User::factory()->create(['is_super_admin' => true]);
    Sanctum::actingAs($admin);
    $this->postJson("/api/admin/domains/{$www->ulid}/disable")->assertOk()->assertJsonPath('data.*.status', ['disabled', 'disabled']);
    $this->postJson("/api/admin/domains/{$www->ulid}/disable")->assertOk();
    expect(whereGuestsGo('villacontoh.com'))->toBeNull()
        ->and(whereGuestsGo('rumahsawah.koristay.com'))->toBe('rumahsawah.koristay.com')
        ->and(httpsLogs())->toBe([['website.domain_disabled', $admin->id, 'villacontoh.com'], ['website.primary_host_changed', $admin->id, 'villacontoh.com', 'rumahsawah.koristay.com']]);

    Sanctum::actingAs($this->owner);
    $this->deleteJson("/api/erp/website/domains/{$apex->ulid}")->assertConflict();
    $this->postJson("/api/erp/website/domains/{$apex->ulid}/check")->assertOk()->assertJsonPath('data.*.status', ['disabled', 'disabled']);
    $this->travel(2)->days();
    runDomainChecks();
    expect(array_column(hostStates(), 0))->toBe(['disabled', 'disabled'])->and($this->probes)->toBe([]);

    Sanctum::actingAs($admin);
    $this->postJson("/api/admin/domains/{$apex->ulid}/enable")->assertOk()->assertJsonPath('data.*.status', ['pending', 'pending'])->assertJsonPath('data.0.verified_at', null);
    runDomainChecks();
    runDomainChecks();
    expect(hostStates())->toBe(['villacontoh.com' => ['active', null, true], 'www.villacontoh.com' => ['active', null, false]]);
});

it('cannot turn off a domain in a workspace that only typed it', function () {
    domainRow('villacontoh.com', 'active', tenant: Tenant::factory()->create());
    $typed = domainRow('villacontoh.com', 'pending');
    Sanctum::actingAs(User::factory()->create(['is_super_admin' => true]));
    $this->postJson("/api/admin/domains/{$typed->ulid}/disable")->assertConflict();
    expect(WebsiteDomain::withoutGlobalScope(TenantScope::class)->orderBy('id')->pluck('status')->map->value->all())->toBe(['active', 'pending'])
        ->and(httpsLogs())->toBe([]);
});
