<?php

use App\Actions\Tenancy\SeedDefaultRoles;
use App\Models\Booking;
use App\Models\Property;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->other = Tenant::factory()->create();
    $this->owner = User::factory()->create();
    addWorkspaceMember($this->owner, $this->tenant, 'owner');
    $this->staff = User::factory()->create();
    $this->member = TenantMember::factory()->for($this->tenant)->for($this->staff)->create();
    SeedDefaultRoles::run($this->tenant);
    $this->ubud = Property::factory()->for($this->tenant)->create(['name' => 'Ubud']);
    $this->canggu = Property::factory()->for($this->tenant)->create(['name' => 'Canggu', 'slug' => 'canggu', 'code' => 'CGU']);
    $this->withHeader('X-Tenant', $this->tenant->slug);
    Sanctum::actingAs($this->owner);
    $this->path = '/api/erp/units';
    $this->profile = ['name' => 'Kamar Taman', 'slug' => 'kamar-taman', 'base_price' => 750000];
});

function grantUnitRole(array $permissions, Property ...$properties): void
{
    $id = test()->postJson('/api/erp/roles', ['name' => 'Unit staff', 'permissions' => $permissions])->assertCreated()->json('data.id');
    test()->putJson('/api/erp/staff/'.test()->member->ulid.'/roles', ['role_ids' => [$id]])->assertOk();
    test()->putJson('/api/erp/staff/'.test()->member->ulid.'/properties', [
        'property_access' => 'selected', 'property_ids' => array_map(fn (Property $property) => $property->ulid, $properties),
    ])->assertOk();
    Sanctum::actingAs(test()->staff);
}

it('creates, edits and deletes units with audit records', function () {
    $id = $this->postJson($this->path, $this->profile + ['property_id' => $this->ubud->ulid, 'amenities' => ['wifi', 'kolam'], 'is_published' => false])
        ->assertCreated()->assertJsonMissingPath('data.tenant_id')->assertJsonPath('data.property_id', $this->ubud->ulid)
        ->assertJsonPath('data.max_guests', 2)->assertJsonPath('data.is_published', false)->assertJsonPath('data.amenities.1', 'kolam')->json('data.id');
    $this->postJson($this->path, $this->profile)->assertJsonValidationErrors(['slug']);
    $loose = $this->postJson($this->path, ['name' => 'Kamar Lepas', 'slug' => 'kamar-lepas', 'base_price' => 0])
        ->assertCreated()->assertJsonPath('data.property_id', null)->assertJsonPath('data.is_published', true)->json('data.id');

    $this->patchJson($this->path.'/'.$id, ['base_price' => 900000, 'max_guests' => 4, 'name' => 'Kamar Kebun'])->assertOk()
        ->assertJsonPath('data.base_price', 900000)->assertJsonPath('data.max_guests', 4)->assertJsonPath('data.slug', 'kamar-taman');
    $this->patchJson($this->path.'/'.$id, ['slug' => 'kamar-lepas'])->assertJsonValidationErrors(['slug']);
    $this->patchJson($this->path.'/'.$id, ['slug' => 'kamar-taman'])->assertOk();
    $this->patchJson($this->path.'/'.$id, [])->assertJsonValidationErrors(['unit']);

    $this->deleteJson($this->path.'/'.$loose)->assertNoContent();
    $this->assertDatabaseMissing('units', ['id' => $loose]);
    foreach (['unit.created' => $this->ubud->id, 'unit.updated' => $this->ubud->id, 'unit.deleted' => null] as $event => $property) {
        $this->assertDatabaseHas('activity_logs', ['event' => $event, 'tenant_id' => $this->tenant->id, 'property_id' => $property, 'user_id' => $this->owner->id]);
    }
    $this->getJson('/api/erp/activity-logs?event=unit.updated')->assertJsonPath('data.0.old_values.name', 'Kamar Taman')
        ->assertJsonPath('data.0.new_values.name', 'Kamar Kebun')->assertJsonPath('data.0.metadata.fields', ['name', 'base_price', 'max_guests']);
});

