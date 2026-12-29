<?php

use App\Models\Property;
use App\Models\PropertyMember;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\User;
use App\Support\TenantContext;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('uses real bearer tokens for login, profile and device-specific logout', function () {
    $user = User::factory()->create();
    $other = $user->createToken('other')->plainTextToken;
    $login = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password', 'device_name' => 'phone'], ['X-Tenant' => 'ignored'])->assertOk()
        ->assertJsonPath('user.id', $user->ulid)->assertJsonPath('user.email_verified', true)->assertJsonCount(0, 'workspaces');
    expect($user->refresh()->last_login_at)->not->toBeNull();
    $this->assertDatabaseHas('activity_logs', ['user_id' => $user->id, 'event' => 'auth.login', 'tenant_id' => null]);

    $this->withToken($login->json('token'))->getJson('/api/auth/me')->assertOk()->assertJsonMissingPath('token')->assertJsonMissingPath('user.password');
    Auth::forgetGuards();
    $this->postJson('/api/auth/logout')->assertOk();
    $this->assertDatabaseHas('activity_logs', ['user_id' => $user->id, 'event' => 'auth.logout', 'tenant_id' => null]);
    Auth::forgetGuards();
    $this->getJson('/api/auth/me')->assertUnauthorized();
    Auth::forgetGuards();
    $this->withToken($other)->getJson('/api/auth/me')->assertOk();
});

it('uses the same response for unknown, suspended and active emails and revokes all tokens on reset', function () {
    Notification::fake();
    $user = User::factory()->create();
    $suspended = User::factory()->create(['status' => 'suspended']);
    $user->createToken('a');
    $user->createToken('b');
    $response = $this->postJson('/api/auth/forgot-password', ['email' => 'unknown@example.com'])->assertAccepted()->json();
    foreach ([$suspended->email, strtoupper($user->email), $user->email] as $email) {
        $this->postJson('/api/auth/forgot-password', compact('email'))->assertAccepted()->assertExactJson($response);
    }
    Notification::assertNotSentTo($suspended, ResetPassword::class);
    Notification::assertSentToTimes($user, ResetPassword::class, 1);
    $notification = Notification::sent($user, ResetPassword::class)->sole();
    expect($notification->toMail($user)->introLines)->toContain($notification->token);
    $payload = ['email' => $user->email, 'token' => $notification->token, 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123'];
    $this->postJson('/api/auth/reset-password', ['token' => 'wrong'] + $payload)->assertUnprocessable();
    expect($user->tokens()->count())->toBe(2);
    $this->postJson('/api/auth/reset-password', $payload)->assertOk();
    expect($user->tokens()->count())->toBe(0);
    $this->postJson('/api/auth/reset-password', $payload)->assertUnprocessable();
    $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertUnprocessable();
    $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'new-password-123'])->assertOk();
});

it('refuses invalid or expired verification signatures and throttles resends', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();
    Sanctum::actingAs($user);
    $path = '/api/auth/email/verification-notification';
    for ($i = 0; $i < 3; $i++) {
        $this->postJson($path)->assertAccepted();
    }
    $this->postJson($path)->assertTooManyRequests();
    $link = Notification::sent($user, VerifyEmail::class)->first()->toMail($user)->actionUrl;
    expect($link)->toContain($user->ulid);
    $this->getJson($link.'x')->assertForbidden();
    $this->travel(61)->minutes();
    $this->getJson($link)->assertForbidden();
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('resolves different permissions and properties on the same account without disclosing other tenants', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $user = User::factory()->create();
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    $member = addWorkspaceMember($user, $a, 'housekeeping');
    $member->forceFill(['property_access' => 'selected'])->save();
    $assigned = Property::factory()->for($a)->create();
    Property::factory()->for($a)->create();
    Property::factory()->for($b)->create();
    PropertyMember::factory()->for($member)->for($assigned)->for($a)->create();
    addWorkspaceMember($user, $b, 'owner');
    Sanctum::actingAs($user);
    $path = '/api/erp/workspace';
    $this->getJson($path)->assertForbidden();
    $this->getJson($path, ['X-Tenant' => $a->slug])->assertOk()->assertJsonPath('data.id', $a->ulid)
        ->assertJsonPath('data.property_ids', [$assigned->ulid])->assertJsonPath('data.roles', ['housekeeping'])
        ->assertJsonPath('data.permissions', ['bookings.view', 'housekeeping.update', 'housekeeping.view', 'units.view'])->assertJsonMissingPath('data.tenant_id');
    $this->getJson('/api/erp/units', ['X-Tenant' => $a->slug])->assertOk()->assertJsonCount(0, 'data');
    $this->getJson($path, ['X-Tenant' => $b->slug])->assertOk()->assertJsonPath('data.is_owner', true)
        ->assertJsonPath('data.roles', [])->assertJsonPath('data.property_access', 'all');
    $this->getJson($path, ['X-Tenant' => $a->slug])->assertOk()->assertJsonPath('data.is_owner', false);
    expect(app(TenantContext::class)->id())->toBeNull()->and(getPermissionsTeamId())->toBeNull();
});

