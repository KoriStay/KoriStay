<?php

use App\Actions\Tenancy\SeedDefaultRoles;
use App\Models\ActivityLog;
use App\Models\Media;
use App\Models\Property;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteVersion;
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
    $this->tenant = Tenant::factory()->create(['name' => 'Rumah Sawah', 'email' => 'halo@rumahsawah.test', 'phone' => '+6281234567890']);
    $this->other = Tenant::factory()->create();
    $this->owner = User::factory()->create();
    addWorkspaceMember($this->owner, $this->tenant, 'owner');
    $this->staff = User::factory()->create();
    $this->member = TenantMember::factory()->for($this->tenant)->for($this->staff)->create();
    SeedDefaultRoles::run($this->tenant);
    $this->property = Property::factory()->for($this->tenant)->create(['name' => 'Ubud']);
    $this->withHeader('X-Tenant', $this->tenant->slug);
    Sanctum::actingAs($this->owner);
    $this->unit = $this->postJson('/api/erp/units', ['name' => 'Kamar Taman', 'slug' => 'kamar-taman', 'base_price' => 500000, 'property_id' => $this->property->ulid])->assertCreated()->json('data.id');
});

function websitePhoto(): string
{
    return test()->post('/api/erp/media', ['file' => UploadedFile::fake()->image('sawah.jpg', 600, 400), 'alt_id' => 'Sawah di depan villa'], ['Accept' => 'application/json'])
        ->assertCreated()->json('data.id');
}

/**
 * @return array<string, mixed>
 */
function currentDraft(): array
{
    return test()->getJson('/api/erp/website')->assertOk()->json('data');
}

/**
 * @param  array<string, mixed>  $changes  Values by dotted path inside the draft.
 */
function saveDraft(array $changes = [], ?int $revision = null): TestResponse
{
    $website = currentDraft();
    foreach ($changes as $path => $value) {
        data_set($website['draft'], $path, $value);
    }

    return test()->patchJson('/api/erp/website/draft', ['revision' => $revision ?? $website['revision'], 'content' => $website['draft']]);
}

function publishWebsite(?int $revision = null): TestResponse
{
    return test()->postJson('/api/erp/website/publish', ['revision' => $revision ?? currentDraft()['revision']]);
}

function grantWebsiteRole(array $permissions, ?Property $property = null): void
{
    static $roles = 0;
    $id = test()->postJson('/api/erp/roles', ['name' => 'Web '.++$roles, 'permissions' => $permissions])->assertCreated()->json('data.id');
    test()->putJson('/api/erp/staff/'.test()->member->ulid.'/roles', ['role_ids' => [$id]])->assertOk();
    test()->putJson('/api/erp/staff/'.test()->member->ulid.'/properties', $property
        ? ['property_access' => 'selected', 'property_ids' => [$property->ulid]] : ['property_access' => 'all'])->assertOk();
    Sanctum::actingAs(test()->staff);
}

function websiteLog(string $event): ActivityLog
{
    return ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', $event)->sole();
}

it('starts from the default home page with the workspace details, without saving anything', function () {
    $website = currentDraft();

    expect($website)->toMatchArray(['revision' => 0, 'published' => null, 'unpublished_changes' => null, 'media' => [], 'updated_by' => null])
        ->and($website['draft']['template'])->toBe('rimba')
        ->and($website['draft']['brand']['name'])->toBe('Rumah Sawah')
        ->and($website['draft']['contact'])->toBe(['whatsapp' => '+6281234567890', 'email' => 'halo@rumahsawah.test', 'instagram' => null])
        ->and($website['draft']['pages'][0]['sections'][0]['content']['title'])->toBe(['id' => 'Rumah Sawah', 'en' => null])
        ->and(array_column($website['draft']['pages'][0]['sections'], 'id'))->toBe(['hero', 'about', 'units', 'gallery', 'amenities', 'location', 'rules', 'faq', 'contact'])
        ->and(Website::withoutGlobalScope(TenantScope::class)->count())->toBe(0);
});

