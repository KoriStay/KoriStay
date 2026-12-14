<?php

use App\Enums\TenantStatus;
use App\Models\PropertyMember;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantInvitation;
use App\Models\TenantMember;
use App\Models\User;
use App\Support\TenantContext;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['status' => 'pending_activation']);
    $this->sender = User::factory()->create(['is_super_admin' => true]);
    $this->secret = Str::random(64);
    $this->invite = TenantInvitation::factory()->for($this->tenant)->create([
        'token_hash' => hash('sha256', $this->secret),
        'invited_by' => $this->sender->id,
        'email' => 'new@example.com',
    ]);
    $this->registration = ['name' => 'Invited Owner', 'email' => 'NEW@example.com', 'password' => 'test-password-123', 'password_confirmation' => 'test-password-123', 'token' => $this->secret];
});

it('requires a valid invitation, verified email and sign-in to activate an owner exactly once', function () {
    Notification::fake();
    $this->postJson('/api/auth/register', ['token' => 'wrong'] + $this->registration)->assertUnprocessable();
    $this->postJson('/api/auth/register', ['email' => 'other@example.com'] + $this->registration)->assertUnprocessable();
    $this->postJson('/api/auth/register', $this->registration + ['is_super_admin' => true])->assertCreated();
    $this->postJson('/api/auth/register', $this->registration)->assertUnprocessable();
    $user = User::whereEmail('new@example.com')->sole();
    expect($user->is_super_admin)->toBeFalse()->and($user->workspaces()->count())->toBe(0);
    $link = Notification::sent($user, VerifyEmail::class)->sole()->toMail($user)->actionUrl;
    $accept = '/api/auth/invitations/accept';
    $token = ['token' => $this->secret];
    $this->postJson($accept, $token)->assertUnauthorized();
    Sanctum::actingAs($user);
    $this->postJson($accept, $token)->assertForbidden();
    $this->getJson($link)->assertOk();
    Sanctum::actingAs($user->fresh());
    $this->postJson($accept, $token)->assertOk()->assertJsonPath('data.id', $this->tenant->ulid)->assertJsonPath('data.is_owner', true);
    $this->postJson($accept, $token)->assertUnprocessable();
    expect($this->tenant->fresh()->status)->toBe(TenantStatus::Active)
        ->and($this->invite->fresh()->accepted_at)->not->toBeNull()
        ->and($user->workspaces()->count())->toBe(1);
    $this->assertDatabaseHas('tenant_members', ['tenant_id' => $this->tenant->id, 'user_id' => $user->id, 'is_owner' => true, 'property_access' => 'all']);
    expect(app(TenantContext::class)->id())->toBeNull()->and(getPermissionsTeamId())->toBeNull();
});

it('keeps the tenant pending when eligibility changes', function (string $reason) {
    $user = User::factory()->create(['email' => $reason === 'mismatch' ? 'other@example.com' : $this->invite->email]);
    match ($reason) {
        'revoked' => $this->invite->forceFill(['revoked_at' => now()])->save(),
        'expired' => $this->invite->forceFill(['expires_at' => now()->subMinute()])->save(),
        'sender' => $this->sender->forceFill(['is_super_admin' => false])->save(),
        default => null,
    };
    Sanctum::actingAs($user);
    $this->postJson('/api/auth/invitations/accept', ['token' => $this->secret])->assertUnprocessable();
    expect($this->invite->fresh()->accepted_at)->toBeNull()->and(DB::table('tenant_members')->count())->toBe(0)
        ->and(app(TenantContext::class)->id())->toBeNull()->and(getPermissionsTeamId())->toBeNull();
})->with(['revoked', 'expired', 'sender', 'mismatch']);

it('replaces stale staff assignments only inside the invited workspace', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $user = User::factory()->create();
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    addWorkspaceMember($user, $a, 'front_desk');
    $member = addWorkspaceMember($user, $b, 'front_desk');
    $member->forceFill(['status' => 'removed'])->save();
    PropertyMember::factory()->for($b)->for($member)->create();
    $owner = User::factory()->create();
    addWorkspaceMember($owner, $b, 'owner');
    $role = DB::table('roles')->where('tenant_id', $b->id)->where('name', 'housekeeping')->value('id');
    $secret = Str::random(64);
    TenantInvitation::factory()->staff()->for($b)->create(['role_id' => $role, 'email' => $user->email, 'invited_by' => $owner->id, 'token_hash' => hash('sha256', $secret)]);
    Sanctum::actingAs($user);
    $this->postJson('/api/auth/invitations/accept', ['token' => $secret])->assertOk();
    $this->getJson('/api/erp/workspace', ['X-Tenant' => $b->slug])->assertOk()->assertJsonPath('data.roles', ['housekeeping'])->assertJsonPath('data.property_ids', []);
    $this->getJson('/api/erp/workspace', ['X-Tenant' => $a->slug])->assertOk()->assertJsonPath('data.roles', ['front_desk']);
});

it('limits delegated invitations to permissions the inviter can still grant', function (bool $allowed) {
    $this->seed(RoleAndPermissionSeeder::class);
    $tenant = Tenant::factory()->create();
    $sender = User::factory()->create();
    $recipient = User::factory()->create();
    $secret = Str::random(64);
    app(TenantContext::class)->setTenant($tenant);
    $senderRole = Role::factory()->create();
    $senderRole->syncPermissions(['staff.invite', 'properties.view']);
    TenantMember::factory()->for($sender)->create();
    $sender->assignRole($senderRole);
    $role = Role::factory()->create();
    $role->syncPermissions([$allowed ? 'properties.view' : 'roles.update']);
    $invite = TenantInvitation::factory()->staff()->create(['invited_by' => $sender->id, 'email' => $recipient->email, 'role_id' => $role->id, 'token_hash' => hash('sha256', $secret)]);
    Sanctum::actingAs($recipient);
    $this->postJson('/api/auth/invitations/accept', ['token' => $secret])->assertStatus($allowed ? 200 : 422);
    expect($invite->fresh()->accepted_at !== null)->toBe($allowed)->and($recipient->workspaces()->exists())->toBe($allowed);
})->with([true, false]);
