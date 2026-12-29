<?php

use App\Actions\Tenancy\SeedDefaultRoles;
use App\Models\Media;
use App\Models\Property;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake(Media::DISK);
    Storage::fake(Media::PUBLIC_DISK);
    $this->tenant = Tenant::factory()->create(['name' => 'Rumah Sawah']);
    $this->other = Tenant::factory()->create();
    $this->owner = User::factory()->create();
    addWorkspaceMember($this->owner, $this->tenant, 'owner');
    $this->staff = User::factory()->create();
    $this->member = TenantMember::factory()->for($this->tenant)->for($this->staff)->create();
    SeedDefaultRoles::run($this->tenant);
    $this->property = Property::factory()->for($this->tenant)->create([
        'name' => 'Ubud', 'slug' => 'ubud', 'type' => 'villa', 'address' => 'Jl. Raya Ubud 1', 'city' => 'Gianyar', 'province' => 'Bali',
        'country_code' => 'ID', 'latitude' => -8.5069, 'longitude' => 115.2625, 'check_in_time' => '14:00', 'check_out_time' => '11:00',
        'email' => 'ubud@rumahsawah.test', 'phone' => '+6236100000', 'description' => 'Kunci cadangan di pos satpam',
    ]);
    $this->empty = Property::factory()->for($this->tenant)->create(['name' => 'Canggu', 'slug' => 'canggu']);
    $this->withHeader('X-Tenant', $this->tenant->slug);
    Sanctum::actingAs($this->owner);
    $unit = fn (string $slug, ?Property $property = null) => $this->postJson('/api/erp/units', [
        'name' => ucwords(str_replace('-', ' ', $slug)), 'slug' => $slug, 'base_price' => 500000, 'property_id' => ($property ?? $this->property)->ulid,
    ])->assertCreated()->json('data.id');
    $this->unit = $unit('kamar-taman');
    $this->second = $unit('kamar-kolam');
    $this->hidden = $unit('gudang', $this->empty);
    // New units are on sale straight away; this one is not.
    $this->patchJson("/api/erp/units/{$this->hidden}", ['is_published' => false])->assertOk();
});

function sitePhoto(string $alt = 'Sawah di depan villa'): string
{
    return test()->post('/api/erp/media', ['file' => UploadedFile::fake()->image('sawah.jpg', 600, 400), 'alt_id' => $alt], ['Accept' => 'application/json'])
        ->assertCreated()->json('data.id');
}

/**
 * @param  array<string, mixed>  $changes  Values by dotted path inside the draft.
 */
function editSite(array $changes): void
{
    $website = test()->getJson('/api/erp/website')->assertOk()->json('data');
    foreach ($changes as $path => $value) {
        data_set($website['draft'], $path, $value);
    }
    test()->patchJson('/api/erp/website/draft', ['revision' => $website['revision'], 'content' => $website['draft']])->assertOk();
}

function publishSite(): void
{
    test()->postJson('/api/erp/website/publish', ['revision' => test()->getJson('/api/erp/website')->json('data.revision')])->assertOk();
}

function previewToken(): string
{
    return test()->postJson('/api/erp/website/preview')->assertOk()->json('data.token');
}

/** A request from the villa website's server, as a guest or with the editor's preview token. */
function guest(string $path, ?string $token = null, ?Tenant $tenant = null): TestResponse
{
    return test()->getJson('/api/public'.$path, array_filter([
        'X-Tenant' => ($tenant ?? test()->tenant)->slug, 'X-Preview-Token' => $token,
    ], fn (?string $value) => $value !== null));
}

it('shows nothing before the first publish, not even the draft', function () {
    editSite(['pages.0.sections.0.content.title.id' => 'Draf rahasia']);

    guest('/site')->assertNotFound()->assertJsonPath('message', 'This website has not been published yet.');
    expect(guest('/site/pages')->assertNotFound()->getContent())->not->toContain('Draf rahasia');
});