it('saves the draft in one shape and refuses copies that are out of date', function () {
    saveDraft([
        'brand.color' => '#1F5F3A',
        'pages.0.sections.0.content.subtitle' => ['id' => '  Tiga unit di tepi sawah  ', 'en' => null],
        'pages.0.sections.1.content.body.id' => "Paragraf satu.\r\n\r\n\r\n\r\nParagraf dua.",
        'pages.0.sections.1.visible' => true,
        'contact.instagram' => null,
    ], 0)->assertOk()
        ->assertJsonPath('data.revision', 1)
        ->assertJsonPath('data.draft.brand.color', '#1f5f3a')
        ->assertJsonPath('data.draft.pages.0.sections.0.content.subtitle.id', 'Tiga unit di tepi sawah')
        ->assertJsonPath('data.draft.pages.0.sections.1.content.body.id', "Paragraf satu.\n\nParagraf dua.")
        ->assertJsonPath('data.updated_by.id', $this->owner->ulid);

    saveDraft(['brand.name' => 'Rumah Sawah Ubud'], 0)->assertConflict()->assertJsonPath('revision', 1);
    // Sending the same content again changes nothing.
    saveDraft()->assertOk()->assertJsonPath('data.revision', 1);
    $this->patchJson('/api/erp/website/draft', ['revision' => 1])->assertJsonValidationErrors(['content']);
    $this->patchJson('/api/erp/website/draft', ['revision' => 1, 'content' => currentDraft()['draft'], 'tenant_id' => 1])->assertJsonValidationErrors(['tenant_id']);
    expect(ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'like', 'website.%')->count())->toBe(0);
});

it('refuses content outside the contract', function (string $path, mixed $value, string $error) {
    saveDraft([$path => $value])->assertJsonValidationErrors([$error]);
})->with([
    'unknown top-level field' => ['script', '<script>', 'content.script'],
    'unknown section field' => ['pages.0.sections.0.content.html', '<b>hi</b>', 'content.pages.0.sections.0.content.html'],
    'other schema version' => ['schema_version', 2, 'content.schema_version'],
    'unknown template' => ['template', 'tropical-minimal', 'content.template'],
    'theme that is text' => ['theme', 'serif', 'content.theme'],
    'unknown theme field' => ['theme', ['font' => 'serif'], 'content.theme.font'],
    'unknown theme option' => ['theme.corners', 'pill', 'content.theme.corners'],
    'too long, counted in characters' => ['brand.name', str_repeat('é', 61), 'content.brand.name'],
    'new line in a title' => ['pages.0.sections.0.content.title.id', "Satu\nDua", 'content.pages.0.sections.0.content.title.id'],
    'English without Indonesian' => ['pages.0.sections.0.content.subtitle', ['id' => null, 'en' => 'Rice fields'], 'content.pages.0.sections.0.content.subtitle.en'],
    'light colour' => ['brand.color', '#f5d76e', 'content.brand.color'],
    'colour name' => ['brand.color', 'green', 'content.brand.color'],
    'phone without country code' => ['contact.whatsapp', '081234567890', 'content.contact.whatsapp'],
    'unknown option' => ['pages.0.sections.0.content.alignment', 'right', 'content.pages.0.sections.0.content.alignment'],
    'text where a switch belongs' => ['pages.0.sections.5.content.show_map', 'yes', 'content.pages.0.sections.5.content.show_map'],
    'section shown by a string' => ['pages.0.sections.1.visible', 'true', 'content.pages.0.sections.1.visible'],
    'photo that is not an id' => ['brand.logo', 'https://example.com/logo.png', 'content.brand.logo'],
    'photo that does not exist' => ['brand.logo', '01JQ8K9Z7V4M2T6W3N5X8Y1ABC', 'content.brand.logo'],
    'too many FAQ items' => ['pages.0.sections.7.content.items', array_map(fn ($i) => ['id' => 'i_'.str_pad((string) $i, 8, '0', STR_PAD_LEFT), 'content' => []], range(1, 21)), 'content.pages.0.sections.7.content.items'],
    'FAQ item id' => ['pages.0.sections.7.content.items', [['id' => 'satu', 'content' => []]], 'content.pages.0.sections.7.content.items.0.id'],
    'FAQ item field' => ['pages.0.sections.7.content.items', [['id' => 'i_0a1b2c3d', 'content' => ['link' => 'x']]], 'content.pages.0.sections.7.content.items.0.content.link'],
    'home page address' => ['pages.0.slug', 'beranda', 'content.pages.0.slug'],
    'unit order with text' => ['unit_order', ['satu'], 'content.unit_order.0'],
]);

/**
 * @param  list<array<string, mixed>>  $sections
 */
function saveSections(array $sections): TestResponse
{
    $website = currentDraft();
    $website['draft']['pages'][0]['sections'] = $sections;

    return test()->patchJson('/api/erp/website/draft', ['revision' => $website['revision'], 'content' => $website['draft']]);
}

/**
 * @return list<array<string, mixed>>
 */
function draftSections(): array
{
    return currentDraft()['draft']['pages'][0]['sections'];
}

function sectionIds(): array
{
    return array_column(draftSections(), 'id');
}

