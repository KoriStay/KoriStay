<?php

use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\TenantInvitation;
use App\Models\TenantMember;
use App\Models\User;
use App\Notifications\OwnerInvitation;
use App\Support\TenantContext;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->freezeSecond();
    $this->admin = User::factory()->create(['is_super_admin' => true]);
    $this->path = '/api/admin/tenants';
    $this->payload = ['name' => 'Bali Luxury', 'slug' => 'bali-luxury', 'country_code' => 'ID', 'currency_code' => 'IDR', 'timezone' => 'Asia/Makassar', 'owner_email' => 'Owner@Example.com'];
});

it('only admits verified active super admins', function () {
    $this->getJson($this->path)->assertUnauthorized();
    $owner = User::factory()->create();
    $tenant = Tenant::factory()->create();
    TenantMember::factory()->for($owner)->for($tenant)->owner()->create();
    foreach ([$owner, User::factory()->unverified()->create(['is_super_admin' => true]), User::factory()->create(['is_super_admin' => true, 'status' => 'suspended'])] as $user) {
        Sanctum::actingAs($user);
        $this->getJson($this->path)->assertForbidden();
        $this->postJson($this->path, $this->payload)->assertForbidden();
        $this->postJson($this->path.'/'.$tenant->ulid.'/suspend')->assertForbidden();
    }
    expect(Tenant::count())->toBe(1);
});

it('creates a pending workspace and delivers a single usable secret to its future owner', function () {
    Notification::fake();
    config(['app.frontend_url' => 'https://app.koristay.test']);
    Sanctum::actingAs($this->admin);
    $result = $this->postJson($this->path, $this->payload, ['X-Tenant' => 'not-a-real-workspace'])->assertCreated()
        ->assertJsonPath('data.status', 'pending_activation')->assertJsonPath('data.owner', null)
        ->assertJsonPath('data.owner_invitation.email', 'owner@example.com')->assertJsonPath('data.owner_invitation.status', 'pending');
    $tenant = Tenant::sole();
    $invite = TenantInvitation::withoutGlobalScope(TenantScope::class)->sole();
    expect($result->json('data.id'))->toBe($tenant->ulid)
        ->and($invite->invited_by)->toBe($this->admin->id)
        ->and($invite->expires_at->equalTo(now()->addHours(72)))->toBeTrue()
        ->and(DB::table('roles')->where('tenant_id', $tenant->id)->count())->toBe(2)
        ->and(DB::table('role_has_permissions')->count())->toBe(10)
        ->and(DB::table('tenant_members')->count())->toBe(0);
    $mail = Notification::sent(new AnonymousNotifiable, OwnerInvitation::class)->sole();
    $recipient = Notification::route('mail', 'owner@example.com');
    expect($mail->shouldSend($recipient, 'mail'))->toBeTrue();
    $link = $mail->toMail($recipient)->actionUrl;
    $token = Str::after($link, '#token=');
    expect(hash('sha256', $token))->toBe($invite->token_hash)
        ->and($result->getContent())->not->toContain($token, $invite->token_hash)
        ->and(json_encode(DB::table('activity_logs')->get()))->not->toContain($token, $invite->token_hash);
    $this->assertDatabaseHas('activity_logs', ['event' => 'tenant.created', 'user_id' => $this->admin->id, 'tenant_id' => $tenant->id]);
    $this->assertDatabaseHas('activity_logs', ['event' => 'owner.invited', 'user_id' => $this->admin->id, 'tenant_id' => $tenant->id]);
    $owner = User::factory()->create(['email' => 'owner@example.com']);
    Sanctum::actingAs($owner);
    $this->postJson('/api/auth/invitations/accept', compact('token'))->assertOk();
    $this->getJson('/api/erp/workspace', ['X-Tenant' => $tenant->slug])->assertOk()->assertJsonPath('data.is_owner', true);
    Sanctum::actingAs($this->admin);
    $url = $this->path.'/'.$tenant->ulid;
    $this->getJson($url)->assertOk()->assertJsonPath('data.owner.id', $owner->ulid)->assertJsonPath('data.owner_invitation', null);
    $this->postJson($url.'/owner-invitations', ['owner_email' => 'other@example.com'])->assertConflict();
});