it('serves the published version with its visible sections, photos and properties', function () {
    $hero = sitePhoto();
    $logo = sitePhoto('Logo Rumah Sawah');
    editSite([
        'brand.logo' => $logo,
        'pages.0.sections.0.content.photo' => $hero,
        'pages.0.sections.0.content.title.id' => 'Versi satu',
        'pages.0.sections.1.content.body.id' => 'Rencana harga musim depan',
        'properties' => [['id' => $this->property->ulid, 'about' => ['id' => 'Dekat sawah', 'en' => null], 'directions' => ['id' => null, 'en' => null], 'rules' => ['id' => 'Tidak merokok di kamar', 'en' => null]]],
        'unit_order' => [$this->second, $this->hidden, $this->unit],
    ]);
    publishSite();
    editSite(['pages.0.sections.0.content.title.id' => 'Versi dua']);

    $site = guest('/site')->assertOk()
        ->assertJsonPath('data.version', 1)
        ->assertJsonPath('data.preview', false)
        ->assertJsonPath('data.template', 'rimba')
        ->assertJsonPath('data.brand.name', 'Rumah Sawah')
        // Units that are not on sale stay out of the order.
        ->assertJsonPath('data.unit_order', [$this->second, $this->unit])
        ->assertJsonPath("data.media.{$logo}.alt.id", 'Logo Rumah Sawah');
    // Postgres keeps object keys in its own order, so compare without it.
    expect($site->json('data.pages'))->toEqual([['id' => 'home', 'slug' => '', 'title' => ['id' => 'Beranda', 'en' => 'Home']]])
        ->and($site->headers->get('Cache-Control'))->not->toContain('no-store');

    $page = guest('/site/pages')->assertOk()
        ->assertJsonPath('data.id', 'home')
        ->assertJsonPath('data.sections.0.content.title.id', 'Versi satu')
        ->assertJsonPath("data.media.{$hero}.variants.0.url", fn (string $url) => str_ends_with($url, "{$hero}/480.webp"));
    expect($page->json('data.properties.0'))->toEqual([
        'id' => $this->property->ulid, 'name' => 'Ubud', 'slug' => 'ubud', 'type' => 'villa',
        'address' => ['street' => 'Jl. Raya Ubud 1', 'city' => 'Gianyar', 'province' => 'Bali', 'postal_code' => $this->property->postal_code, 'country_code' => 'ID'],
        'coordinates' => ['latitude' => -8.5069, 'longitude' => 115.2625], 'timezone' => $this->property->timezone,
        'check_in_time' => '14:00', 'check_out_time' => '11:00',
        'about' => ['id' => 'Dekat sawah', 'en' => null], 'directions' => ['id' => null, 'en' => null], 'rules' => ['id' => 'Tidak merokok di kamar', 'en' => null],
        'amenity_list' => [],
    ]);
    // Hidden sections, the logo of another call and properties with nothing on sale stay out.
    expect(array_column($page->json('data.sections'), 'id'))->toBe(['hero', 'units', 'amenities', 'location', 'rules', 'contact'])
        ->and(array_keys($page->json('data.media')))->toBe([$hero])
        ->and($page->json('data.properties'))->toHaveCount(1)
        ->and($page->getContent())->not->toContain('Rencana harga musim depan')
        ->not->toContain('Versi dua')
        ->not->toContain('Kunci cadangan')
        ->not->toContain('ubud@rumahsawah.test');
    // A photo that is somehow still private is left out rather than linked.
    Media::withoutGlobalScope(TenantScope::class)->where('ulid', $hero)->update(['is_public' => false]);
    expect(guest('/site/pages')->getContent())->toContain('"media":{}');
    guest('/site/pages/kamar')->assertNotFound();
    guest('/site/pages/Bad_Slug')->assertNotFound();
});

