<?php

use App\Actions\Tenancy\SeedDefaultRoles;
use App\Enums\MediaStatus;
use App\Http\Resources\MediaResource;
use App\Models\ActivityLog;
use App\Models\Media;
use App\Models\Property;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\User;
use App\Support\MediaStorage;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake(Media::DISK);
    Storage::fake(Media::PUBLIC_DISK);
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
    $this->unit = $this->postJson('/api/erp/units', ['name' => 'Kamar Taman', 'slug' => 'kamar-taman', 'base_price' => 500000, 'property_id' => $this->ubud->ulid])->assertCreated()->json('data.id');
    $this->away = $this->postJson('/api/erp/units', ['name' => 'Kamar Pantai', 'slug' => 'kamar-pantai', 'base_price' => 800000, 'property_id' => $this->canggu->ulid])->assertCreated()->json('data.id');
});

/**
 * A JPEG that a phone saved sideways, with the turn and a comment in its metadata.
 */
function sidewaysJpeg(int $width, int $height, int $orientation): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, imagecolorallocate($image, 30, 120, 80));
    ob_start();
    imagejpeg($image);
    $jpeg = ob_get_clean();
    $exif = "Exif\0\0II*\0".pack('V', 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, $orientation, 0).pack('V', 0);
    $comment = 'secret-place -8.5069,115.2625';

    return "\xFF\xD8".
        "\xFF\xE1".pack('n', strlen($exif) + 2).$exif.
        "\xFF\xFE".pack('n', strlen($comment) + 2).$comment.
        substr($jpeg, 2);
}

function photoFile(int $width = 1200, int $height = 800, string $name = 'kamar.png'): UploadedFile
{
    return UploadedFile::fake()->image($name, $width, $height);
}

/**
 * @param  array<string, mixed>  $fields
 */
function uploadPhoto(array $fields = [], ?UploadedFile $file = null): TestResponse
{
    return test()->post('/api/erp/media', ['file' => $file ?? photoFile(), 'alt_id' => 'Kamar tidur menghadap taman', ...$fields], ['Accept' => 'application/json']);
}

function grantPhotoRole(array $permissions, Property ...$properties): void
{
    $id = test()->postJson('/api/erp/roles', ['name' => 'Foto '.count($permissions), 'permissions' => $permissions])->assertCreated()->json('data.id');
    test()->putJson('/api/erp/staff/'.test()->member->ulid.'/roles', ['role_ids' => [$id]])->assertOk();
    test()->putJson('/api/erp/staff/'.test()->member->ulid.'/properties', $properties
        ? ['property_access' => 'selected', 'property_ids' => array_map(fn (Property $property) => $property->ulid, $properties)]
        : ['property_access' => 'all'])->assertOk();
    Sanctum::actingAs(test()->staff);
}

function media(string $ulid): Media
{
    return Media::withoutGlobalScope(TenantScope::class)->where('ulid', $ulid)->firstOrFail();
}

it('stores an upload privately and turns it into WebP copies', function () {
    $id = uploadPhoto(['alt_en' => 'Bedroom facing the garden'])->assertCreated()
        ->assertJsonPath('data.status', 'processing')->assertJsonPath('data.property_id', null)
        ->assertJsonPath('data.alt', ['id' => 'Kamar tidur menghadap taman', 'en' => 'Bedroom facing the garden'])
        ->assertJsonMissingPath('data.tenant_id')->json('data.id');

    $photo = media($id);
    expect($photo->status)->toBe(MediaStatus::Ready)->and($photo->variants)->toBe([480, 960, 1200])
        ->and($photo->width)->toBe(1200)->and($photo->height)->toBe(800)->and($photo->is_public)->toBeFalse()
        ->and($photo->uploaded_by)->toBe($this->owner->id)->and($photo->tenant_id)->toBe($this->tenant->id);
    Storage::disk(Media::DISK)->assertMissing("{$id}/original");
    foreach ([480, 960, 1200] as $width) {
        expect(getimagesizefromstring(Storage::disk(Media::DISK)->get("{$id}/{$width}.webp"))['mime'])->toBe('image/webp');
    }
    expect(Storage::disk(Media::PUBLIC_DISK)->allFiles())->toBe([])
        ->and($photo->bytes)->toBe(array_sum(array_map(fn ($width) => Storage::disk(Media::DISK)->size("{$id}/{$width}.webp"), [480, 960, 1200])));

    $this->getJson('/api/erp/media')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.status', 'ready')
        ->assertJsonPath('data.0.variants.*.width', [480, 960, 1200])
        ->assertJsonPath('data.0.variants.0.url', fn (string $url) => str_contains($url, "{$id}/480.webp?expiration="));
});

