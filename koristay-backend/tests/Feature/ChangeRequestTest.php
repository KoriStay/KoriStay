<?php

use App\Models\ActivityLog;
use App\Models\ChangeRequest;
use App\Models\Media;
use App\Models\Property;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\ChangeRequested;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-10 06:00:00');
    Notification::fake();
    $this->tenant = Tenant::factory()->create(['name' => 'Rumah Sawah', 'email' => 'halo@rumahsawah.test', 'phone' => '+6281234567890']);
    $this->ubud = Property::factory()->for($this->tenant)->create(['name' => 'Ubud']);
    $this->canggu = Property::factory()->for($this->tenant)->create(['name' => 'Canggu']);
    $this->unit = Unit::factory()->for($this->tenant)->create(['name' => 'Suite Taman', 'property_id' => $this->ubud->id]);
    $this->owner = User::factory()->create(['name' => 'Made Suarsana']);
    addWorkspaceMember($this->owner, $this->tenant, 'owner');
    $this->desk = User::factory()->create(['name' => 'Komang Wira']);
    addWorkspaceMember($this->desk, $this->tenant, 'front_desk');
    $this->withHeader('X-Tenant', $this->tenant->slug);
    Sanctum::actingAs($this->desk);
});

function askChange(array $extra = []): TestResponse
{
    return test()->postJson('/api/erp/change-requests', ['area' => 'price', 'unit_id' => test()->unit->id, 'body' => 'Tutup untuk ganti AC', ...$extra]);
}

function answerChange(string $id, string $answer, array $body = []): TestResponse
{
    return test()->postJson("/api/erp/change-requests/{$id}/{$answer}", $body);
}

/** @return list<string> */
function changeIds(string $query = ''): array
{
    return test()->getJson("/api/erp/change-requests{$query}")->assertOk()->json('data.*.id');
}

/** A member with a role of their own, in every property or only in some. */
function memberWith(array $permissions, Property ...$properties): User
{
    static $n = 0;
    $before = auth()->user();
    $member = addWorkspaceMember($user = User::factory()->create(), test()->tenant);
    Sanctum::actingAs(test()->owner);
    $role = test()->postJson('/api/erp/roles', ['name' => 'Peran '.++$n, 'permissions' => $permissions])->assertCreated()->json('data.id');
    test()->putJson("/api/erp/staff/{$member->ulid}/roles", ['role_ids' => [$role]])->assertOk();
    if ($properties) {
        test()->putJson("/api/erp/staff/{$member->ulid}/properties", ['property_access' => 'selected', 'property_ids' => array_map(fn ($property) => $property->ulid, $properties)])->assertOk();
    }
    Sanctum::actingAs($before);

    return $user;
}

function requestLogs(): array
{
    return ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'like', 'request.%')->orderBy('id')->get()->all();
}