it('lets larger plans add, remove and move sections', function (string $plan) {
    $this->tenant->forceFill(['plan' => $plan])->save();
    [$hero, $about, $units, $gallery, $amenities, $location, $rules, $faq, $contact] = draftSections();
    $cta = ['id' => 's_0a1b2c3d', 'type' => 'cta', 'visible' => true, 'content' => ['heading' => ['id' => 'Pesan langsung', 'en' => null]]];
    $story = ['id' => 's_9z8y7x6w', 'type' => 'text', 'visible' => false];

    saveSections([$units, $cta, $story, $about, $contact, $faq])->assertOk()
        ->assertJsonPath('data.draft.pages.0.sections.*.id', ['units', 's_0a1b2c3d', 's_9z8y7x6w', 'about', 'contact', 'faq'])
        // Missing content is filled from the contract.
        ->assertJsonPath('data.draft.pages.0.sections.1.content.button_label', ['id' => 'Pesan sekarang', 'en' => 'Book now'])
        ->assertJsonPath('data.draft.pages.0.sections.2.content.photo_side', 'right');
    // A default section can come back with its own identifier.
    saveSections([...draftSections(), $hero])->assertOk();
    expect(sectionIds())->toBe(['units', 's_0a1b2c3d', 's_9z8y7x6w', 'about', 'contact', 'faq', 'hero']);

    $photo = websitePhoto();
    saveSections([...array_slice(draftSections(), 0, 6), [...$hero, 'content' => [...$hero['content'], 'photo' => $photo]]])->assertOk();
    publishWebsite()->assertOk()->assertJsonPath('data.published.number', 1);
    $this->getJson('/api/public/site/pages')->assertOk()->assertJsonPath('data.sections.*.id', ['units', 's_0a1b2c3d', 'contact', 'hero']);
})->with(['professional', 'business']);

it('keeps the contract limits on any plan', function () {
    $this->tenant->forceFill(['plan' => 'business'])->save();
    $sections = draftSections();
    $text = fn (int $i) => ['id' => 's_'.str_pad((string) $i, 8, '0', STR_PAD_LEFT), 'type' => 'text', 'visible' => false];

    saveSections([...$sections, ['id' => 'about', 'type' => 'text', 'visible' => true]])->assertJsonValidationErrors(['content.pages.0.sections.9.id']);
    saveSections([...$sections, ['id' => 'hero', 'type' => 'text', 'visible' => true]])->assertJsonValidationErrors(['content.pages.0.sections.9.id']);
    saveSections([...$sections, ['id' => 's_0a1b2c3d', 'type' => 'hero', 'visible' => false]])->assertJsonValidationErrors(['content.pages.0.sections.9.type']);
    saveSections([...$sections, ['id' => 's_TOOLOUD1', 'type' => 'text', 'visible' => false]])->assertJsonValidationErrors(['content.pages.0.sections.9.id']);
    saveSections([...$sections, ['id' => 's_0a1b2c3d', 'type' => 'map', 'visible' => false]])->assertJsonValidationErrors(['content.pages.0.sections.9.type']);
    saveSections([...$sections, ...array_map($text, range(1, 12))])->assertJsonValidationErrors(['content.pages.0.sections']);
    expect(Website::withoutGlobalScope(TenantScope::class)->count())->toBe(0);
});

it('lets larger plans choose a theme and stores one that follows the template as null', function (string $plan) {
    $this->tenant->forceFill(['plan' => $plan])->save();

    $theme = saveDraft(['theme' => ['heading_font' => 'serif', 'corners' => 'round']])->assertOk()->json('data.draft.theme');
    expect($theme)->toEqual(['heading_font' => 'serif', 'heading_weight' => 'template', 'corners' => 'round', 'photo_shape' => 'template']);
    saveDraft(['theme.heading_weight' => 'bold', 'theme.photo_shape' => 'arch'])->assertOk()->assertJsonPath('data.draft.theme.photo_shape', 'arch');
    saveDraft(['theme' => ['heading_font' => 'template', 'corners' => 'template']])->assertOk()->assertJsonPath('data.draft.theme', null);
})->with(['professional', 'business']);