it('keeps small photos at their own width', function () {
    $id = uploadPhoto(file: photoFile(300, 200))->assertCreated()->json('data.id');

    expect(media($id)->variants)->toBe([300]);
});

it('turns phone photos upright and drops their metadata', function () {
    $file = UploadedFile::fake()->createWithContent('kamar.jpg', sidewaysJpeg(40, 20, 6));
    $id = uploadPhoto(file: $file)->assertCreated()->json('data.id');

    $photo = media($id);
    expect([$photo->width, $photo->height])->toBe([20, 40])->and($photo->variants)->toBe([20]);
    $copy = Storage::disk(Media::DISK)->get("{$id}/20.webp");
    expect(array_slice(getimagesizefromstring($copy), 0, 2))->toBe([20, 40])
        ->and($copy)->not->toContain('secret-place')->not->toContain('Exif');
});

it('refuses files that are not photos or are too large', function () {
    uploadPhoto(file: UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'))->assertJsonValidationErrors(['file']);
    uploadPhoto(file: UploadedFile::fake()->create('menu.pdf', 10, 'application/pdf'))->assertJsonValidationErrors(['file']);
    uploadPhoto(file: UploadedFile::fake()->image('besar.jpg', 100, 100)->size(10 * 1024 + 1))->assertJsonValidationErrors(['file']);
    uploadPhoto(file: photoFile(6001, 10))->assertJsonValidationErrors(['file']);
    uploadPhoto(['alt_id' => ' '])->assertJsonValidationErrors(['alt_id']);
    uploadPhoto(['alt_id' => str_repeat('a', 151)])->assertJsonValidationErrors(['alt_id']);
    uploadPhoto(['tenant_id' => $this->other->id])->assertJsonValidationErrors(['tenant_id']);
    uploadPhoto(['property_id' => 'bukan-ulid'])->assertJsonValidationErrors(['property_id']);

    expect(Media::withoutGlobalScope(TenantScope::class)->count())->toBe(0)->and(Storage::disk(Media::DISK)->allFiles())->toBe([]);
});

it('marks a photo that cannot be read as failed', function () {
    Queue::fake();
    $id = uploadPhoto()->assertCreated()->json('data.id');
    Storage::disk(Media::DISK)->put("{$id}/original", 'not a photo');
    MediaStorage::process(media($id)->id);

    expect(media($id)->status)->toBe(MediaStatus::Failed)->and(Storage::disk(Media::DISK)->allFiles())->toBe([]);
    $this->putJson("/api/erp/units/{$this->unit}/photos", ['media' => [$id]])->assertJsonValidationErrors(['media']);
    $this->deleteJson("/api/erp/media/{$id}")->assertNoContent();
});

it('leaves no files when a photo is deleted before it is processed', function () {
    Queue::fake();
    $id = uploadPhoto()->assertCreated()->json('data.id');
    $key = media($id)->id;
    $this->deleteJson("/api/erp/media/{$id}")->assertNoContent();
    MediaStorage::process($key);

    expect(Storage::disk(Media::DISK)->allFiles())->toBe([]);
});

it('lets editors fix the description of a photo', function () {
    $id = uploadPhoto()->assertCreated()->json('data.id');

    $this->patchJson("/api/erp/media/{$id}", ['alt_en' => 'Garden bedroom'])->assertOk()
        ->assertJsonPath('data.alt', ['id' => 'Kamar tidur menghadap taman', 'en' => 'Garden bedroom']);
    $this->patchJson("/api/erp/media/{$id}", ['alt_id' => null])->assertJsonValidationErrors(['alt_id']);
    $this->patchJson("/api/erp/media/{$id}", [])->assertJsonValidationErrors(['media']);
    $this->patchJson("/api/erp/media/{$id}", ['is_public' => true])->assertJsonValidationErrors(['is_public']);
});

it('puts photos on a unit in order and publishes only the ones in use', function () {
    $first = uploadPhoto(['property_id' => $this->ubud->ulid])->assertCreated()->json('data.id');
    $second = uploadPhoto()->assertCreated()->json('data.id');
    $path = "/api/erp/units/{$this->unit}/photos";

    $this->putJson($path, ['media' => [$second, $first]])->assertOk()
        ->assertJsonPath('data.photos.0.id', $second)->assertJsonPath('data.photos.1.id', $first)
        ->assertJsonPath('data.photos.0.is_public', true)
        ->assertJsonPath('data.photos.0.variants.0.url', fn (string $url) => str_ends_with($url, "{$second}/480.webp"));
    Storage::disk(Media::PUBLIC_DISK)->assertExists(["{$first}/480.webp", "{$second}/1200.webp"]);
    $this->getJson('/api/erp/units')->assertJsonPath('data.0.photos.0.id', $second);
    expect(ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'unit.photos_updated')->sole()->metadata)->toMatchArray(['fields' => ['photos']]);

    $this->putJson($path, ['media' => [$first]])->assertOk()->assertJsonCount(1, 'data.photos');
    expect(media($second)->is_public)->toBeFalse();
    Storage::disk(Media::PUBLIC_DISK)->assertMissing("{$second}/480.webp");
    $this->deleteJson("/api/erp/media/{$first}")->assertConflict();
    $this->deleteJson("/api/erp/media/{$second}")->assertNoContent();
    Storage::disk(Media::DISK)->assertMissing("{$second}/480.webp");
    expect(ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'media.deleted')->sole()->metadata['subject_ulid'])->toBe($second);

    // Saving the same list again changes nothing and records nothing.
    $this->putJson($path, ['media' => [$first]])->assertOk();
    expect(ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'unit.photos_updated')->count())->toBe(2);

    $this->putJson($path, ['media' => []])->assertOk()->assertJsonCount(0, 'data.photos');
    expect(media($first)->is_public)->toBeFalse()->and(Storage::disk(Media::PUBLIC_DISK)->allFiles())->toBe([]);
});