it('sends a request to the owner and shows the answer to the sender', function () {
    $sent = askChange(['start_date' => '2026-12-28', 'end_date' => '2026-12-29'])->assertCreated();
    $id = $sent->json('data.id');
    expect($sent->json('data'))->toBe([
        'id' => $id, 'area' => 'price', 'status' => 'open', 'unit_id' => $this->unit->id, 'unit_name' => 'Suite Taman', 'property_id' => $this->ubud->ulid,
        'start_date' => '2026-12-28', 'end_date' => '2026-12-29', 'body' => 'Tutup untuk ganti AC', 'requested_by' => ['id' => $this->desk->ulid, 'name' => 'Komang Wira'],
        'created_at' => now()->toJSON(), 'reply' => null, 'closed_by' => null, 'closed_at' => null, 'can_answer' => false, 'can_cancel' => true,
    ]);
    Notification::assertSentTo($this->owner, function (ChangeRequested $mail) {
        $message = $mail->toMail($this->owner);
        expect($message->subject)->toBe('Komang Wira minta perubahan harga')
            ->and($message->introLines)->toContain('Komang Wira minta perubahan harga di Rumah Sawah.', 'Unit: Suite Taman', 'Tanggal: 28 Desember 2026 sampai 29 Desember 2026', 'Tutup untuk ganti AC');

        return true;
    });
    Notification::assertNotSentTo($this->desk, ChangeRequested::class);

    Sanctum::actingAs($this->owner);
    $this->getJson('/api/erp/change-requests?filter[status]=open&per_page=1')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.can_answer', true)->assertJsonPath('data.0.can_cancel', false);
    $this->travel(1)->hour();
    answerChange($id, 'done', ['reply' => 'Sudah ditutup'])->assertOk()->assertJsonPath('data.status', 'done')->assertJsonPath('data.can_answer', false);
    answerChange($id, 'reject', ['reply' => 'Tidak jadi'])->assertConflict();

    Sanctum::actingAs($this->desk);
    $this->getJson('/api/erp/change-requests')->assertJsonPath('data.0.reply', 'Sudah ditutup')->assertJsonPath('data.0.closed_by', ['id' => $this->owner->ulid, 'name' => 'Made Suarsana'])
        ->assertJsonPath('data.0.closed_at', now()->toJSON())->assertJsonPath('data.0.can_cancel', false);
    answerChange($id, 'cancel')->assertConflict();

    $logs = requestLogs();
    expect(array_map(fn ($log) => [$log->event, $log->new_values, $log->user_id, $log->property_id], $logs))->toEqual([
        ['request.created', ['area' => 'price', 'unit' => $this->unit->id], $this->desk->id, $this->ubud->id],
        ['request.done', ['area' => 'price', 'unit' => $this->unit->id], $this->owner->id, $this->ubud->id],
    ]);
    Sanctum::actingAs($this->owner);
    $this->getJson('/api/erp/activity-logs')->assertJsonPath('data.0.subject', ['type' => 'change_request', 'id' => $id]);
});

it('needs a reason to reject', function () {
    $id = askChange()->json('data.id');
    Sanctum::actingAs($this->owner);
    answerChange($id, 'reject')->assertJsonValidationErrors(['reply']);
    answerChange($id, 'reject', ['reply' => str_repeat('a', 1001)])->assertJsonValidationErrors(['reply']);
    answerChange($id, 'reject', ['reply' => 'Tamu sudah memesan', 'status' => 'done'])->assertJsonValidationErrors(['status']);
    answerChange($id, 'reject', ['reply' => 'Tamu sudah memesan'])->assertOk()->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.reply', 'Tamu sudah memesan');
});

it('lets only the sender cancel', function () {
    $id = askChange()->json('data.id');
    answerChange($id, 'done')->assertForbidden();
    answerChange($id, 'reject', ['reply' => 'Tidak'])->assertForbidden();
    Sanctum::actingAs($this->owner);
    answerChange($id, 'cancel')->assertForbidden();
    Sanctum::actingAs($this->desk);
    answerChange($id, 'cancel', ['reply' => 'Tidak jadi'])->assertJsonValidationErrors(['reply']);
    answerChange($id, 'cancel')->assertOk()->assertJsonPath('data.status', 'cancelled');
    expect(array_column(requestLogs(), 'event'))->toBe(['request.created', 'request.cancelled']);
});