it('rejects invalid values and fields the server controls', function () {
    $invalid = ['slug' => 'Not Valid', 'base_price' => -1, 'max_guests' => 0, 'amenities' => ['wifi', 'wifi'], 'is_published' => 'maybe', 'property_id' => 'x'];
    $this->postJson($this->path, $invalid + $this->profile)->assertJsonValidationErrors(['slug', 'base_price', 'max_guests', 'amenities.1', 'is_published', 'property_id']);
    $this->postJson($this->path, ['tenant_id' => $this->other->id] + $this->profile)->assertJsonValidationErrors(['tenant_id']);
    $unit = Unit::factory()->for($this->tenant)->create();
    $this->patchJson($this->path.'/'.$unit->id, ['property_id' => $this->ubud->ulid])->assertJsonValidationErrors(['property_id']);
    $this->deleteJson($this->path.'/'.$unit->id, ['force' => true])->assertJsonValidationErrors(['force']);
    $this->assertDatabaseHas('units', ['id' => $unit->id, 'property_id' => null]);
});

it('keeps units and properties of another tenant out of reach', function () {
    $foreignProperty = Property::factory()->for($this->other)->create();
    $foreignUnit = Unit::factory()->for($this->other)->create(['slug' => 'kamar-taman']);
    Sanctum::actingAs(User::factory()->create(['is_super_admin' => true, 'email_verified_at' => now()]));

    $this->postJson($this->path, $this->profile + ['property_id' => $foreignProperty->ulid])->assertJsonValidationErrors(['property_id']);
    $this->patchJson($this->path.'/'.$foreignUnit->id, ['name' => 'Bad'])->assertNotFound();
    $this->deleteJson($this->path.'/'.$foreignUnit->id)->assertNotFound();
    // The same slug in another tenant does not block this one.
    $this->postJson($this->path, $this->profile)->assertCreated();
    expect($foreignUnit->fresh()->name)->not->toBe('Bad');
});

it('limits staff to their permissions and assigned properties', function () {
    $elsewhere = Unit::factory()->for($this->tenant)->for($this->canggu)->create();
    $unlinked = Unit::factory()->for($this->tenant)->create();
    grantUnitRole(['units.view', 'units.create', 'units.update'], $this->ubud);

    $this->postJson($this->path, $this->profile)->assertJsonValidationErrors(['property_id']);
    $this->postJson($this->path, $this->profile + ['property_id' => $this->canggu->ulid])->assertJsonValidationErrors(['property_id']);
    $id = $this->postJson($this->path, $this->profile + ['property_id' => $this->ubud->ulid])->assertCreated()->json('data.id');
    $this->patchJson($this->path.'/'.$id, ['is_published' => false])->assertOk()->assertJsonPath('data.is_published', false);
    $this->patchJson($this->path.'/'.$elsewhere->id, ['name' => 'Bad'])->assertNotFound();
    $this->patchJson($this->path.'/'.$unlinked->id, ['name' => 'Bad'])->assertNotFound();
    $this->deleteJson($this->path.'/'.$id)->assertForbidden();
    $this->assertDatabaseHas('units', ['id' => $id]);
});

it('requires the matching permission for each action', function () {
    $unit = Unit::factory()->for($this->tenant)->for($this->ubud)->create();
    grantUnitRole(['units.view'], $this->ubud);

    $this->postJson($this->path, $this->profile + ['property_id' => $this->ubud->ulid])->assertForbidden();
    $this->patchJson($this->path.'/'.$unit->id, ['name' => 'Bad'])->assertForbidden();
    $this->deleteJson($this->path.'/'.$unit->id)->assertForbidden();
});

it('refuses to delete a unit that has bookings', function () {
    $unit = Unit::factory()->for($this->tenant)->for($this->ubud)->create();
    Booking::factory()->for($unit)->create();

    $this->deleteJson($this->path.'/'.$unit->id)->assertConflict();
    $this->assertDatabaseHas('units', ['id' => $unit->id]);
    $this->patchJson($this->path.'/'.$unit->id, ['is_published' => false])->assertOk();
});
