<?php

use App\Models\ActivityLog;
use App\Models\Amenity;
use App\Models\Media;
use App\Models\Property;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Support\AmenityCatalog;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    PermissionCatalog::seed();
    $this->property = Property::factory()->for($this->tenant)->create(['slug' => 'ubud', 'status' => 'active']);
    $this->unit = Unit::factory()->for($this->tenant)->create(['slug' => 'suite-taman', 'property_id' => $this->property->id]);
    $this->owner = User::factory()->create();
    addWorkspaceMember($this->owner, $this->tenant, 'owner');
    $this->withHeader('X-Tenant', $this->tenant->slug);
    Sanctum::actingAs($this->owner);
});

function amenityId(string $key): string
{
    return Amenity::withoutGlobalScope(TenantScope::class)->where('key', $key)->sole()->ulid;
}

function addAmenity(string $name, string $level = 'unit', array $extra = []): TestResponse
{
    return test()->postJson('/api/erp/amenities', ['level' => $level, 'name_id' => $name, ...$extra]);
}

function equipUnit(array $body, ?Unit $unit = null): TestResponse
{
    return test()->patchJson('/api/erp/units/'.($unit ?? test()->unit)->id, $body);
}

function equipProperty(array $amenities, ?Property $property = null): TestResponse
{
    return test()->putJson('/api/erp/properties/'.($property ?? test()->property)->ulid.'/amenities', ['amenities' => $amenities]);
}

function amenityLogs(): array
{
    return ActivityLog::withoutGlobalScope(TenantScope::class)->orderBy('id')->get()->map(fn ($log) => [$log->event, $log->old_values, $log->new_values, $log->metadata['fields'] ?? null])->all();
}

it('has a standard list that can be brought up to date', function () {
    $rows = fn () => DB::table('amenities')->orderBy('id')->get(['id', 'ulid', 'key', 'level', 'name_id', 'name_en'])->all();
    $before = $rows();
    expect($before)->toHaveCount(25)->and(DB::table('amenities')->whereNotNull('tenant_id')->orWhereNull('name_en')->count())->toBe(0);
    foreach (['property', 'unit'] as $level) {
        $names = array_map(fn ($row) => AmenityCatalog::plain($row->name_id), array_filter($before, fn ($row) => $row->level === $level));
        expect(array_unique($names))->toHaveCount(count($names));
    }

    DB::table('amenities')->where('key', 'wifi')->update(['name_id' => 'Internet']);
    DB::table('amenities')->where('key', 'yoga')->delete();
    AmenityCatalog::seed();
    $after = $rows();
    expect(array_column($after, 'name_id', 'key'))->toEqual(array_column($before, 'name_id', 'key'))
        ->and(collect($after)->firstWhere('key', 'wifi')->ulid)->toBe(collect($before)->firstWhere('key', 'wifi')->ulid);
});

it('lists the standard amenities and those of the villa', function () {
    addAmenity('Bale bengong', extra: ['name_en' => 'Gazebo'])->assertCreated()->assertJsonPath('data.key', null)->assertJsonPath('data.is_standard', false);
    app('auth')->forgetGuards();
    $other = Tenant::factory()->create();
    Amenity::forceCreate(['tenant_id' => $other->id, 'level' => 'unit', 'name_id' => 'Rahasia']);
    Sanctum::actingAs($this->owner);

    $list = $this->getJson('/api/erp/amenities')->assertOk()->assertJsonCount(26, 'data');
    expect($list->json('data.11'))->toBe(['id' => amenityId('wifi'), 'level' => 'unit', 'key' => 'wifi', 'name' => ['id' => 'Wi-Fi', 'en' => 'Wi-Fi'], 'is_standard' => true])
        ->and($list->json('data.25.name'))->toBe(['id' => 'Bale bengong', 'en' => 'Gazebo'])
        ->and($list->getContent())->not->toContain('Rahasia');
});

it('refuses an amenity that already exists under another spelling', function (string $name, string $level) {
    addAmenity('Bale bengong')->assertCreated();
    addAmenity($name, $level)->assertJsonValidationErrors(['name_id']);
})->with([['wifi', 'unit'], ['WI FI', 'unit'], ['air conditioning', 'unit'], ['private_pool', 'unit'], ['bale-bengong', 'unit'], ['Kolam Renang Bersama', 'property'], ['!!!', 'unit'], [str_repeat('a', 51), 'unit']]);