it('keeps photos of one property off the units of another', function () {
    $canggu = uploadPhoto(['property_id' => $this->canggu->ulid])->assertCreated()->json('data.id');
    $elsewhere = Media::withoutGlobalScope(TenantScope::class)->forceCreate([
        'ulid' => (string) str()->ulid(), 'tenant_id' => $this->other->id, 'status' => 'ready', 'mime' => 'image/png',
        'width' => 10, 'height' => 10, 'variants' => [10], 'alt_id' => 'Lain',
    ]);
    $path = "/api/erp/units/{$this->unit}/photos";

    $this->putJson($path, ['media' => [$canggu]])->assertJsonValidationErrors(['media' => 'The selected photos are invalid.']);
    $this->putJson($path, ['media' => [$elsewhere->ulid]])->assertJsonValidationErrors(['media' => 'The selected photos are invalid.']);
    $this->putJson($path, ['media' => [(string) str()->ulid()]])->assertJsonValidationErrors(['media' => 'The selected photos are invalid.']);
    $this->putJson($path, ['media' => [$canggu, $canggu]])->assertJsonValidationErrors(['media.0']);
    $this->putJson($path, ['media' => array_map(fn () => (string) str()->ulid(), range(1, 21))])->assertJsonValidationErrors(['media']);
    $this->putJson($path, ['photos' => []])->assertJsonValidationErrors(['photos']);
    $this->deleteJson("/api/erp/media/{$elsewhere->ulid}")->assertNotFound();
    $this->putJson("/api/erp/units/{$this->away}/photos", ['media' => [$canggu]])->assertOk();
});

it('lets staff of one property manage only that property\'s photos', function () {
    $website = uploadPhoto()->assertCreated()->json('data.id');
    $canggu = uploadPhoto(['property_id' => $this->canggu->ulid])->assertCreated()->json('data.id');
    $shared = uploadPhoto()->assertCreated()->json('data.id');
    $this->putJson("/api/erp/units/{$this->unit}/photos", ['media' => [$shared]])->assertOk();
    grantPhotoRole(['units.view', 'units.update', 'website.update'], $this->ubud);

    uploadPhoto()->assertJsonValidationErrors(['property_id' => 'Choose the property this photo belongs to.']);
    uploadPhoto(['property_id' => $this->canggu->ulid])->assertJsonValidationErrors(['property_id' => 'The selected property is invalid.']);
    $own = uploadPhoto(['property_id' => $this->ubud->ulid])->assertCreated()->json('data.id');

    // Photos already on their units stay visible; other photos are hidden.
    $this->getJson('/api/erp/media')->assertOk()->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.*.id', [$own, $shared]);
    $this->getJson('/api/erp/media?filter[property_id]='.$this->ubud->ulid)->assertJsonPath('data.*.id', [$own]);
    $this->putJson("/api/erp/units/{$this->unit}/photos", ['media' => [$own, $shared]])->assertOk();
    $this->putJson("/api/erp/units/{$this->unit}/photos", ['media' => [$own, $website]])->assertJsonValidationErrors(['media']);
    $this->putJson("/api/erp/units/{$this->away}/photos", ['media' => []])->assertNotFound();
    $this->deleteJson("/api/erp/media/{$canggu}")->assertNotFound();
    $this->patchJson("/api/erp/media/{$shared}", ['alt_id' => 'Diubah'])->assertNotFound();
    $this->putJson("/api/erp/units/{$this->unit}/photos", ['media' => [$shared]])->assertOk();
    $this->deleteJson("/api/erp/media/{$own}")->assertNoContent();
});