it('lets the Starter plan keep a theme from a larger plan or return to the template, but not change it', function () {
    $this->tenant->forceFill(['plan' => 'starter'])->save();
    saveDraft(['theme.heading_font' => 'serif'])->assertStatus(402)->assertJsonPath('message', 'The starter plan cannot change the theme.');
    // Naming the template's own style is no change.
    saveDraft(['theme' => ['corners' => 'template']])->assertOk()->assertJsonPath('data.draft.theme', null);

    $this->tenant->forceFill(['plan' => 'professional'])->save();
    saveDraft(['theme' => ['heading_font' => 'serif', 'corners' => 'round']])->assertOk();
    $this->tenant->forceFill(['plan' => 'starter'])->save();

    saveDraft(['brand.name' => 'Rumah Sawah Ubud', 'pages.0.sections.0.content.photo' => websitePhoto()])->assertOk()->assertJsonPath('data.draft.theme.heading_font', 'serif');
    saveDraft(['theme.corners' => 'soft'])->assertStatus(402);
    saveDraft(['theme.corners' => 'template'])->assertStatus(402)->assertJsonPath('message', 'The starter plan cannot change the theme.');
    publishWebsite()->assertOk();
    $this->getJson('/api/public/site')->assertOk()->assertJsonPath('data.theme.corners', 'round');

    saveDraft(['theme' => null])->assertOk()->assertJsonPath('data.draft.theme', null);
    expect(currentDraft()['unpublished_changes'])->toBe(1);
});

/**
 * @param  list<array<string, mixed>>  $pages
 */
function savePages(array $pages): TestResponse
{
    $website = currentDraft();
    $website['draft']['pages'] = $pages;

    return test()->patchJson('/api/erp/website/draft', ['revision' => $website['revision'], 'content' => $website['draft']]);
}

/**
 * @return array<string, mixed>
 */
function extraPage(int $n, array $sections = []): array
{
    return ['id' => 'p_'.str_pad((string) $n, 8, '0', STR_PAD_LEFT), 'slug' => "halaman-{$n}", 'title' => ['id' => "Halaman {$n}", 'en' => null], 'sections' => $sections];
}

function pageIds(): array
{
    return array_column(currentDraft()['draft']['pages'], 'id');
}

it('lets larger plans add, move and readdress pages up to their limit', function (string $plan, int $limit, int $over) {
    $this->tenant->forceFill(['plan' => $plan])->save();
    $home = currentDraft()['draft']['pages'][0];
    $story = ['id' => 's_0a1b2c3d', 'type' => 'text', 'visible' => true, 'content' => ['body' => ['id' => 'Kisah villa kami.', 'en' => null]]];
    $about = [...extraPage(1, [$story, $home['sections'][8]]), 'slug' => 'tentang', 'title' => ['id' => 'Tentang kami', 'en' => 'About us']];

    savePages([[...$home, 'sections' => array_slice($home['sections'], 0, 8)], $about, extraPage(2)])->assertOk()
        ->assertJsonPath('data.draft.pages.*.id', ['home', 'p_00000001', 'p_00000002'])
        ->assertJsonPath('data.draft.pages.1.sections.1.id', 'contact')
        ->assertJsonPath('data.draft.pages.2.sections', []);
    $pages = currentDraft()['draft']['pages'];
    savePages([$pages[0], [...$pages[2], 'slug' => 'galeri'], $pages[1]])->assertOk();
    expect(pageIds())->toBe(['home', 'p_00000002', 'p_00000001']);

    $pages = currentDraft()['draft']['pages'];
    savePages([...$pages, ...array_map(fn (int $n) => extraPage($n), range(3, $limit))])->assertOk();
    expect(pageIds())->toHaveCount($limit + 1);
    $refused = savePages([...currentDraft()['draft']['pages'], extraPage($limit + 1)])->assertStatus($over);
    // Business fills the 31 pages the contract allows, so its next page fails validation first.
    $over === 402 ? $refused->assertJsonPath('message', "The {$plan} plan has room for {$limit} extra pages.") : $refused->assertJsonValidationErrors(['content.pages']);

    saveDraft(['pages.0.sections.0.content.photo' => websitePhoto()])->assertOk();
    publishWebsite()->assertOk();
    // Postgres keeps object keys in its own order, so compare without it.
    expect($this->getJson('/api/public/site')->assertOk()->json('data.pages.2'))->toEqual(['id' => 'p_00000001', 'slug' => 'tentang', 'title' => ['id' => 'Tentang kami', 'en' => 'About us']]);
    $this->getJson('/api/public/site/pages/tentang')->assertOk()->assertJsonPath('data.sections.*.id', ['s_0a1b2c3d', 'contact']);
})->with([['professional', 10, 402], ['business', 30, 422]]);