it('lets the same name exist for the property and for units', function () {
    addAmenity('Kolam renang bersama')->assertCreated();
    addAmenity('Taman', 'property')->assertCreated();
    addAmenity('Taman', 'garage')->assertJsonValidationErrors(['level']);
    $this->postJson('/api/erp/amenities', ['level' => 'unit', 'name_id' => 'Sepeda', 'key' => 'bicycle'])->assertJsonValidationErrors(['key']);
});

it('changes and removes only amenities of its own', function () {
    $id = addAmenity('Bale bengong')->json('data.id');
    equipUnit(['amenity_ids' => [$id, amenityId('ac')]])->assertOk();
    $url = '/api/erp/amenities/'.$id;
    $this->patchJson($url, ['name_id' => 'Wi-Fi'])->assertJsonValidationErrors(['name_id']);
    $this->patchJson($url, [])->assertJsonValidationErrors(['amenity']);
    $this->patchJson($url, ['level' => 'property'])->assertJsonValidationErrors(['level']);
    $this->patchJson($url, ['name_id' => 'Bale Bengong', 'name_en' => 'Gazebo'])->assertOk()->assertJsonPath('data.name', ['id' => 'Bale Bengong', 'en' => 'Gazebo']);
    $this->patchJson($url, ['name_en' => 'Gazebo'])->assertOk();
    foreach (['patchJson', 'deleteJson'] as $method) {
        $this->{$method}('/api/erp/amenities/'.amenityId('ac'), $method === 'patchJson' ? ['name_id' => 'Kipas'] : [])->assertNotFound();
    }

    $this->deleteJson($url)->assertNoContent();
    $this->getJson('/api/erp/units')->assertJsonPath('data.0.amenities', ['AC']);
    expect(amenityLogs())->toEqual([
        ['amenity.created', null, ['name' => 'Bale bengong'], null],
        ['unit.updated', null, null, ['amenities']],
        ['amenity.updated', ['name' => 'Bale bengong'], ['name' => 'Bale Bengong'], null],
        ['amenity.deleted', ['name' => 'Bale Bengong'], null, null],
    ]);
});

it('sets the amenities of a unit by id', function () {
    $own = addAmenity('Bale bengong')->json('data.id');
    equipUnit(['amenity_ids' => [$own, amenityId('breakfast'), amenityId('wifi')]])->assertOk()
        ->assertJsonPath('data.amenities', ['Wi-Fi', 'Sarapan', 'Bale bengong'])
        ->assertJsonPath('data.amenity_list.0', ['id' => amenityId('wifi'), 'key' => 'wifi', 'name' => ['id' => 'Wi-Fi', 'en' => 'Wi-Fi']])
        ->assertJsonPath('data.amenity_list.2', ['id' => $own, 'key' => null, 'name' => ['id' => 'Bale bengong', 'en' => null]]);
    $logs = count(amenityLogs());
    equipUnit(['amenity_ids' => [amenityId('wifi'), $own, amenityId('breakfast')]])->assertOk();
    equipUnit(['base_price' => $this->unit->base_price])->assertOk()->assertJsonCount(3, 'data.amenities');
    expect(amenityLogs())->toHaveCount($logs);

    $foreign = Amenity::forceCreate(['tenant_id' => Tenant::factory()->create()->id, 'level' => 'unit', 'name_id' => 'Rahasia'])->ulid;
    foreach ([[$foreign], [amenityId('shared_pool')], ['x'], [amenityId('ac'), amenityId('ac')]] as $ids) {
        expect(equipUnit(['amenity_ids' => $ids])->assertUnprocessable()->json('errors'))->toHaveCount(count($ids));
    }
    equipUnit(['amenity_ids' => [amenityId('ac')], 'amenities' => ['wifi']])->assertJsonValidationErrors(['amenity_ids']);
    equipUnit(['amenity_ids' => []])->assertOk()->assertJsonPath('data.amenities', []);
    $this->postJson('/api/erp/units', ['name' => 'Baru', 'slug' => 'baru', 'base_price' => 1, 'amenity_ids' => [amenityId('ac')]])->assertCreated()->assertJsonPath('data.amenities', ['AC']);
    expect(amenityLogs()[$logs + 1][3])->toBe(['name', 'slug', 'base_price', 'amenities']);
});