it('blocks unverified accounts on ERP routes even with a membership', function () {
    $user = User::factory()->unverified()->create();
    $tenant = Tenant::factory()->create();
    TenantMember::factory()->for($user)->for($tenant)->owner()->create();
    Sanctum::actingAs($user);
    $this->getJson('/api/erp/workspace', ['X-Tenant' => $tenant->slug])->assertForbidden();
    $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('user.email_verified', false);
});

it('keeps workspace listing query count independent of membership count', function () {
    $user = User::factory()->create();
    TenantMember::factory()->for($user)->count(6)->create();
    Sanctum::actingAs($user);
    DB::enableQueryLog();
    $this->getJson('/api/auth/me')->assertOk()->assertJsonCount(6, 'workspaces');
    $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => str_contains($sql, 'tenant_members'));
    DB::disableQueryLog();
    expect($queries)->toHaveCount(1);
});

it('keeps a sign-in for a working day, or a month when remembered', function (array $input, string $valid, string $over) {
    $this->travelTo('2026-12-01 01:00:00');
    $user = User::factory()->create();
    $login = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password', ...$input])->assertOk();
    $profile = fn () => $this->withToken($login->json('token'))->getJson('/api/auth/me');

    expect($login->json('expires_at'))->toStartWith($over);
    $this->travelTo($valid);
    $profile()->assertOk();
    $this->travelTo(Carbon::parse($over)->addMinute());
    app('auth')->forgetGuards();
    $profile()->assertUnauthorized();
})->with([
    'not remembered' => [[], '2026-12-01 08:59:00', '2026-12-01T09:00:00'],
    'unticked' => [['remember' => false], '2026-12-01 08:59:00', '2026-12-01T09:00:00'],
    'remembered' => [['remember' => true], '2026-12-31 00:59:00', '2026-12-31T01:00:00'],
]);

it('never remembers a platform administrator and rejects an invalid choice', function () {
    $this->travelTo('2026-12-01 01:00:00');
    $admin = User::factory()->create(['is_super_admin' => true]);
    $login = ['email' => $admin->email, 'password' => 'password'];

    expect($this->postJson('/api/auth/login', [...$login, 'remember' => true])->assertOk()->json('expires_at'))->toStartWith('2026-12-01T09:00:00');
    $this->postJson('/api/auth/login', [...$login, 'remember' => 'selamanya'])->assertUnprocessable()->assertJsonValidationErrors('remember');
});

it('ends tokens issued before sign-ins expired and clears expired ones', function () {
    $user = User::factory()->create();
    $old = $user->createToken('lama')->plainTextToken;
    $this->withToken($old)->getJson('/api/auth/me')->assertOk();

    $this->travel(31)->days();
    app('auth')->forgetGuards();
    $this->withToken($old)->getJson('/api/auth/me')->assertUnauthorized();
    $this->artisan('sanctum:prune-expired', ['--hours' => 0])->assertSuccessful();
    expect($user->tokens()->count())->toBe(0);
});