it('checks the identifier and address of extra pages', function () {
    $home = currentDraft()['draft']['pages'][0];

    savePages([$home, [...extraPage(1), 'slug' => 'unit']])->assertJsonValidationErrors(['content.pages.1.slug']);
    savePages([$home, [...extraPage(1), 'slug' => 'Tentang Kami']])->assertJsonValidationErrors(['content.pages.1.slug']);
    savePages([$home, extraPage(1), [...extraPage(2), 'slug' => 'halaman-1']])->assertJsonValidationErrors(['content.pages.2.slug']);
    savePages([$home, [...extraPage(1), 'id' => 'p_Tentang1']])->assertJsonValidationErrors(['content.pages.1.id']);
    savePages([extraPage(1), $home])->assertJsonValidationErrors(['content.pages.0.id']);
    savePages([$home, extraPage(1, [['id' => 'hero', 'type' => 'hero', 'visible' => false]])])->assertJsonValidationErrors(['content.pages.1.sections.0.id']);

    // A page in progress may be saved without its address and title, but not published.
    savePages([$home, [...extraPage(1), 'slug' => null, 'title' => ['id' => null, 'en' => null]]])->assertOk();
    saveDraft(['pages.0.sections.0.content.photo' => websitePhoto()])->assertOk();
    publishWebsite()->assertJsonValidationErrors(['content.pages.1.slug', 'content.pages.1.title.id']);
});

it('lets the Starter plan remove extra pages but not add, move or readdress them', function () {
    $this->tenant->forceFill(['plan' => 'starter'])->save();
    $home = currentDraft()['draft']['pages'][0];
    savePages([$home, extraPage(1)])->assertStatus(402)->assertJsonPath('message', 'The starter plan cannot add pages.');

    $this->tenant->forceFill(['plan' => 'professional'])->save();
    savePages([$home, extraPage(1, [['id' => 's_0a1b2c3d', 'type' => 'faq', 'visible' => false]]), extraPage(2)])->assertOk();
    $this->tenant->forceFill(['plan' => 'starter'])->save();
    [$home, $first, $second] = currentDraft()['draft']['pages'];

    savePages([$home, [...$first, 'title' => ['id' => 'Tanya jawab', 'en' => null]], $second])->assertOk();
    savePages([$home, [...$first, 'slug' => 'tanya-jawab'], $second])->assertStatus(402)->assertJsonPath('message', 'The starter plan cannot change page addresses.');
    savePages([$home, $second, $first])->assertStatus(402)->assertJsonPath('message', 'The starter plan cannot change the order of pages.');
    // A section moved to another page is new there.
    savePages([$home, [...$first, 'sections' => []], [...$second, 'sections' => $first['sections']]])
        ->assertStatus(402)->assertJsonPath('message', 'The starter plan cannot add sections.');
    savePages([[...$home, 'sections' => array_slice($home['sections'], 0, 8)], [...$first, 'sections' => [...$first['sections'], $home['sections'][8]]], $second])
        ->assertStatus(402)->assertJsonPath('message', 'The starter plan cannot remove default sections. Hide them instead.');
    savePages([$home, [...$first, 'sections' => []], $second])->assertOk();
    savePages([$home, $second])->assertOk();
    expect(pageIds())->toBe(['home', 'p_00000002']);
});

it('keeps pages beyond the limit after a downgrade, but adds no more', function () {
    $home = currentDraft()['draft']['pages'][0];
    savePages([$home, ...array_map(fn (int $n) => extraPage($n), range(1, 12))])->assertOk();
    $this->tenant->forceFill(['plan' => 'professional'])->save();
    $pages = currentDraft()['draft']['pages'];

    savePages([$pages[0], [...$pages[1], 'slug' => 'baru'], ...array_slice($pages, 2)])->assertOk();
    savePages([...array_slice(currentDraft()['draft']['pages'], 0, 12), extraPage(13)])->assertStatus(402)
        ->assertJsonPath('message', 'The professional plan has room for 10 extra pages.');
    savePages(array_slice(currentDraft()['draft']['pages'], 0, 12))->assertOk();
    expect(pageIds())->toHaveCount(12);
});

