<?php

use App\Actions\Booking\CancelExpiredPendingBookings;
use App\Actions\Tenancy\SeedDefaultRoles;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Property;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->other = Tenant::factory()->create();
    $this->owner = User::factory()->create();
    addWorkspaceMember($this->owner, $this->tenant, 'owner');
    $this->one = Property::factory()->for($this->tenant)->create();
    $this->two = Property::factory()->for($this->tenant)->create();
    $this->path = '/api/erp/activity-logs';
    $this->adminPath = '/api/admin/activity-logs';
    $this->withHeader('X-Tenant', $this->tenant->slug);
});

it('limits audit access to verified actors with the right workspace permission', function () {
    $this->getJson($this->path)->assertUnauthorized();
    $this->getJson($this->adminPath)->assertUnauthorized();
    $staff = User::factory()->create();
    addWorkspaceMember($staff, $this->tenant, 'front_desk');
    $log = ActivityLog::factory()->for($this->tenant)->create();
    foreach ([$staff, User::factory()->create(), User::factory()->unverified()->create(['is_super_admin' => true]), User::factory()->create(['is_super_admin' => true, 'status' => 'suspended'])] as $actor) {
        Sanctum::actingAs($actor);
        $this->getJson($this->path)->assertForbidden();
        $this->getJson($this->path.'/'.$log->ulid)->assertForbidden();
        $this->getJson($this->adminPath)->assertForbidden();
        $this->getJson($this->adminPath.'/'.$log->ulid)->assertForbidden();
    }
    Sanctum::actingAs($this->owner);
    $this->getJson($this->adminPath)->assertForbidden();
    $this->getJson($this->path)->assertOk()->assertJsonPath('meta.total', 1);
    $this->getJson($this->path.'?tenant_id='.$this->other->ulid)->assertUnprocessable();
    $this->getJson($this->path.'?platform_only=1')->assertUnprocessable();
});

it('restricts staff to currently assigned locations before filtering, counting, or opening a log', function () {
    SeedDefaultRoles::run($this->tenant);
    $staff = User::factory()->create();
    $member = TenantMember::factory()->for($staff)->for($this->tenant)->create();
    Sanctum::actingAs($this->owner);
    $role = $this->postJson('/api/erp/roles', ['name' => 'Reviewer', 'permissions' => ['activity-logs.view']])->assertCreated()->json('data.id');
    $base = '/api/erp/staff/'.$member->ulid;
    $this->putJson($base.'/roles', ['role_ids' => [$role]])->assertOk();
    $visible = ActivityLog::factory()->for($this->tenant)->for($this->one)->create(['event' => 'property.updated']);
    $hidden = ActivityLog::factory()->for($this->tenant)->for($this->two)->create(['event' => 'property.updated']);
    $workspace = ActivityLog::factory()->for($this->tenant)->create();
    $foreign = ActivityLog::factory()->for($this->other)->create();
    $this->getJson($this->path.'/'.$foreign->ulid)->assertNotFound();
    Sanctum::actingAs($staff);
    $this->getJson($this->path)->assertJsonPath('meta.total', 0);
    Sanctum::actingAs($this->owner);
    $this->putJson($base.'/properties', ['property_access' => 'selected', 'property_ids' => [$this->one->ulid]])->assertOk();
    Sanctum::actingAs($staff);
    $this->getJson($this->path.'?per_page=1&event=property.updated')->assertOk()->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $visible->ulid)->assertJsonPath('data.0.property_id', $this->one->ulid);
    $this->getJson($this->path.'/'.$visible->ulid)->assertOk();
    foreach ([$hidden, $workspace, $foreign] as $denied) {
        $this->getJson($this->path.'/'.$denied->ulid)->assertNotFound();
    }
    $this->getJson($this->path.'?property_id='.$this->two->ulid)->assertJsonPath('meta.total', 0);
    $this->getJson($this->path.'?actor_id='.$hidden->user->ulid)->assertJsonPath('meta.total', 0);
    Sanctum::actingAs($this->owner);
    $this->putJson($base.'/properties', ['property_access' => 'selected', 'property_ids' => [$this->two->ulid]])->assertOk();
    Sanctum::actingAs($staff);
    $this->getJson($this->path.'/'.$visible->ulid)->assertNotFound();
    $this->getJson($this->path.'/'.$hidden->ulid)->assertOk();
    Sanctum::actingAs($this->owner);
    $this->putJson($base.'/properties', ['property_access' => 'all'])->assertOk();
    Sanctum::actingAs($staff);
    $this->getJson($this->path.'/'.$workspace->ulid)->assertOk();
    $this->getJson($this->path.'/'.$foreign->ulid)->assertNotFound();
    $member->forceFill(['status' => 'removed'])->save();
    $this->getJson($this->path.'/'.$workspace->ulid)->assertForbidden();
});

