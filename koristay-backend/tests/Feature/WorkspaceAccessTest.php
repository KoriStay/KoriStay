<?php

use App\Actions\Tenancy\SeedDefaultRoles;
use App\Models\PropertyMember;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\User;
use App\Notifications\StaffInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['queue.default' => 'database']);
    config(['app.frontend_url' => 'https://app.koristay.test']);
    $this->tenant = Tenant::factory()->create();
    $this->owner = User::factory()->create();
    $this->ownerMember = addWorkspaceMember($this->owner, $this->tenant, 'owner');
    SeedDefaultRoles::run($this->tenant);
    Sanctum::actingAs($this->owner);
    $this->withHeader('X-Tenant', $this->tenant->slug);
    $this->rolesUrl = '/api/erp/roles';
    $this->invites = '/api/erp/staff/invitations';
    $this->payload = ['name' => 'Night Manager', 'permissions' => ['properties.view', 'dashboard.view']];
});

it('manages a custom role and returns only public identifiers', function () {
    $this->getJson('/api/erp/permissions')->assertOk()->assertJsonCount(36, 'data')->assertJsonFragment(['staff.invite']);
    $id = $this->postJson($this->rolesUrl, $this->payload)->assertCreated()->assertJsonMissingPath('data.tenant_id')
        ->assertJsonPath('data.permissions', ['dashboard.view', 'properties.view'])->json('data.id');
    expect(Str::isUlid($id))->toBeTrue();
    $url = $this->rolesUrl.'/'.$id;
    $this->getJson($this->rolesUrl.'?per_page=2')->assertJsonPath('meta.total', 4);
    $this->getJson($url)->assertOk()->assertJsonPath('data.name', 'Night Manager');
    $this->patchJson($url, ['description' => 'Lobby', 'permissions' => []])->assertOk()->assertJsonPath('data.permissions', []);
    $this->patchJson($url, ['name' => 'Reception'])->assertOk()->assertJsonPath('data.description', 'Lobby');
    $this->deleteJson($url)->assertNoContent();
    $this->getJson($url)->assertNotFound();
    foreach (['role.created', 'role.updated', 'role.deleted'] as $event) {
        $this->assertDatabaseHas('activity_logs', ['event' => $event, 'tenant_id' => $this->tenant->id, 'user_id' => $this->owner->id]);
    }
});

it('rejects reserved, duplicate and untrusted fields', function () {
    Notification::fake();
    foreach (['Owner', 'super_admin', 'Super Admin', 'FRONT_DESK'] as $name) {
        $this->postJson($this->rolesUrl, ['name' => $name] + $this->payload)->assertUnprocessable();
    }
    foreach ([['tenant_id' => 1], ['permissions' => ['admin.manage']], ['permissions' => ['staff.view', 'staff.view']], ['is_owner' => true]] as $invalid) {
        $this->postJson($this->rolesUrl, $invalid + $this->payload)->assertUnprocessable();
    }
    $this->postJson($this->invites, ['email' => 'user@example.org', 'role_id' => (string) Str::ulid(), 'property_access' => 'all'])->assertUnprocessable();
    Notification::assertNothingSent();
});