it('lets the preview read the draft, including hidden sections and private photos', function () {
    // A website nobody saved yet previews its default draft.
    guest('/site', previewToken())->assertOk()->assertJsonPath('data.preview', true)->assertJsonPath('data.version', null)
        ->assertJsonPath('data.brand.name', 'Rumah Sawah');

    editSite(['pages.0.sections.0.content.photo' => sitePhoto(), 'pages.0.sections.0.content.title.id' => 'Versi satu']);
    publishSite();
    $draft = sitePhoto('Kolam baru');
    editSite(['pages.0.sections.0.content.title.id' => 'Versi dua', 'pages.0.sections.3.content.photos' => [$draft]]);

    $response = guest('/site/pages', previewToken())->assertOk()
        ->assertJsonPath('data.sections.0.content.title.id', 'Versi dua')
        ->assertJsonPath("data.media.{$draft}.variants.0.url", fn (string $url) => str_contains($url, '?expiration='));
    expect(array_column($response->json('data.sections'), 'id'))->toBe(['hero', 'about', 'units', 'gallery', 'amenities', 'location', 'rules', 'faq', 'contact'])
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
    guest('/site/pages')->assertOk()->assertJsonPath('data.sections.0.content.title.id', 'Versi satu');
});

it('sends the published theme to guests and the draft theme to the preview', function () {
    guest('/site', previewToken())->assertOk()->assertJsonPath('data.theme', null);
    editSite(['pages.0.sections.0.content.photo' => sitePhoto(), 'theme' => ['heading_font' => 'serif']]);
    publishSite();
    editSite(['theme' => ['heading_font' => 'sans', 'photo_shape' => 'arch']]);

    expect(guest('/site')->assertOk()->json('data.theme'))->toEqual(['heading_font' => 'serif', 'heading_weight' => 'template', 'corners' => 'template', 'photo_shape' => 'template'])
        ->and(guest('/site', previewToken())->assertOk()->json('data.theme'))->toEqual(['heading_font' => 'sans', 'heading_weight' => 'template', 'corners' => 'template', 'photo_shape' => 'arch']);
});

it('refuses preview tokens that are broken, expired or from another workspace', function () {
    $token = previewToken();
    $this->postJson('/api/erp/website/preview', ['tenant' => $this->other->slug])->assertJsonValidationErrors(['tenant']);

    guest('/site', $token, $this->other)->assertUnauthorized();
    guest('/site', substr($token, 0, -4).'abcd')->assertUnauthorized();
    guest('/site', '')->assertUnauthorized();
    // A value Laravel encrypted for another purpose is not a token.
    guest('/site', encrypt(['tenant' => $this->tenant->ulid]))->assertUnauthorized()
        ->assertJsonPath('message', 'The preview has expired. Open it again from the editor.');
    guest('/properties/ubud', 'nonsense')->assertUnauthorized();

    $this->travel(16)->minutes();
    guest('/site', $token)->assertUnauthorized();
});

it('issues preview tokens only to website editors who hold every property', function () {
    $this->postJson('/api/erp/website/preview')->assertOk()
        ->assertJsonPath('data.expires_at', fn (string $at) => abs(now()->addMinutes(15)->diffInSeconds($at)) < 5);

    Sanctum::actingAs($this->staff);
    $this->postJson('/api/erp/website/preview')->assertForbidden();
    Sanctum::actingAs($this->owner);
    $role = $this->postJson('/api/erp/roles', ['name' => 'Penulis', 'permissions' => ['website.view']])->assertCreated()->json('data.id');
    $this->putJson("/api/erp/staff/{$this->member->ulid}/roles", ['role_ids' => [$role]])->assertOk();
    $this->putJson("/api/erp/staff/{$this->member->ulid}/properties", ['property_access' => 'selected', 'property_ids' => [$this->property->ulid]])->assertOk();
    Sanctum::actingAs($this->staff);
    $this->postJson('/api/erp/website/preview')->assertForbidden();
    Sanctum::actingAs($this->owner);
    $this->putJson("/api/erp/staff/{$this->member->ulid}/properties", ['property_access' => 'all'])->assertOk();
    Sanctum::actingAs($this->staff);
    $this->postJson('/api/erp/website/preview')->assertOk();
});

it('keeps each workspace to its own website', function () {
    editSite(['pages.0.sections.0.content.photo' => sitePhoto(), 'pages.0.sections.0.content.title.id' => 'Rumah Sawah']);
    publishSite();

    guest('/site')->assertOk();
    guest('/site', null, $this->other)->assertNotFound();
    guest('/site/pages', null, $this->other)->assertNotFound();
    guest('/properties/ubud', null, $this->other)->assertNotFound();
    guest('/units/kamar-taman', null, $this->other)->assertNotFound();
    guest('/site/pages')->assertOk()->assertJsonPath('data.sections.0.content.title.id', 'Rumah Sawah');
});

