<?php

use App\Actions\Tenancy\SeedDefaultRoles;
use App\Models\Booking;
use App\Models\Property;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['timezone' => 'Asia/Jakarta']);
    $this->other = Tenant::factory()->create();
    $this->owner = User::factory()->create();
    $this->ownerMember = addWorkspaceMember($this->owner, $this->tenant, 'owner');
    $this->staff = User::factory()->create();
    $this->member = TenantMember::factory()->for($this->tenant)->for($this->staff)->create();
    SeedDefaultRoles::run($this->tenant);
    $this->withHeader('X-Tenant', $this->tenant->slug);
    Sanctum::actingAs($this->owner);
    $this->path = '/api/erp/properties';
    $this->assignment = '/api/erp/staff/'.$this->member->ulid.'/properties';
    $this->profile = ['name' => 'Villa Ubud', 'code' => 'UBD', 'slug' => 'villa-ubud', 'type' => 'villa'];
});

function grantPropertyRole(array $permissions): void
{
    $id = test()->postJson('/api/erp/roles', ['name' => 'Location staff', 'permissions' => $permissions])->assertCreated()->json('data.id');
    test()->putJson('/api/erp/staff/'.test()->member->ulid.'/roles', ['role_ids' => [$id]])->assertOk();
}

function selectedLocations(string ...$ids): array
{
    return ['property_access' => 'selected', 'property_ids' => $ids];
}

it('creates, edits, searches and archives tenant properties with scoped audit records', function () {
    $id = $this->postJson($this->path, $this->profile)->assertCreated()->assertJsonMissingPath('data.tenant_id')
        ->assertJsonPath('data.timezone', 'Asia/Jakarta')->assertJsonPath('data.status', 'draft')->json('data.id');
    expect(Str::isUlid($id))->toBeTrue();
    $url = $this->path.'/'.$id;
    $this->postJson($this->path, $this->profile)->assertJsonValidationErrors(['code', 'slug']);
    $this->patchJson($url, ['status' => 'active', 'check_in_time' => '14:30', 'timezone' => 'Asia/Makassar', 'settings' => ['wifi' => true]])->assertOk()
        ->assertJsonPath('data.settings.wifi', true)->assertJsonPath('data.check_in_time', '14:30');
    $this->getJson($url)->assertJsonPath('data.timezone', 'Asia/Makassar');
    $this->getJson($this->path.'?type=villa&status=active&search=ubd')->assertJsonPath('meta.total', 1);
    $this->putJson($this->assignment, selectedLocations($id))->assertOk();
    $this->deleteJson($url)->assertNoContent();
    $this->getJson($url)->assertNotFound();
    $this->assertSoftDeleted('properties', ['ulid' => $id]);
    $this->assertDatabaseCount('property_members', 0);
    $this->putJson($this->assignment, selectedLocations($id))->assertNotFound();
    $key = Property::withoutGlobalScopes()->where('ulid', $id)->value('id');
    foreach (['property.created', 'property.updated', 'property.deleted'] as $event) {
        $this->assertDatabaseHas('activity_logs', ['event' => $event, 'tenant_id' => $this->tenant->id, 'property_id' => $key, 'user_id' => $this->owner->id]);
    }
});

it('validates profiles and protects tenant identities even for administrators', function () {
    Sanctum::actingAs(User::factory()->create(['is_super_admin' => true]));
    $foreign = Property::factory()->for($this->other)->create($this->profile);
    $this->getJson($this->path.'/'.$foreign->ulid)->assertNotFound();
    $this->patchJson($this->path.'/'.$foreign->ulid, ['name' => 'Bad'])->assertNotFound();
    $this->deleteJson($this->path.'/'.$foreign->ulid)->assertNotFound();
    $this->postJson($this->path, ['tenant_id' => $this->other->id] + $this->profile)->assertUnprocessable();
    $invalid = ['type' => 'island', 'slug' => 'not valid', 'latitude' => 91, 'longitude' => 181, 'timezone' => 'Bad/Zone', 'status' => 'hidden', 'check_in_time' => '25:00'];
    $this->postJson($this->path, $invalid + $this->profile)->assertJsonValidationErrors(array_keys($invalid));
    $this->postJson($this->path, $this->profile)->assertCreated();
});