it('invites an owner from a different business with an independent selected membership', function () {
    Notification::fake();
    $id = $this->postJson($this->rolesUrl, $this->payload)->assertCreated()->json('data.id');
    $other = Tenant::factory()->create();
    $user = User::factory()->create(['email' => 'staff@example.org']);
    addWorkspaceMember($user, $other, 'owner');
    $body = ['email' => 'Staff@Example.org', 'role_id' => $id];
    $response = $this->postJson($this->invites, $body)->assertCreated()->assertJsonPath('data.role.id', $id)->assertJsonPath('data.email', $user->email);
    $this->postJson($this->invites, $body)->assertConflict();
    $this->getJson($this->invites)->assertJsonCount(1, 'data');
    $this->deleteJson($this->rolesUrl.'/'.$id)->assertConflict();
    $mail = Notification::sent(new AnonymousNotifiable, StaffInvitation::class)->sole();
    $recipient = Notification::route('mail', $user->email);
    expect((new StaffInvitation('Villa evil.example/login', 'token'))->toMail($recipient)->introLines[0])->toContain('evil. example')->not->toContain('evil.example');
    expect($mail->shouldSend($recipient, 'mail'))->toBeTrue();
    $token = Str::after($mail->toMail($recipient)->actionUrl, '#token=');
    expect($response->getContent().json_encode(DB::table('activity_logs')->get()))->not->toContain($token, hash('sha256', $token));
    Sanctum::actingAs($user);
    $this->postJson('/api/auth/invitations/accept', compact('token'))->assertOk();
    $this->postJson('/api/auth/invitations/accept', compact('token'))->assertUnprocessable();
    $this->getJson('/api/erp/workspace')->assertOk()->assertJsonPath('data.roles', ['Night Manager'])
        ->assertJsonPath('data.is_owner', false)->assertJsonPath('data.property_access', 'selected')->assertJsonPath('data.property_ids', []);
    $this->getJson('/api/erp/workspace', ['X-Tenant' => $other->slug])->assertJsonPath('data.is_owner', true);
    Sanctum::actingAs($this->owner);
    $this->postJson($this->invites, $body)->assertConflict();
    $this->getJson($this->invites)->assertJsonCount(0, 'data');
    $this->getJson('/api/erp/staff')->assertJsonPath('data.0.roles.0.id', $id);
});

it('rotates expired invitations and suppresses delivery after revocation', function () {
    Notification::fake();
    $role = $this->getJson($this->rolesUrl)->json('data.0.id');
    $email = 'new@example.org';
    $id = $this->postJson($this->invites, ['email' => $email, 'role_id' => $role])->assertCreated()->json('data.id');
    $this->travel(73)->hours();
    $this->getJson($this->invites)->assertJsonPath('data.0.status', 'expired');
    $next = $this->postJson($this->invites.'/'.$id.'/resend')->assertSuccessful()->json('data.id');
    expect($next)->not->toBe($id);
    $this->deleteJson($this->invites.'/'.$id)->assertNotFound();
    $this->deleteJson($this->invites.'/'.$next)->assertNoContent();
    $messages = Notification::sent(new AnonymousNotifiable, StaffInvitation::class);
    expect($messages)->toHaveCount(2);
    foreach ($messages as $mail) {
        expect($mail->shouldSend(Notification::route('mail', $email), 'mail'))->toBeFalse();
    }
});

it('isolates roles and invitations across workspaces even for the same owner', function () {
    $other = Tenant::factory()->create();
    addWorkspaceMember($this->owner, $other, 'owner');
    $role = $this->postJson($this->rolesUrl, $this->payload)->json('data.id');
    $invite = $this->postJson($this->invites, ['email' => 'new@example.org', 'role_id' => $role])->json('data.id');
    $this->withHeader('X-Tenant', $other->slug);
    $this->postJson($this->rolesUrl, $this->payload)->assertCreated();
    $this->getJson($this->rolesUrl.'/'.$role)->assertNotFound();
    $this->patchJson($this->rolesUrl.'/'.$role, ['permissions' => []])->assertNotFound();
    $this->deleteJson($this->rolesUrl.'/'.$role)->assertNotFound();
    $this->postJson($this->invites, ['email' => 'new@example.org', 'role_id' => $role])->assertNotFound();
    $this->deleteJson($this->invites.'/'.$invite)->assertNotFound();
    $this->getJson($this->invites)->assertJsonCount(0, 'data');
});

it('requires membership and permission for every access management endpoint', function () {
    Notification::fake();
    $user = User::factory()->create();
    Sanctum::actingAs($user);
    $this->getJson($this->rolesUrl)->assertForbidden();
    addWorkspaceMember($user, $this->tenant, 'housekeeping');
    $id = (string) Str::ulid();
    foreach ([$this->rolesUrl, $this->rolesUrl.'/'.$id, '/api/erp/permissions', '/api/erp/staff', $this->invites] as $url) {
        $this->getJson($url)->assertForbidden();
    }
    $this->postJson($this->rolesUrl, $this->payload)->assertForbidden();
    $this->patchJson($this->rolesUrl.'/'.$id)->assertForbidden();
    $this->deleteJson($this->rolesUrl.'/'.$id)->assertForbidden();
    $this->putJson('/api/erp/staff/'.$id.'/roles')->assertForbidden();
    $this->postJson($this->invites)->assertForbidden();
    $this->postJson($this->invites.'/'.$id.'/resend')->assertForbidden();
    $this->deleteJson($this->invites.'/'.$id)->assertForbidden();
    Notification::assertNothingSent();
    Sanctum::actingAs(User::factory()->create(['is_super_admin' => true]));
    $this->postJson($this->rolesUrl, $this->payload)->assertCreated();
});