it('separates platform history from ERP and retains archived workspace and property identifiers', function () {
    $admin = User::factory()->create(['is_super_admin' => true]);
    $platform = ActivityLog::factory()->create(['tenant_id' => null, 'event' => 'auth.login']);
    $location = Property::factory()->for($this->other)->create();
    $archived = ActivityLog::factory()->for($this->other)->for($location)->create(['user_id' => null]);
    $location->delete();
    $this->other->delete();
    Sanctum::actingAs($admin);
    $this->getJson($this->path.'/'.$platform->ulid)->assertNotFound();
    $this->getJson($this->path.'/'.$archived->ulid)->assertNotFound();
    $this->getJson($this->path.'?event=admin.tenant_accessed')->assertOk()->assertJsonPath('data.0.actor.id', $admin->ulid)
        ->assertJsonPath('data.0.tenant_id', $this->tenant->ulid);
    $this->getJson($this->adminPath.'?platform_only=1')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $platform->ulid);
    $this->getJson($this->adminPath.'?tenant_id='.$this->other->ulid.'&property_id='.$location->ulid)->assertOk()
        ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $archived->ulid);
    $this->getJson($this->adminPath.'/'.$archived->ulid)->assertOk()->assertJsonPath('data.actor', null)
        ->assertJsonPath('data.tenant_id', $this->other->ulid)->assertJsonPath('data.property_id', $location->ulid);
});

it('records approved before and after values without exposing credentials or private request details', function () {
    Sanctum::actingAs($this->owner);
    $data = ['name' => 'Changed', 'settings' => ['token' => 'not-for-logs'], 'email' => 'private@example.org'];
    $this->patchJson('/api/erp/properties/'.$this->one->ulid, $data, ['User-Agent' => 'curl/8.0 not-for-logs'])->assertOk();
    $row = DB::table('activity_logs')->where('event', 'property.updated')->sole();
    expect($row->user_agent)->toBe('curl')->and($row->ip_address)->not->toBeNull()
        ->and(json_encode($row))->not->toContain('not-for-logs', 'private@example.org');
    $this->getJson($this->path.'/'.$row->ulid)->assertOk()->assertJsonPath('data.old_values.name', $this->one->name)
        ->assertJsonPath('data.new_values.name', 'Changed')->assertJsonPath('data.subject.id', $this->one->ulid)
        ->assertJsonPath('data.subject.type', 'property')->assertJsonPath('data.actor.id', $this->owner->ulid)
        ->assertJsonMissingPath('data.ip_address')->assertJsonMissingPath('data.user_agent')->assertJsonMissingPath('data.subject_id');
    $id = (string) Str::ulid();
    DB::table('activity_logs')->insert(['ulid' => $id, 'tenant_id' => $this->tenant->id, 'event' => 'role.updated',
        'metadata' => json_encode(['password' => 'not-for-logs', 'role' => 123, 'fields' => ['token', 'password', 'name']]),
        'new_values' => json_encode(['name' => ['token' => 'not-for-logs'], 'permissions' => ['roles.view', 'not-for-logs'], 'id' => 415])]);
    $this->getJson($this->path.'/'.$id)->assertOk()->assertJsonPath('data.new_values', ['permissions' => ['roles.view']])
        ->assertJsonPath('data.metadata', ['fields' => ['name']])->assertDontSee('not-for-logs');
});