it('still takes the names that the console sends now', function () {
    equipUnit(['amenities' => ['wifi', 'Air Conditioning', 'Bale bengong', 'bale bengong', '-']])->assertOk()->assertJsonPath('data.amenities', ['Wi-Fi', 'AC', 'Bale bengong']);
    // Sending back what it received changes nothing.
    equipUnit(['amenities' => ['Wi-Fi', 'AC', 'Bale bengong']])->assertOk()->assertJsonPath('data.amenities', ['Wi-Fi', 'AC', 'Bale bengong']);
    expect(Amenity::withoutGlobalScope(TenantScope::class)->where('tenant_id', $this->tenant->id)->count())->toBe(1);
    // Another villa gets its own.
    $other = Tenant::factory()->create();
    expect(AmenityCatalog::fromNames($other->id, ['Bale bengong']))->not->toBe(AmenityCatalog::fromNames($this->tenant->id, ['Bale bengong']));
    equipUnit(['amenities' => null])->assertOk()->assertJsonPath('data.amenities', []);
});

it('sets the shared amenities of a property', function () {
    $massage = addAmenity('Pijat', 'property')->json('data.id');
    equipProperty([['id' => amenityId('car_parking')], ['id' => $massage], ['id' => amenityId('shared_pool'), 'show_on_home' => true]])->assertOk()->assertJsonPath('data.amenity_list', [
        ['id' => amenityId('shared_pool'), 'key' => 'shared_pool', 'name' => ['id' => 'Kolam renang bersama', 'en' => 'Shared pool'], 'show_on_home' => true],
        ['id' => amenityId('car_parking'), 'key' => 'car_parking', 'name' => ['id' => 'Parkir mobil', 'en' => 'Car parking'], 'show_on_home' => false],
        ['id' => $massage, 'key' => null, 'name' => ['id' => 'Pijat', 'en' => null], 'show_on_home' => false],
    ]);
    $logs = fn () => array_values(array_filter(amenityLogs(), fn (array $log) => $log[0] === 'property.updated'));
    equipProperty([['id' => amenityId('shared_pool'), 'show_on_home' => true], ['id' => amenityId('car_parking'), 'show_on_home' => false], ['id' => $massage]])->assertOk();
    expect($logs())->toHaveCount(1)->and($logs()[0][3])->toBe(['amenities']);
    equipProperty([['id' => amenityId('shared_pool')]])->assertOk()->assertJsonPath('data.amenity_list.0.show_on_home', false);
    expect($logs())->toHaveCount(2);
    $this->getJson('/api/erp/properties/'.$this->property->ulid)->assertJsonCount(1, 'data.amenity_list');
    $this->getJson('/api/erp/properties')->assertJsonCount(1, 'data.0.amenity_list');

    equipProperty([['id' => amenityId('wifi')]])->assertJsonValidationErrors(['amenities']);
    equipProperty([['id' => amenityId('spa'), 'price' => 100]])->assertJsonValidationErrors(['amenities.0']);
    equipProperty([['id' => amenityId('spa'), 'show_on_home' => 'maybe']])->assertJsonValidationErrors(['amenities.0.show_on_home']);
    $this->putJson('/api/erp/properties/'.$this->property->ulid.'/amenities', [])->assertJsonValidationErrors(['amenities']);
    equipProperty([])->assertOk()->assertJsonPath('data.amenity_list', []);
});