it('lets website editors who hold every property work with all photos', function () {
    $canggu = uploadPhoto(['property_id' => $this->canggu->ulid])->assertCreated()->json('data.id');
    grantPhotoRole(['website.update']);

    $id = uploadPhoto()->assertCreated()->assertJsonPath('data.property_id', null)->json('data.id');
    $this->getJson('/api/erp/media')->assertJsonPath('meta.total', 2);
    $this->patchJson("/api/erp/media/{$canggu}", ['alt_id' => 'Pantai'])->assertOk();
    $this->deleteJson("/api/erp/media/{$id}")->assertNoContent();
    $this->putJson("/api/erp/units/{$this->unit}/photos", ['media' => []])->assertForbidden();
});

it('refuses photos to staff without the permissions', function () {
    grantPhotoRole(['units.view', 'bookings.view'], $this->ubud);

    uploadPhoto(['property_id' => $this->ubud->ulid])->assertForbidden();
    $this->getJson('/api/erp/media')->assertOk();
    $this->putJson("/api/erp/units/{$this->unit}/photos", ['media' => []])->assertForbidden();

    Sanctum::actingAs($this->owner);
    grantPhotoRole(['bookings.view']);
    $this->getJson('/api/erp/media')->assertForbidden();
    uploadPhoto()->assertForbidden();
});

it('refuses website editors limited to some properties unless they also manage units', function () {
    grantPhotoRole(['website.update', 'website.publish'], $this->ubud);

    uploadPhoto()->assertForbidden();
    uploadPhoto(['property_id' => $this->ubud->ulid])->assertForbidden();
    $this->getJson('/api/erp/media')->assertForbidden();
});

it('keeps photos in the library when their unit or property is deleted', function () {
    $id = uploadPhoto(['property_id' => $this->canggu->ulid])->assertCreated()->json('data.id');
    $this->putJson("/api/erp/units/{$this->away}/photos", ['media' => [$id]])->assertOk();

    $this->deleteJson("/api/erp/units/{$this->away}")->assertNoContent();
    expect(media($id)->is_public)->toBeFalse();
    Storage::disk(Media::PUBLIC_DISK)->assertMissing("{$id}/480.webp");

    $this->deleteJson('/api/erp/properties/'.$this->canggu->ulid)->assertNoContent();
    expect(media($id)->property_id)->toBeNull();
});

it('limits uploads per person', function () {
    Queue::fake();
    for ($i = 0; $i < 30; $i++) {
        uploadPhoto(file: photoFile(10, 10))->assertCreated();
    }

    uploadPhoto(file: photoFile(10, 10))->assertTooManyRequests();
});

it('opens a private photo only through an unexpired link', function () {
    // The real disk signs its links, unlike the fake one.
    config(['filesystems.disks.media.root' => storage_path('framework/testing/disks/media')]);
    Storage::forgetDisk(Media::DISK);
    $id = uploadPhoto()->assertCreated()->json('data.id');
    $url = $this->getJson('/api/erp/media')->json('data.0.variants.0.url');
    $path = parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);

    expect($path)->toStartWith("/media-files/{$id}/480.webp?expires=");
    $this->get($path)->assertOk()->assertHeader('Content-Type', 'image/webp')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; sandbox");
    $this->get(str_replace('480.webp', '960.webp', $path))->assertForbidden();
    $this->travel(MediaResource::LINK_MINUTES + 1)->minutes();
    $this->get($path)->assertForbidden();
});

it('lets the database refuse a photo or property from another workspace', function () {
    $foreign = Media::withoutGlobalScope(TenantScope::class)->forceCreate([
        'ulid' => (string) str()->ulid(), 'tenant_id' => $this->other->id, 'status' => 'ready', 'mime' => 'image/png',
        'width' => 10, 'height' => 10, 'variants' => [10], 'alt_id' => 'Lain',
    ]);

    // Each attempt runs in its own savepoint, so Postgres can go on after the first failure.
    expect(fn () => DB::transaction(fn () => DB::table('unit_photos')->insert(['tenant_id' => $this->tenant->id, 'unit_id' => $this->unit, 'media_id' => $foreign->id, 'position' => 0])))
        ->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => $foreign->forceFill(['property_id' => $this->ubud->id])->save()))->toThrow(QueryException::class)
        ->and(Media::withoutGlobalScope(TenantScope::class)->whereKey($foreign->id)->value('alt_id'))->toBe('Lain');
});