it('restricts lookup, edits, search counts and pagination to the current assignments', function () {
    grantPropertyRole(['properties.view', 'properties.update', 'properties.delete', 'properties.create']);
    $one = Property::factory()->for($this->tenant)->create(['name' => 'Ubud']);
    $two = Property::factory()->for($this->tenant)->create(['name' => 'Canggu', 'slug' => 'canggu']);
    Sanctum::actingAs($this->staff);
    $this->getJson($this->path)->assertJsonPath('meta.total', 0);
    $this->postJson($this->path, $this->profile)->assertForbidden();
    Sanctum::actingAs($this->owner);
    $this->putJson($this->assignment, selectedLocations($one->ulid))->assertJsonPath('data.property_ids', [$one->ulid]);
    Sanctum::actingAs($this->staff);
    $this->getJson($this->path.'?per_page=1')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $one->ulid);
    $this->getJson($this->path.'?search=canggu')->assertJsonPath('meta.total', 0);
    $this->getJson($this->path.'/'.$two->ulid)->assertNotFound();
    $this->patchJson($this->path.'/'.$two->ulid, ['name' => 'Bad'])->assertNotFound();
    $this->deleteJson($this->path.'/'.$two->ulid)->assertNotFound();
    $this->patchJson($this->path.'/'.$one->ulid, ['name' => 'Updated'])->assertOk();
    Sanctum::actingAs($this->owner);
    $this->putJson($this->assignment, ['property_access' => 'all'])->assertJsonPath('data.property_ids', null);
    $this->assertDatabaseCount('property_members', 0);
    $new = Property::factory()->for($this->tenant)->create();
    Sanctum::actingAs($this->staff);
    $this->getJson($this->path.'/'.$new->ulid)->assertOk();
    Sanctum::actingAs($this->owner);
    $this->putJson($this->assignment, selectedLocations())->assertOk();
    Sanctum::actingAs($this->staff);
    $this->getJson($this->path)->assertJsonPath('meta.total', 0);
});

it('rejects invalid or cross-tenant assignments atomically and protects owners and inactive staff', function () {
    $local = Property::factory()->for($this->tenant)->create();
    $foreign = Property::factory()->for($this->other)->create();
    $this->putJson($this->assignment, selectedLocations($local->ulid))->assertOk();
    $this->putJson($this->assignment, selectedLocations($foreign->ulid))->assertNotFound();
    $this->putJson($this->assignment, selectedLocations($local->ulid, $local->ulid))->assertUnprocessable();
    $this->putJson($this->assignment, ['property_access' => 'all', 'property_ids' => [$local->ulid]])->assertUnprocessable();
    $this->putJson($this->assignment, ['is_owner' => true] + selectedLocations())->assertUnprocessable();
    $this->getJson($this->assignment)->assertJsonPath('data.property_ids', [$local->ulid]);
    foreach ([$this->ownerMember, TenantMember::factory()->for($this->other)->create(), TenantMember::factory()->for($this->tenant)->create(['status' => 'suspended'])] as $member) {
        $this->putJson('/api/erp/staff/'.$member->ulid.'/properties', selectedLocations())->assertNotFound();
    }
    Sanctum::actingAs($this->staff);
    $this->getJson($this->path)->assertForbidden();
    $this->putJson($this->assignment, ['property_access' => 'all'])->assertForbidden();
});

it('limits delegated staff assignments to the current and requested scope', function () {
    grantPropertyRole(['staff.view', 'staff.update']);
    $one = Property::factory()->for($this->tenant)->create();
    $two = Property::factory()->for($this->tenant)->create();
    $target = TenantMember::factory()->for($this->tenant)->create();
    $url = '/api/erp/staff/'.$target->ulid.'/properties';
    $this->putJson($this->assignment, selectedLocations($one->ulid))->assertOk();
    Sanctum::actingAs($this->staff);
    $this->putJson($this->assignment, selectedLocations())->assertForbidden();
    $this->putJson($url, ['property_access' => 'all'])->assertForbidden();
    $this->putJson($url, selectedLocations($two->ulid))->assertNotFound();
    $this->putJson($url, selectedLocations($one->ulid))->assertOk();
    Sanctum::actingAs($this->owner);
    $this->putJson($url, selectedLocations($two->ulid))->assertOk();
    Sanctum::actingAs($this->staff);
    $this->getJson($url)->assertNotFound();
    $this->putJson($url, selectedLocations())->assertForbidden();
});