it('shows guests names in both languages without internal ids', function () {
    Storage::fake(Media::DISK);
    Storage::fake(Media::PUBLIC_DISK);
    equipUnit(['amenity_ids' => [amenityId('ac')]])->assertOk();
    equipProperty([['id' => amenityId('shared_pool'), 'show_on_home' => true]])->assertOk();
    $photo = $this->post('/api/erp/media', ['file' => UploadedFile::fake()->image('sawah.jpg', 600, 400), 'alt_id' => 'Sawah'], ['Accept' => 'application/json'])->json('data.id');
    $website = $this->getJson('/api/erp/website')->json('data');
    // Only the amenities section asks for the property here.
    foreach ($website['draft']['pages'][0]['sections'] as $i => $section) {
        $website['draft']['pages'][0]['sections'][$i]['visible'] = in_array($section['type'], ['hero', 'amenities'], true);
    }
    data_set($website['draft'], 'pages.0.sections.0.content.photo', $photo);
    $revision = $this->patchJson('/api/erp/website/draft', ['revision' => $website['revision'], 'content' => $website['draft']])->assertOk()->json('data.revision');
    $this->postJson('/api/erp/website/publish', ['revision' => $revision])->assertOk();

    app('auth')->forgetGuards();
    $unit = ['key' => 'ac', 'name' => ['id' => 'AC', 'en' => 'Air conditioning']];
    $shared = [['key' => 'shared_pool', 'name' => ['id' => 'Kolam renang bersama', 'en' => 'Shared pool'], 'show_on_home' => true]];
    $this->getJson('/api/public/units')->assertOk()->assertJsonPath('data.0.amenities', ['AC'])->assertJsonPath('data.0.amenity_list', [$unit]);
    $this->getJson('/api/public/units/suite-taman')->assertOk()->assertJsonPath('data.amenity_list', [$unit]);
    $this->getJson('/api/public/properties/ubud')->assertOk()->assertJsonPath('data.amenity_list', $shared);
    $this->getJson('/api/public/site/pages')->assertOk()->assertJsonPath('data.properties.0.amenity_list', $shared);
});

it('is for staff who manage units, and shared ones for those who manage the property', function () {
    $id = addAmenity('Bale bengong')->json('data.id');
    $away = Property::factory()->for($this->tenant)->create();
    $staff = User::factory()->create();
    $member = addWorkspaceMember($staff, $this->tenant);
    $grant = function (array $permissions, string $access = 'all') use ($staff, $member) {
        Sanctum::actingAs($this->owner);
        $role = $this->postJson('/api/erp/roles', ['name' => 'Peran '.count($permissions).$access, 'permissions' => $permissions])->assertCreated()->json('data.id');
        $this->putJson("/api/erp/staff/{$member->ulid}/roles", ['role_ids' => [$role]])->assertOk();
        $this->putJson("/api/erp/staff/{$member->ulid}/properties", $access === 'all' ? ['property_access' => 'all', 'property_ids' => []]
            : ['property_access' => 'selected', 'property_ids' => [$this->property->ulid]])->assertOk();
        Sanctum::actingAs($staff->fresh());
    };

    $grant([]);
    $this->getJson('/api/erp/amenities')->assertForbidden();
    $grant(['units.view']);
    $this->getJson('/api/erp/amenities')->assertOk();
    addAmenity('Sepeda')->assertForbidden();
    equipProperty([])->assertForbidden();
    $grant(['units.view', 'units.update'], 'selected');
    addAmenity('Sepeda')->assertCreated();
    equipUnit(['amenity_ids' => [$id]])->assertOk();
    // Other properties may use it too.
    $this->patchJson("/api/erp/amenities/{$id}", ['name_id' => 'Gazebo'])->assertForbidden();
    $this->deleteJson("/api/erp/amenities/{$id}")->assertForbidden();
    equipProperty([])->assertForbidden();
    $grant(['units.view', 'units.update', 'properties.update'], 'selected');
    equipProperty([['id' => amenityId('spa')]])->assertOk();
    equipProperty([['id' => amenityId('spa')]], $away)->assertNotFound();

    $other = Tenant::factory()->create();
    addWorkspaceMember($this->owner, $other, 'owner');
    Sanctum::actingAs($this->owner);
    $this->withHeader('X-Tenant', $other->slug);
    $this->patchJson("/api/erp/amenities/{$id}", ['name_id' => 'Gazebo'])->assertNotFound();
    $this->deleteJson("/api/erp/amenities/{$id}")->assertNotFound();
    equipProperty([])->assertNotFound();
});

it('has room for fifty amenities of its own', function () {
    foreach (range(1, 50) as $n) {
        Amenity::forceCreate(['tenant_id' => $this->tenant->id, 'level' => 'unit', 'name_id' => "Fasilitas {$n}"]);
    }
    addAmenity('Satu lagi')->assertConflict();
});