it('rotates and revokes invitations without crossing tenants or reusing stale links', function () {
    Notification::fake();
    Sanctum::actingAs($this->admin);
    $data = $this->postJson($this->path, $this->payload)->assertCreated()->json('data');
    $base = $this->path.'/'.$data['id'].'/owner-invitations';
    $id = $data['owner_invitation']['id'];
    $first = Notification::sent(new AnonymousNotifiable, OwnerInvitation::class)->sole();
    $other = Tenant::factory()->create(['status' => 'pending_activation']);
    $this->deleteJson($this->path.'/'.$other->ulid.'/owner-invitations/'.$id)->assertNotFound();
    $this->postJson($base, ['owner_email' => 'other@example.com'])->assertConflict();
    $this->travel(73)->hours();
    $this->getJson($this->path.'/'.$data['id'])->assertJsonPath('data.owner_invitation.status', 'expired');
    $newId = $this->postJson($base.'/'.$id.'/resend')->assertOk()->json('data.owner_invitation.id');
    expect($newId)->not->toBe($id)->and($first->shouldSend(Notification::route('mail', 'owner@example.com'), 'mail'))->toBeFalse();
    $this->postJson($base.'/'.$id.'/resend')->assertNotFound();
    $this->deleteJson($base.'/'.$newId)->assertOk()->assertJsonPath('data.owner_invitation', null);
    $this->postJson($base, ['owner_email' => 'new@example.com'])->assertOk()->assertJsonPath('data.owner_invitation.email', 'new@example.com');
    expect(DB::table('tenant_invitations')->whereNull('revoked_at')->count())->toBe(1)
        ->and(app(TenantContext::class)->id())->toBeNull();
});

it('rejects malformed or reserved fields and duplicate slugs before invitation delivery', function () {
    Notification::fake();
    Sanctum::actingAs($this->admin);
    Tenant::factory()->create(['slug' => 'existing']);
    foreach (['admin', 'existing', 'Bad Slug', 'api'] as $slug) {
        $this->postJson($this->path, compact('slug') + $this->payload)->assertUnprocessable()->assertJsonValidationErrors('slug');
    }
    $this->postJson($this->path, ['owner_email' => 'invalid', 'status' => 'active', 'timezone' => 'Fake/City'] + $this->payload)->assertUnprocessable()->assertJsonValidationErrors(['owner_email', 'status', 'timezone']);
    Notification::assertNothingSent();
    expect(Tenant::count())->toBe(1);
});

it('updates profiles, filters the list and protects lifecycle transitions', function () {
    Notification::fake();
    Sanctum::actingAs($this->admin);
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->create();
    TenantMember::factory()->owner()->for($tenant)->for($owner)->create();
    $url = $this->path.'/'.$tenant->ulid;
    $pending = $this->postJson($this->path, $this->payload)->assertCreated()->json('data.id');
    $this->getJson($this->path.'?status=pending_activation&search=Luxury&per_page=1')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $pending);
    $this->postJson($this->path.'/'.$pending.'/reactivate')->assertConflict();
    $this->patchJson($url, ['name' => 'Updated', 'slug' => $tenant->slug])->assertOk()->assertJsonPath('data.name', 'Updated');
    $this->patchJson($url, ['status' => 'active'])->assertUnprocessable();
    $this->postJson($url.'/suspend')->assertOk()->assertJsonPath('data.status', 'suspended');
    Sanctum::actingAs($owner);
    $this->getJson('/api/erp/workspace', ['X-Tenant' => $tenant->slug])->assertForbidden();
    Sanctum::actingAs($this->admin);
    $this->postJson($url.'/reactivate')->assertOk()->assertJsonPath('data.status', 'active');
    $this->deleteJson($url)->assertOk();
    $this->getJson($url)->assertNotFound();
    $this->getJson($this->path.'?archived=1')->assertJsonPath('data.0.id', $tenant->ulid);
    $this->postJson($url.'/restore')->assertOk()->assertJsonPath('data.owner.id', $owner->ulid);
});