it('checks a request', function (array $input, string $field) {
    askChange($input)->assertUnprocessable()->assertJsonValidationErrors([$field]);
    expect(ChangeRequest::withoutGlobalScope(TenantScope::class)->count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    'no text' => [['body' => ''], 'body'],
    'long text' => [['body' => str_repeat('a', 2001)], 'body'],
    'unknown area' => [['area' => 'message'], 'area'],
    'one date' => [['start_date' => '2026-12-28'], 'end_date'],
    'dates in the wrong order' => [['start_date' => '2026-12-28', 'end_date' => '2026-12-27'], 'end_date'],
    'dates for something else' => [['area' => 'unit', 'start_date' => '2026-12-28', 'end_date' => '2026-12-28'], 'start_date'],
    'room without a unit' => [['area' => 'housekeeping', 'unit_id' => null], 'unit_id'],
    'website of a unit' => [['area' => 'website'], 'unit_id'],
    'unknown unit' => [['unit_id' => 999999], 'unit_id'],
    'another sender' => [['requested_by' => 1], 'requested_by'],
    'already done' => [['status' => 'done'], 'status'],
]);

it('lets staff ask only about what they may look at', function () {
    askChange(['area' => 'website', 'unit_id' => null])->assertForbidden();
    askChange(['area' => 'housekeeping'])->assertCreated();
    askChange(['area' => 'amenity', 'unit_id' => null])->assertCreated()->assertJsonPath('data.unit_name', null)->assertJsonPath('data.property_id', null);

    Sanctum::actingAs(memberWith(['website.view']));
    askChange()->assertForbidden();
    askChange(['area' => 'housekeeping'])->assertForbidden();
    askChange(['area' => 'website', 'unit_id' => null])->assertCreated();
    askChange(['area' => 'website', 'unit_id' => null])->assertConflict();

    Sanctum::actingAs(memberWith(['units.view'], $this->canggu));
    askChange()->assertJsonValidationErrors(['unit_id']);
});

it('brings each request to those who can make the change', function (string $area, string $permission) {
    $handler = memberWith([$permission]);
    $here = memberWith([$permission], $this->ubud);
    $elsewhere = memberWith([$permission], $this->canggu);
    $other = memberWith(['bookings.view', ...array_diff(['units.view', 'units.update', 'housekeeping.view', 'housekeeping.update', 'housekeeping.resolve', 'website.publish'], [$permission])]);
    $id = askChange(['area' => $area])->assertCreated()->json('data.id');

    Notification::assertSentTo([$this->owner, $handler, $here], ChangeRequested::class);
    Notification::assertNotSentTo([$elsewhere, $other, $this->desk], ChangeRequested::class);
    foreach ([$elsewhere, $other] as $user) {
        Sanctum::actingAs($user);
        expect(changeIds())->toBe([]);
        answerChange($id, 'done')->assertNotFound();
    }
    Sanctum::actingAs($handler);
    expect(changeIds())->toBe([$id]);
    Sanctum::actingAs($here);
    expect(changeIds())->toBe([$id]);
    answerChange($id, 'done')->assertOk()->assertJsonPath('data.closed_by.id', $here->ulid);
})->with([['price', 'units.update'], ['unit', 'units.update'], ['amenity', 'units.update'], ['housekeeping', 'housekeeping.resolve']]);

it('keeps requests about no unit for staff of every property', function () {
    $all = memberWith(['units.update']);
    $some = memberWith(['units.update', 'units.view'], $this->ubud);
    $id = askChange(['unit_id' => null])->json('data.id');
    Notification::assertSentTo($all, ChangeRequested::class);
    Notification::assertNotSentTo($some, ChangeRequested::class);
    Sanctum::actingAs($some);
    expect(changeIds())->toBe([]);
    answerChange($id, 'done')->assertNotFound();
    // Their own they always see.
    $own = askChange(['unit_id' => null])->json('data.id');
    expect(changeIds())->toBe([$own]);
    $this->getJson('/api/erp/change-requests')->assertJsonPath('data.0.can_answer', false)->assertJsonPath('data.0.can_cancel', true);
    answerChange($own, 'done')->assertForbidden();
});

it('closes website requests when the website is published', function () {
    Storage::fake(Media::DISK);
    Storage::fake(Media::PUBLIC_DISK);
    $editor = memberWith(['website.view', 'website.update']);
    Sanctum::actingAs($editor);
    $id = askChange(['area' => 'website', 'unit_id' => null, 'body' => 'Foto utama dan urutan unit'])->assertCreated()->assertJsonPath('data.can_answer', false)->json('data.id');
    // Someone else may ask as well.
    Sanctum::actingAs(memberWith(['website.view']));
    $refused = askChange(['area' => 'website', 'unit_id' => null])->assertCreated()->json('data.id');
    Sanctum::actingAs($this->owner);
    answerChange($refused, 'reject', ['reply' => 'Fotonya belum siap'])->assertOk();
    Notification::assertSentTo($this->owner, fn (ChangeRequested $mail) => $mail->toMail($this->owner)->subject === $editor->name.' minta website diterbitkan');
    Sanctum::actingAs($this->desk);
    $price = askChange()->json('data.id');

    Sanctum::actingAs($this->owner);
    answerChange($id, 'done')->assertConflict();
    $photo = $this->post('/api/erp/media', ['file' => UploadedFile::fake()->image('sawah.jpg', 600, 400), 'alt_id' => 'Sawah'], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
    $website = $this->getJson('/api/erp/website')->json('data');
    // An incomplete website is not published, so the request stays open.
    $this->postJson('/api/erp/website/publish', ['revision' => $website['revision']])->assertUnprocessable();
    expect(changeIds('?filter[status]=open'))->toBe([$price, $id]);
    data_set($website['draft'], 'pages.0.sections.0.content.photo', $photo);
    $revision = $this->patchJson('/api/erp/website/draft', ['revision' => $website['revision'], 'content' => $website['draft']])->assertOk()->json('data.revision');
    $this->postJson('/api/erp/website/publish', ['revision' => $revision])->assertOk();

    $this->getJson('/api/erp/change-requests?filter[status]=done')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.closed_by.id', $this->owner->ulid);
    expect(changeIds('?filter[status]=open'))->toBe([$price])->and(changeIds('?filter[status]=rejected'))->toBe([$refused])
        ->and(array_column(requestLogs(), 'event'))->toBe(['request.created', 'request.created', 'request.rejected', 'request.created', 'request.done']);
    Sanctum::actingAs($editor);
    askChange(['area' => 'website', 'unit_id' => null])->assertCreated();
});

it('lists open requests first and filters', function () {
    $first = askChange()->json('data.id');
    $second = askChange(['area' => 'amenity'])->json('data.id');
    $third = askChange(['area' => 'amenity', 'unit_id' => null])->json('data.id');
    answerChange($third, 'cancel')->assertOk();
    expect(changeIds())->toBe([$second, $first, $third])
        ->and(changeIds('?filter[area]=amenity'))->toBe([$second, $third])
        ->and(changeIds("?filter[unit_id]={$this->unit->id}"))->toBe([$second, $first])
        ->and(changeIds('?filter[status]=cancelled'))->toBe([$third]);
    Sanctum::actingAs($this->owner);
    $own = askChange()->json('data.id');
    // Nobody is told about their own request.
    Notification::assertSentToTimes($this->owner, ChangeRequested::class, 3);
    expect(changeIds('?filter[mine]=1'))->toBe([$own])->and(changeIds('?filter[mine]=0'))->toHaveCount(4);
    $this->getJson('/api/erp/change-requests?filter[status]=salah')->assertUnprocessable();
});

it('stays within the workspace', function () {
    $id = askChange()->json('data.id');
    $other = Tenant::factory()->create();
    addWorkspaceMember($this->desk, $other, 'front_desk');
    addWorkspaceMember($this->owner, $other, 'owner');
    $this->withHeader('X-Tenant', $other->slug);
    foreach ([$this->desk, $this->owner] as $user) {
        Sanctum::actingAs($user);
        expect(changeIds())->toBe([]);
        answerChange($id, 'cancel')->assertNotFound();
        askChange()->assertJsonValidationErrors(['unit_id']);
    }
    $this->app['auth']->forgetGuards();
    $this->getJson('/api/erp/change-requests')->assertUnauthorized();
});

it('limits how many requests someone sends', function () {
    for ($i = 0; $i < 10; $i++) {
        askChange()->assertCreated();
    }
    askChange()->assertStatus(429);
});