it('lets the Starter plan hide sections and remove only sections from a larger plan', function () {
    $this->tenant->forceFill(['plan' => 'starter'])->save();
    $sections = draftSections();
    $extra = ['id' => 's_0a1b2c3d', 'type' => 'cta', 'visible' => true];

    saveSections([...$sections, $extra])->assertStatus(402)->assertJsonPath('message', 'The starter plan cannot add sections.');
    saveSections(array_slice($sections, 1))->assertStatus(402)->assertJsonPath('message', 'The starter plan cannot remove default sections. Hide them instead.');
    saveSections([$sections[1], $sections[0], ...array_slice($sections, 2)])->assertStatus(402)->assertJsonPath('message', 'The starter plan cannot change the order of sections.');
    saveDraft(['pages.0.sections.0.visible' => false, 'template' => 'laras'])->assertOk()->assertJsonPath('data.draft.pages.0.sections.0.visible', false);

    // After a downgrade the sections of the larger plan stay, can still be edited, and can be removed.
    $this->tenant->forceFill(['plan' => 'professional'])->save();
    saveSections([...draftSections(), $extra, ['id' => 's_9z8y7x6w', 'type' => 'text', 'visible' => false]])->assertOk();
    $this->tenant->forceFill(['plan' => 'starter'])->save();
    $current = draftSections();
    saveDraft(['pages.0.sections.9.content.heading.id' => 'Pesan sekarang juga'])->assertOk();
    saveSections([...array_slice($current, 0, 9), $current[10], $current[9]])->assertStatus(402);
    // The same identifier with another type is a new section.
    saveSections([...array_slice($current, 0, 9), ['id' => 's_9z8y7x6w', 'type' => 'faq', 'visible' => false]])->assertStatus(402);
    saveSections(array_slice(draftSections(), 0, 10))->assertOk();
    expect(sectionIds())->toBe(['hero', 'about', 'units', 'gallery', 'amenities', 'location', 'rules', 'faq', 'contact', 's_0a1b2c3d'])
        ->and(ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'like', 'website.section%')->count())->toBe(0);
});

it('lets the Starter plan restore and publish a version arranged on a larger plan', function () {
    $this->tenant->forceFill(['plan' => 'business'])->save();
    $photo = websitePhoto();
    [$hero, $about] = draftSections();
    saveSections([[...$hero, 'content' => [...$hero['content'], 'photo' => $photo]], $about])->assertOk();
    publishWebsite()->assertOk();
    saveSections([...draftSections(), ['id' => 's_0a1b2c3d', 'type' => 'contact', 'visible' => true]])->assertOk();
    publishWebsite()->assertOk();

    $this->tenant->forceFill(['plan' => 'starter'])->save();
    $first = $this->getJson('/api/erp/website/versions')->json('data.1.id');
    $this->postJson("/api/erp/website/versions/{$first}/restore", ['revision' => currentDraft()['revision']])->assertOk();
    expect(sectionIds())->toBe(['hero', 'about']);
    publishWebsite()->assertOk()->assertJsonPath('data.published.number', 3);
    $this->deleteJson('/api/erp/website/draft', ['revision' => currentDraft()['revision']])->assertOk();
});

it('drops properties and units that no longer exist', function () {
    $gone = Property::factory()->for($this->tenant)->create(['slug' => 'lama', 'code' => 'LMA']);
    $elsewhere = Property::factory()->for($this->other)->create();
    $text = ['id' => 'Lima menit dari pasar.', 'en' => null];

    saveDraft([
        'properties' => [['id' => $this->property->ulid, 'directions' => $text], ['id' => $gone->ulid, 'directions' => $text], ['id' => $elsewhere->ulid, 'directions' => $text]],
        'unit_order' => [$this->unit, 999999],
        'pages.0.sections.2.content.property' => $elsewhere->ulid,
        'pages.0.sections.5.content.property' => strtolower($this->property->ulid),
    ])->assertOk()
        ->assertJsonPath('data.draft.properties.*.id', [$this->property->ulid, $gone->ulid])
        ->assertJsonPath('data.draft.properties.0.directions', $text)
        ->assertJsonPath('data.draft.properties.0.about', ['id' => null, 'en' => null])
        ->assertJsonPath('data.draft.unit_order', [$this->unit])
        ->assertJsonPath('data.draft.pages.0.sections.2.content.property', null)
        ->assertJsonPath('data.draft.pages.0.sections.5.content.property', $this->property->ulid);

    $gone->delete();
    expect(saveDraft(['brand.name' => 'Rumah Sawah Ubud'])->assertOk()->json('data.draft.properties.*.id'))->toBe([$this->property->ulid]);
});