it('synchronizes only active staff roles in the requested workspace and applies changes immediately', function () {
    $staff = User::factory()->create();
    $member = addWorkspaceMember($staff, $this->tenant, 'housekeeping');
    $other = Tenant::factory()->create();
    $foreign = addWorkspaceMember($staff, $other, 'front_desk');
    $inactive = TenantMember::factory()->for($this->tenant)->create(['status' => 'suspended']);
    $id = $this->postJson($this->rolesUrl, ['permissions' => ['roles.view']] + $this->payload)->json('data.id');
    foreach ([$this->ownerMember, $foreign, $inactive] as $invalid) {
        $this->putJson('/api/erp/staff/'.$invalid->ulid.'/roles', ['role_ids' => [$id]])->assertNotFound();
    }
    $url = '/api/erp/staff/'.$member->ulid.'/roles';
    $this->putJson($url, ['role_ids' => [(string) Str::ulid()]])->assertNotFound();
    $this->putJson($url, ['role_ids' => [$id], 'is_owner' => true])->assertUnprocessable();
    $this->putJson($url, ['role_ids' => [$id]])->assertOk()->assertJsonPath('data.roles.0.id', $id);
    $this->deleteJson($this->rolesUrl.'/'.$id)->assertConflict();
    Sanctum::actingAs($staff);
    $this->getJson($this->rolesUrl)->assertOk();
    Sanctum::actingAs($this->owner);
    $this->patchJson($this->rolesUrl.'/'.$id, ['permissions' => []])->assertOk();
    Sanctum::actingAs($staff);
    $this->getJson($this->rolesUrl)->assertForbidden();
    Sanctum::actingAs($this->owner);
    $this->putJson($url, ['role_ids' => []])->assertOk()->assertJsonCount(0, 'data.roles');
    $this->assertDatabaseHas('model_has_roles', ['tenant_id' => $other->id, 'model_id' => $staff->id]);
    $this->deleteJson($this->rolesUrl.'/'.$id)->assertNoContent();
});