it('scopes units, booking details, filters, creation and every status change to assigned properties', function () {
    grantPropertyRole(['units.view', 'units.update', 'bookings.view', 'bookings.create', 'bookings.update', 'bookings.check-in', 'bookings.cancel']);
    $one = Property::factory()->for($this->tenant)->create();
    $two = Property::factory()->for($this->tenant)->create();
    $local = Unit::factory()->for($this->tenant)->for($one)->create();
    $hidden = Unit::factory()->for($this->tenant)->for($two)->create();
    $unmapped = Unit::factory()->for($this->tenant)->create();
    $booking = Booking::factory()->for($local)->create();
    $outside = Booking::factory()->for($hidden)->create();
    Booking::factory()->for($unmapped)->create();
    $this->putJson($this->assignment, selectedLocations($one->ulid))->assertOk();
    Sanctum::actingAs($this->staff);
    $this->getJson('/api/erp/units')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.property_id', $one->ulid);
    $this->putJson('/api/erp/units/'.$unmapped->id.'/property', ['property_id' => $one->ulid])->assertForbidden();
    $path = '/api/erp/bookings';
    $this->getJson($path)->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.property_id', $one->ulid);
    foreach ([$path, '/api/erp/units'] as $endpoint) {
        $this->getJson($endpoint.'?filter[property_id]='.$one->ulid)->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson($endpoint.'?filter[property_id]='.$two->ulid)->assertOk()->assertJsonPath('meta.total', 0);
    }
    $this->getJson($path.'?filter[unit_id]='.$hidden->id)->assertJsonPath('meta.total', 0);
    $this->getJson($path.'/'.$booking->id)->assertOk()->assertJsonPath('data.property_id', $one->ulid);
    $this->getJson($path.'/'.$outside->id)->assertNotFound();
    foreach (['confirm', 'check-in', 'complete', 'cancel'] as $action) {
        $this->postJson($path.'/'.$outside->id.'/'.$action)->assertNotFound();
    }
    $this->postJson($path.'/'.$booking->id.'/confirm')->assertOk()->assertJsonPath('data.status', 'confirmed');
    $data = ['guest_name' => 'Guest', 'guests' => 1, 'guest_email' => 'guest@example.org', 'guest_phone' => '+6281234567890', 'check_in' => '2025-01-01', 'check_out' => '2025-01-03'];
    foreach ([$hidden, $unmapped] as $unit) {
        $this->postJson($path, ['unit_id' => $unit->id] + $data)->assertJsonValidationErrors('unit_id');
    }
    $this->postJson($path, ['unit_id' => $local->id] + $data)->assertCreated()->assertJsonPath('data.property_id', $one->ulid);
    Sanctum::actingAs($this->owner);
    $this->putJson($this->assignment, selectedLocations())->assertOk();
    Sanctum::actingAs($this->staff);
    $this->getJson($path)->assertJsonPath('meta.total', 0);
    $this->getJson('/api/erp/units')->assertJsonPath('meta.total', 0);
    $this->postJson($path.'/'.$booking->id.'/cancel')->assertNotFound();
});

it('links unassigned units only once and guards their history from removal or reassignment', function () {
    $unit = Unit::factory()->for($this->tenant)->create();
    $local = Property::factory()->for($this->tenant)->create();
    $other = Property::factory()->for($this->tenant)->create();
    $foreign = Property::factory()->for($this->other)->create();
    $path = '/api/erp/units/'.$unit->id.'/property';
    $this->putJson($path, ['property_id' => $foreign->ulid])->assertNotFound();
    $this->putJson($path, ['property_id' => $local->ulid])->assertOk()->assertJsonPath('data.property_id', $local->ulid);
    $this->putJson($path, ['property_id' => $local->ulid])->assertOk();
    $this->putJson($path, ['property_id' => $other->ulid])->assertConflict();
    $this->deleteJson($this->path.'/'.$local->ulid)->assertConflict();
    $this->assertDatabaseHas('units', ['id' => $unit->id, 'property_id' => $local->id]);
});

it('enforces the tenant of the property at database level', function () {
    $foreign = Property::factory()->for($this->other)->create();
    Unit::factory()->for($this->tenant)->for($foreign)->create();
})->throws(QueryException::class);

it('uses the property local date for public check-in around midnight', function () {
    $this->travelTo('2026-12-01 16:30:00');
    $data = ['guest_name' => 'Guest', 'guests' => 1, 'guest_email' => 'guest@example.org', 'guest_phone' => '+6281234567890', 'check_in' => '2026-12-01', 'check_out' => '2026-12-03'];
    foreach (['Asia/Jakarta' => 201, 'Asia/Makassar' => 422] as $zone => $expected) {
        $location = Property::factory()->for($this->tenant)->create(['timezone' => $zone, 'status' => 'active']);
        $unit = Unit::factory()->for($this->tenant)->for($location)->create();
        $this->postJson('/api/public/bookings', ['unit_id' => $unit->id] + $data)->assertStatus($expected);
    }
});