it('publishes only a complete draft with ready photos, and makes those photos public', function () {
    publishWebsite(0)->assertJsonValidationErrors(['content.pages.0.sections.0.content.photo' => 'Fill this in before publishing.']);
    expect(Website::withoutGlobalScope(TenantScope::class)->count())->toBe(0);

    $photo = websitePhoto();
    Queue::fake();
    $waiting = websitePhoto();
    saveDraft(['pages.0.sections.0.content.photo' => $waiting])->assertOk()->assertJsonPath('data.media.0.status', 'processing');
    publishWebsite()->assertJsonValidationErrors(['content.pages.0.sections.0.content.photo' => 'This photo is not ready yet.']);

    saveDraft(['pages.0.sections.0.content.photo' => $photo, 'pages.0.sections.7.visible' => true])->assertOk();
    publishWebsite()->assertJsonValidationErrors(['content.pages.0.sections.7.content.items' => 'Add at least 1 before publishing.']);
    saveDraft(['pages.0.sections.7.visible' => false, 'pages.0.sections.0.content.title.id' => null])->assertOk();
    publishWebsite()->assertJsonValidationErrors(['content.pages.0.sections.0.content.title.id']);
    saveDraft(['pages.0.sections.0.content.title.id' => 'Tiga unit di tepi sawah'])->assertOk();

    expect(Media::withoutGlobalScope(TenantScope::class)->where('ulid', $photo)->value('is_public'))->toBeFalse();
    publishWebsite()->assertOk()
        ->assertJsonPath('data.published.number', 1)->assertJsonPath('data.published.published_by.id', $this->owner->ulid)
        ->assertJsonPath('data.unpublished_changes', 0)->assertJsonPath('data.media.0.id', $photo)
        ->assertJsonPath('data.media.0.is_public', true);
    Storage::disk(Media::PUBLIC_DISK)->assertExists("{$photo}/600.webp");
    expect(websiteLog('website.published')->new_values)->toBe(['version' => 1]);

    // A photo in the draft or in any version stays until neither uses it.
    $this->deleteJson("/api/erp/media/{$photo}")->assertConflict();
    $this->deleteJson("/api/erp/media/{$waiting}")->assertNoContent();
});

it('counts unpublished changes and moves the public photos to the new version', function () {
    [$first, $second] = [websitePhoto(), websitePhoto()];
    saveDraft(['pages.0.sections.0.content.photo' => $first])->assertOk();
    publishWebsite()->assertOk();

    saveDraft(['pages.0.sections.0.content.photo' => $second, 'brand.color' => '#1f5f3a', 'template' => 'pesisir'])->assertOk()
        ->assertJsonPath('data.unpublished_changes', 3)->assertJsonPath('data.published.number', 1);
    expect(websiteLog('website.template_changed'))->old_values->toBe(['template' => 'rimba'])->new_values->toBe(['template' => 'pesisir']);
    publishWebsite()->assertOk()->assertJsonPath('data.published.number', 2)->assertJsonPath('data.unpublished_changes', 0);

    $public = Media::withoutGlobalScope(TenantScope::class)->pluck('is_public', 'ulid');
    expect($public[$first])->toBeFalse()->and($public[$second])->toBeTrue();
    Storage::disk(Media::PUBLIC_DISK)->assertMissing("{$first}/600.webp");
});

it('restores an old version into the draft without changing that version', function () {
    $photo = websitePhoto();
    saveDraft(['pages.0.sections.0.content.photo' => $photo, 'pages.0.sections.0.content.title.id' => 'Versi satu'])->assertOk();
    publishWebsite()->assertOk();
    saveDraft(['pages.0.sections.0.content.title.id' => 'Versi dua'])->assertOk();
    publishWebsite()->assertOk();
    $versions = $this->getJson('/api/erp/website/versions')->assertOk()->assertJsonPath('data.*.number', [2, 1])->json('data');
    $revision = currentDraft()['revision'];

    $this->postJson("/api/erp/website/versions/{$versions[1]['id']}/restore", ['revision' => $revision - 1])->assertConflict();
    $this->postJson("/api/erp/website/versions/{$versions[1]['id']}/restore", ['revision' => $revision])->assertOk()
        ->assertJsonPath('data.revision', $revision + 1)->assertJsonPath('data.restored_from', 1)
        ->assertJsonPath('data.draft.pages.0.sections.0.content.title.id', 'Versi satu')->assertJsonPath('data.unpublished_changes', 1);
    expect(websiteLog('website.version_restored')->new_values)->toBe(['version' => 1]);

    saveDraft(['pages.0.sections.0.content.subtitle.id' => 'Diubah setelah disalin'])->assertOk()->assertJsonPath('data.restored_from', 1);
    publishWebsite()->assertOk()->assertJsonPath('data.published.number', 3)->assertJsonPath('data.published.restored_from', 1)->assertJsonPath('data.restored_from', null);
    $first = WebsiteVersion::withoutGlobalScope(TenantScope::class)->where('number', 1)->sole();
    expect($first->content['pages'][0]['sections'][0]['content']['subtitle']['id'])->toBeNull();

    // Each attempt runs in its own savepoint, so Postgres can go on after the first failure.
    expect(fn () => DB::transaction(fn () => DB::table('website_versions')->where('id', $first->id)->update(['number' => 9])))->toThrow(QueryException::class)
        ->and(WebsiteVersion::withoutGlobalScope(TenantScope::class)->whereKey($first->id)->value('number'))->toBe(1);
});