it('filters inclusive UTC dates and keeps deterministic pagination without reflecting arbitrary query inputs', function () {
    Sanctum::actingAs($this->owner);
    $logs = [];
    foreach (['2026-12-01 23:59:59', '2026-12-02 00:00:00', '2026-12-02 23:59:59', '2026-12-02 23:59:59', '2026-12-03 00:00:00'] as $at) {
        $logs[] = ActivityLog::factory()->for($this->tenant)->for($this->owner)->create(['created_at' => $at, 'event' => 'staff.joined']);
    }
    $filter = '?from=2026-12-02&to=2026-12-02&event=staff.joined&actor_id='.$this->owner->ulid.'&per_page=1';
    $this->getJson($this->path.$filter.'&token=not-for-logs')->assertOk()->assertJsonPath('meta.total', 3)
        ->assertJsonPath('data.0.id', $logs[3]->ulid)->assertDontSee('not-for-logs');
    $this->getJson($this->path.$filter.'&page=2')->assertJsonPath('data.0.id', $logs[2]->ulid);
    $this->getJson($this->path.'?from=2026-12-02&to=2026-12-01&per_page=101&property_id=1')->assertJsonValidationErrors(['to', 'per_page', 'property_id']);
});

it('protects audit history even for direct database writes', function (string $action) {
    $log = ActivityLog::factory()->for($this->tenant)->create();
    $query = DB::table('activity_logs')->where('id', $log->id);
    $action === 'delete' ? $query->delete() : $query->update(['event' => 'changed']);
})->with(['update', 'delete'])->throws(QueryException::class);

it('logs successful booking changes in their property and attributes automatic expiry to the system', function () {
    $otherLocation = Property::factory()->for($this->other)->create();
    $local = Unit::factory()->for($this->tenant)->for($this->one)->create();
    $foreign = Unit::factory()->for($this->other)->for($otherLocation)->create();
    $body = ['unit_id' => $local->id, 'check_in' => now()->addDays(5)->toDateString(), 'check_out' => now()->addDays(6)->toDateString(),
        'guest_name' => 'Guest Hidden', 'guest_email' => 'guest@example.org', 'guest_phone' => '+6281234567890', 'guests' => 1];
    $this->postJson('/api/public/bookings', $body)->assertCreated();
    Sanctum::actingAs($this->owner);
    $bookingId = DB::table('bookings')->sole()->id;
    $this->postJson('/api/erp/bookings/'.$bookingId.'/confirm')->assertOk();
    $this->postJson('/api/erp/bookings/'.$bookingId.'/confirm')->assertConflict();
    $this->getJson($this->path.'?event=booking.status_changed')->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.old_values.status', 'pending')->assertJsonPath('data.0.new_values.status', 'confirmed')
        ->assertJsonPath('data.0.actor.id', $this->owner->ulid)->assertJsonPath('data.0.property_id', $this->one->ulid)
        ->assertJsonPath('data.0.subject.type', 'booking')->assertJsonPath('data.0.subject.id', null);
    $this->getJson($this->path.'?event=booking.created')->assertJsonPath('data.0.actor', null)
        ->assertJsonPath('data.0.new_values.source', 'villa_web')->assertDontSee('guest@example.org')->assertDontSee('Guest Hidden');
    $this->postJson('/api/erp/bookings', ['check_in' => '2025-02-01', 'check_out' => '2025-02-02'] + $body)->assertCreated();
    $this->getJson($this->path.'?event=booking.created&actor_id='.$this->owner->ulid)->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.new_values.source', 'erp_manual');

    foreach ([$local, $foreign] as $unit) {
        Booking::factory()->for($unit)->create(['expires_at' => now()->subHour()]);
    }
    expect(CancelExpiredPendingBookings::run())->toBe(2);
    foreach ([$this->one, $otherLocation] as $location) {
        $this->assertDatabaseHas('activity_logs', ['event' => 'booking.expired', 'user_id' => null, 'tenant_id' => $location->tenant_id, 'property_id' => $location->id]);
    }
    $this->getJson($this->path.'?event=booking.expired')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.actor', null);
});