it('lists units with their property and cover, and shows every photo on a unit page', function () {
    [$first, $second] = [sitePhoto('Kamar'), sitePhoto('Teras')];
    $this->putJson("/api/erp/units/{$this->unit}/photos", ['media' => [$first, $second]])->assertOk();

    $list = guest('/units')->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.property_id', $this->property->ulid)
        ->assertJsonPath('data.0.photos', fn (array $photos) => array_column($photos, 'id') === [$first])
        ->assertJsonPath('data.0.photos.0.variants.0.url', fn (string $url) => str_ends_with($url, "{$first}/480.webp"))
        ->assertJsonPath('data.1.photos', []);
    expect(array_keys($list->json('data.0.photos.0')))->toBe(['id', 'alt', 'width', 'height', 'variants']);

    guest('/units/kamar-taman')->assertOk()
        ->assertJsonPath('data.id', $this->unit)
        ->assertJsonPath('data.property_id', $this->property->ulid)
        ->assertJsonPath('data.photos.*.id', [$first, $second]);
    guest('/units/gudang')->assertNotFound();
    guest('/units/tidak-ada')->assertNotFound();
    // Staff still see the whole photo record.
    $this->getJson('/api/erp/units')->assertOk()->assertJsonPath('data.0.photos.0.status', 'ready')->assertJsonPath('data.0.property_id', $this->property->ulid);
});

it('shows a property with the published texts while it has a unit on sale', function () {
    $texts = ['id' => $this->property->ulid, 'about' => ['id' => 'Dekat sawah', 'en' => 'Near the rice fields'], 'directions' => ['id' => null, 'en' => null], 'rules' => ['id' => null, 'en' => null]];

    guest('/properties/ubud')->assertOk()->assertJsonPath('data.about.id', null)->assertJsonPath('data.about.en', null)->assertJsonMissingPath('data.email');
    editSite(['pages.0.sections.0.content.photo' => sitePhoto(), 'properties' => [$texts]]);
    guest('/properties/ubud')->assertOk()->assertJsonPath('data.about.id', null);
    guest('/properties/ubud', previewToken())->assertOk()->assertJsonPath('data.about.id', 'Dekat sawah');
    publishSite();

    $property = guest('/properties/ubud')->assertOk()->assertJsonPath('data.about.en', 'Near the rice fields')->json('data');
    expect($property)->not->toHaveKeys(['email', 'phone', 'description', 'settings', 'code', 'status']);
    guest('/properties/canggu')->assertNotFound();
});

it('shows every property in a section whose property left the website', function () {
    editSite([
        'pages.0.sections.0.content.photo' => sitePhoto(),
        'pages.0.sections.2.content.property' => $this->property->ulid,
        'pages.0.sections.5.content.property' => $this->property->ulid,
    ]);
    publishSite();
    guest('/site/pages')->assertJsonPath('data.sections.1.content.property', $this->property->ulid);

    foreach ([$this->unit, $this->second] as $id) {
        $this->patchJson("/api/erp/units/{$id}", ['is_published' => false])->assertOk();
    }
    guest('/site/pages')->assertOk()
        ->assertJsonPath('data.sections.1.content.property', null)
        ->assertJsonPath('data.sections.3.content.property', null)
        ->assertJsonPath('data.properties', []);
    guest('/properties/ubud')->assertNotFound();
});

it('closes the website with the rest of the public side when the plan ends', function () {
    editSite(['pages.0.sections.0.content.photo' => sitePhoto()]);
    publishSite();
    $token = previewToken();
    $this->tenant->forceFill(['plan_ends_on' => now()->subDays(2)])->save();

    guest('/site')->assertForbidden();
    guest('/site/pages', $token)->assertForbidden();
    guest('/units/kamar-taman')->assertForbidden();
});