it('discards the draft back to the published version', function () {
    $this->deleteJson('/api/erp/website/draft', ['revision' => 0])->assertConflict();
    saveDraft(['pages.0.sections.0.content.photo' => websitePhoto()])->assertOk();
    $this->deleteJson('/api/erp/website/draft', ['revision' => 1])->assertConflict()->assertJsonPath('message', 'Nothing has been published yet.');
    publishWebsite()->assertOk();
    $revision = saveDraft(['brand.name' => 'Nama lain'])->assertOk()->assertJsonPath('data.unpublished_changes', 1)->json('data.revision');

    $this->deleteJson('/api/erp/website/draft', ['revision' => $revision - 1])->assertConflict();
    $this->deleteJson('/api/erp/website/draft', ['revision' => $revision])->assertOk()
        ->assertJsonPath('data.draft.brand.name', 'Rumah Sawah')->assertJsonPath('data.unpublished_changes', 0)->assertJsonPath('data.revision', $revision + 1);
    expect(websiteLog('website.draft_discarded')->new_values)->toBe(['version' => 1]);
});

it('lets only one of two editors with the same copy save or publish', function () {
    saveDraft(['brand.name' => 'Satu'], 0)->assertOk();
    saveDraft(['brand.name' => 'Dua'], 0)->assertConflict();
    publishWebsite(0)->assertConflict();

    expect(currentDraft()['draft']['brand']['name'])->toBe('Satu');
});

it('drops a unit deleted after the draft was saved when publishing', function () {
    $away = $this->postJson('/api/erp/units', ['name' => 'Kamar Pantai', 'slug' => 'kamar-pantai', 'base_price' => 1, 'property_id' => $this->property->ulid])->json('data.id');
    $revision = saveDraft(['pages.0.sections.0.content.photo' => websitePhoto(), 'unit_order' => [$away, $this->unit]])->assertOk()->json('data.revision');
    $this->deleteJson("/api/erp/units/{$away}")->assertNoContent();

    publishWebsite()->assertOk()->assertJsonPath('data.draft.unit_order', [$this->unit])->assertJsonPath('data.revision', $revision + 1);
    expect(WebsiteVersion::withoutGlobalScope(TenantScope::class)->sole()->content['unit_order'])->toBe([$this->unit]);
});

it('gives each permission its own part of the editor', function () {
    grantWebsiteRole(['website.view']);
    $this->getJson('/api/erp/website')->assertOk();
    $this->getJson('/api/erp/website/versions')->assertOk();
    saveDraft(['brand.name' => 'Staf'])->assertForbidden();

    Sanctum::actingAs($this->owner);
    grantWebsiteRole(['website.view', 'website.update']);
    saveDraft(['brand.name' => 'Staf', 'pages.0.sections.0.content.photo' => websitePhoto()])->assertOk();
    publishWebsite()->assertForbidden();

    Sanctum::actingAs($this->owner);
    grantWebsiteRole(['website.view', 'website.update', 'website.publish'], $this->property);
    $this->getJson('/api/erp/website')->assertForbidden();
    publishWebsite(1)->assertForbidden();

    Sanctum::actingAs($this->owner);
    grantWebsiteRole(['website.view', 'website.publish']);
    publishWebsite()->assertOk()->assertJsonPath('data.published.published_by.id', $this->staff->ulid);

    Sanctum::actingAs($this->owner);
    grantWebsiteRole(['units.view']);
    $this->getJson('/api/erp/website')->assertForbidden();
});

it('keeps each workspace to its own website', function () {
    saveDraft(['pages.0.sections.0.content.photo' => websitePhoto()])->assertOk();
    publishWebsite()->assertOk();
    $version = $this->getJson('/api/erp/website/versions')->json('data.0.id');
    $outsider = User::factory()->create();
    addWorkspaceMember($outsider, $this->other, 'owner');
    Sanctum::actingAs($outsider);
    $this->withHeader('X-Tenant', $this->other->slug);

    $this->getJson('/api/erp/website')->assertOk()->assertJsonPath('data.revision', 0)->assertJsonPath('data.published', null);
    $this->getJson('/api/erp/website/versions')->assertOk()->assertJsonPath('meta.total', 0);
    $this->postJson("/api/erp/website/versions/{$version}/restore", ['revision' => 0])->assertNotFound();
});

it('refuses content that is too large', function () {
    $draft = currentDraft()['draft'];
    $draft['padding'] = str_repeat('a', 1024 * 1024);

    $this->patchJson('/api/erp/website/draft', ['revision' => 0, 'content' => $draft])->assertStatus(413);
});

it('answers 404 for a version that does not exist', function () {
    $this->postJson('/api/erp/website/versions/01JQ8K9Z7V4M2T6W3N5X8Y1ABC/restore', ['revision' => 0])->assertNotFound();
});