it('keeps role and assignment snapshots after later changes and rolls back audit records with the change', function () {
    SeedDefaultRoles::run($this->tenant);
    Sanctum::actingAs($this->owner);
    $member = TenantMember::factory()->for($this->tenant)->create();
    $role = $this->postJson('/api/erp/roles', ['name' => 'Auditor', 'description' => 'private-notes', 'permissions' => ['properties.view']])->assertCreated()->json('data.id');
    $this->patchJson('/api/erp/roles/'.$role, ['permissions' => ['activity-logs.view']])->assertOk();
    $this->getJson($this->path.'?event=role.updated')->assertJsonPath('data.0.subject.id', $role)
        ->assertJsonPath('data.0.old_values.permissions', ['properties.view'])->assertJsonPath('data.0.new_values.permissions', ['activity-logs.view']);
    $this->deleteJson('/api/erp/roles/'.$role)->assertNoContent();
    $this->getJson($this->path.'?event=role.created')->assertJsonPath('data.0.subject.id', $role)
        ->assertJsonPath('data.0.new_values.name', 'Auditor')->assertDontSee('private-notes');
    $url = '/api/erp/staff/'.$member->ulid.'/properties';
    $this->putJson($url, ['property_access' => 'selected', 'property_ids' => [$this->one->ulid]])->assertOk();
    DB::beginTransaction();
    try {
        $this->putJson($url, ['property_access' => 'all'])->assertOk();
        $this->getJson($this->path.'?event=staff.properties_updated')->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.old_values.property_ids', [$this->one->ulid])->assertJsonPath('data.0.new_values.property_access', 'all');
    } finally {
        DB::rollBack();
    }
    $this->getJson($this->path.'?event=staff.properties_updated')->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.subject.id', $member->ulid)->assertJsonPath('data.0.new_values.property_ids', [$this->one->ulid]);
});

it('reads history with a bounded query count and preserves deleted locations for owners', function () {
    Sanctum::actingAs($this->owner);
    ActivityLog::factory()->count(25)->for($this->tenant)->for($this->one)->create();
    $this->deleteJson('/api/erp/properties/'.$this->one->ulid)->assertNoContent();
    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->getJson($this->path.'?property_id='.$this->one->ulid.'&per_page=30')->assertOk()
        ->assertJsonPath('meta.total', 26)->assertJsonPath('data.0.event', 'property.deleted')
        ->assertJsonPath('data.0.property_id', $this->one->ulid);
    expect(count(DB::getQueryLog()))->toBeLessThan(15);
    DB::disableQueryLog();
});

it('records the platform administrator as actor on tenant updates without retaining contact data', function () {
    $admin = User::factory()->create(['is_super_admin' => true]);
    Sanctum::actingAs($admin);
    $url = '/api/admin/tenants/'.$this->tenant->ulid;
    $this->patchJson($url, ['name' => 'New business', 'email' => 'secret@example.org'])->assertOk();
    $this->postJson($url.'/suspend')->assertOk();
    $this->getJson($this->adminPath.'?event=tenant.suspended')->assertJsonPath('data.0.old_values.status', 'active')
        ->assertJsonPath('data.0.new_values.status', 'suspended')->assertJsonPath('data.0.actor.id', $admin->ulid);
    $this->postJson($url.'/reactivate')->assertOk();
    Sanctum::actingAs($this->owner);
    $this->getJson($this->path.'?event=tenant.updated')->assertJsonPath('data.0.subject.id', $this->tenant->ulid)
        ->assertJsonPath('data.0.old_values.name', $this->tenant->name)->assertJsonPath('data.0.new_values.name', 'New business')
        ->assertJsonPath('data.0.actor.id', $admin->ulid)->assertDontSee('secret@example.org');
});