it('limits delegated changes to grantable permissions, property scope and unused roles', function () {
    Notification::fake();
    $staff = User::factory()->create();
    $member = TenantMember::factory()->for($this->tenant)->for($staff)->create();
    $target = TenantMember::factory()->for($this->tenant)->create();
    $all = addWorkspaceMember(User::factory()->create(), $this->tenant);
    $manager = $this->postJson($this->rolesUrl, ['name' => 'Supervisor', 'permissions' => ['staff.update', 'roles.create', 'roles.update', 'staff.invite', 'properties.view']])->json('data.id');
    $this->putJson('/api/erp/staff/'.$member->ulid.'/roles', ['role_ids' => [$manager]])->assertOk();
    $strong = $this->postJson($this->rolesUrl, $this->payload)->json('data.id');
    Sanctum::actingAs($staff);
    $this->postJson($this->rolesUrl, ['name' => 'Excess', 'permissions' => ['settings.update']])->assertForbidden();
    $this->patchJson($this->rolesUrl.'/'.$manager, ['permissions' => []])->assertForbidden();
    $this->patchJson($this->rolesUrl.'/'.$strong, ['permissions' => []])->assertForbidden();
    $this->postJson($this->invites, ['email' => 'person@example.org', 'role_id' => $strong])->assertForbidden();
    $weak = $this->postJson($this->rolesUrl, ['name' => 'Viewer', 'permissions' => ['properties.view']])->assertCreated()->json('data.id');
    $url = '/api/erp/staff/'.$target->ulid.'/roles';
    $this->putJson($url, ['role_ids' => [$strong]])->assertForbidden();
    foreach ([$member, $all] as $invalid) {
        $this->putJson('/api/erp/staff/'.$invalid->ulid.'/roles', ['role_ids' => [$weak]])->assertForbidden();
    }
    $assignment = PropertyMember::factory()->for($this->tenant)->for($target, 'tenantMember')->create();
    $this->putJson($url, ['role_ids' => [$weak]])->assertForbidden();
    PropertyMember::factory()->for($this->tenant)->for($member, 'tenantMember')->create(['property_id' => $assignment->property_id]);
    $this->putJson($url, ['role_ids' => [$weak]])->assertOk();
    $this->patchJson($this->rolesUrl.'/'.$weak, ['permissions' => []])->assertForbidden();
    $email = 'delegate@example.org';
    $this->postJson($this->invites, ['email' => $email, 'role_id' => $weak])->assertCreated();
    $mail = Notification::sent(new AnonymousNotifiable, StaffInvitation::class)->sole();
    $token = Str::after($mail->toMail(Notification::route('mail', $email))->actionUrl, '#token=');
    Sanctum::actingAs($this->owner);
    $this->putJson('/api/erp/staff/'.$member->ulid.'/roles', ['role_ids' => []])->assertOk();
    Sanctum::actingAs(User::factory()->create(['email' => $email]));
    $this->postJson('/api/auth/invitations/accept', compact('token'))->assertUnprocessable();
});

it('resolves multiple roles per tenant without carrying permissions between tabs', function () {
    $other = Tenant::factory()->create();
    $user = User::factory()->create();
    addWorkspaceMember($this->owner, $other, 'owner');
    $a = addWorkspaceMember($user, $this->tenant);
    $b = addWorkspaceMember($user, $other);
    foreach ([[$a, $this->tenant, 'roles.view'], [$b, $other, 'staff.view']] as [$member,$workspace,$permission]) {
        $this->withHeader('X-Tenant', $workspace->slug);
        $ids = [];
        foreach (['Supervisor' => $permission, 'Reception' => 'properties.view'] as $name => $ability) {
            $ids[] = $this->postJson($this->rolesUrl, ['name' => $name, 'permissions' => [$ability]])->assertCreated()->json('data.id');
        }
        $this->putJson('/api/erp/staff/'.$member->ulid.'/roles', ['role_ids' => $ids])->assertOk()->assertJsonCount(2, 'data.roles');
    }
    Sanctum::actingAs($user);
    foreach ([$this->tenant, $other, $this->tenant] as $workspace) {
        $this->withHeader('X-Tenant', $workspace->slug);
        $this->getJson($this->rolesUrl)->assertStatus($workspace === $other ? 403 : 200);
        $this->getJson('/api/erp/staff')->assertStatus($workspace === $other ? 200 : 403);
    }
});

it('queues encrypted staff invitations only after commit and checks validity on delivery', function () {
    $role = $this->getJson($this->rolesUrl)->json('data.0.id');
    $body = ['email' => 'queue@example.org', 'role_id' => $role];
    DB::beginTransaction();
    try {
        $this->postJson($this->invites, $body)->assertCreated();
        expect(DB::table('jobs')->count())->toBe(0);
    } finally {
        DB::rollBack();
    }
    expect(DB::table('jobs')->count())->toBe(0)->and(DB::table('tenant_invitations')->count())->toBe(0);
    $id = $this->postJson($this->invites, $body)->assertCreated()->json('data.id');
    $payload = json_decode(DB::table('jobs')->sole()->payload, true);
    expect($payload['data']['command'])->not->toContain($body['email']);
    $mail = unserialize(decrypt($payload['data']['command']))->notification;
    $recipient = Notification::route('mail', $body['email']);
    expect($mail)->toBeInstanceOf(StaffInvitation::class)
        ->and($mail->shouldSend($recipient, 'mail'))->toBeTrue();
    $this->deleteJson($this->invites.'/'.$id)->assertNoContent();
    expect($mail->shouldSend($recipient, 'mail'))->toBeFalse();
});