it('transfers ownership only to an active member and clears the former owner rights', function () {
    Sanctum::actingAs($this->admin);
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->create();
    $target = User::factory()->create();
    $old = TenantMember::factory()->owner()->for($tenant)->for($owner)->create();
    $url = $this->path.'/'.$tenant->ulid.'/transfer-ownership';
    $body = ['current_owner_id' => $owner->ulid, 'new_owner_id' => $target->ulid];
    $this->postJson($url, $body)->assertNotFound();
    $other = Tenant::factory()->create();
    $member = addWorkspaceMember($target, $tenant, 'front_desk');
    addWorkspaceMember($target, $other, 'housekeeping');
    $this->postJson($url, $body)->assertOk()->assertJsonPath('data.owner.id', $target->ulid);
    $this->postJson($url, $body)->assertConflict();
    $this->assertDatabaseMissing('model_has_roles', ['tenant_id' => $tenant->id, 'model_id' => $target->id]);
    $this->assertDatabaseHas('model_has_roles', ['tenant_id' => $other->id, 'model_id' => $target->id]);
    expect($old->fresh()->is_owner)->toBeFalse()->and($old->fresh()->property_access->value)->toBe('selected')
        ->and($member->fresh()->is_owner)->toBeTrue()->and($member->fresh()->property_access->value)->toBe('all');
});

it('bootstraps a platform account without shared credentials or automatic verification', function () {
    Notification::fake();
    $this->artisan('koristay:create-super-admin')->expectsQuestion('Name', 'Platform')
        ->expectsQuestion('Email', 'platform@example.com')->expectsQuestion('Password', 'admin-password-123')
        ->expectsQuestion('Confirm password', 'admin-password-123')->assertSuccessful();
    $user = User::whereEmail('platform@example.com')->sole();
    expect($user->is_super_admin)->toBeTrue()->and($user->hasVerifiedEmail())->toBeFalse();
    Notification::assertSentTo($user, VerifyEmail::class);
});

it('queues encrypted mail only after a successful transaction', function () {
    config(['queue.default' => 'database']);
    Sanctum::actingAs($this->admin);
    DB::beginTransaction();
    try {
        $this->postJson($this->path, $this->payload)->assertCreated();
        expect(DB::table('jobs')->count())->toBe(0);
    } finally {
        DB::rollBack();
    }
    expect(Tenant::count())->toBe(0)->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('activity_logs')->count())->toBe(0);
    $this->postJson($this->path, $this->payload)->assertCreated();
    $payload = json_decode(DB::table('jobs')->sole()->payload, true);
    expect($payload['data']['command'])->not->toContain('owner@example.com', 'Bali Luxury');
    $job = unserialize(decrypt($payload['data']['command']));
    expect($job->notification)->toBeInstanceOf(OwnerInvitation::class)
        ->and($job->notification->shouldSend(Notification::route('mail', 'owner@example.com'), 'mail'))->toBeTrue();
});

it('invalidates the invitation on archive even after restoring the workspace', function () {
    Notification::fake();
    Sanctum::actingAs($this->admin);
    $id = $this->postJson($this->path, $this->payload)->assertCreated()->json('data.id');
    $url = $this->path.'/'.$id;
    $this->deleteJson($url)->assertOk();
    $this->postJson($url.'/restore')->assertOk()->assertJsonPath('data.status', 'pending_activation')->assertJsonPath('data.owner_invitation', null);
    $mail = Notification::sent(new AnonymousNotifiable, OwnerInvitation::class)->sole();
    expect($mail->shouldSend(Notification::route('mail', 'owner@example.com'), 'mail'))->toBeFalse();
});

it('loads the tenant list with a bounded number of queries', function () {
    Sanctum::actingAs($this->admin);
    Tenant::factory()->count(8)->create()->each(fn ($tenant) => TenantMember::factory()->for($tenant)->owner()->create());
    DB::enableQueryLog();
    $this->getJson($this->path)->assertOk()->assertJsonCount(8, 'data');
    $queries = DB::getQueryLog();
    DB::disableQueryLog();
    expect(count($queries))->toBeLessThanOrEqual(6);
});
