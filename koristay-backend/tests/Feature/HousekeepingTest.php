<?php

use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\MaintenanceReport;
use App\Models\Property;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\MaintenanceReported;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    // 14.00 in Bali on December 10.
    $this->travelTo('2026-12-10 06:00:00');
    Notification::fake();
    Storage::fake('local');
    $this->tenant = Tenant::factory()->create(['name' => 'Rumah Sawah']);
    $this->ubud = Property::factory()->for($this->tenant)->create(['timezone' => 'Asia/Makassar', 'check_in_time' => '14:00', 'check_out_time' => '12:00']);
    $this->canggu = Property::factory()->for($this->tenant)->create(['timezone' => 'Asia/Makassar']);
    $this->unit = Unit::factory()->for($this->tenant)->create(['name' => 'Suite Taman', 'property_id' => $this->ubud->id]);
    $this->owner = User::factory()->create(['name' => 'Made Suarsana']);
    addWorkspaceMember($this->owner, $this->tenant, 'owner');
    $this->cleaner = User::factory()->create(['name' => 'Luh Sari']);
    addWorkspaceMember($this->cleaner, $this->tenant, 'housekeeping');
    $this->desk = User::factory()->create(['name' => 'Komang Wira']);
    addWorkspaceMember($this->desk, $this->tenant, 'front_desk');
    $this->withHeader('X-Tenant', $this->tenant->slug);
    Sanctum::actingAs($this->cleaner);
});

function roomStay(string $from, string $until, string $status = 'confirmed', array $extra = []): Booking
{
    return Booking::factory()->create(['unit_id' => test()->unit->id, 'check_in' => $from, 'check_out' => $until, 'status' => $status, 'guest_name' => 'Sarah Mitchell', ...$extra]);
}

function room(?Unit $unit = null): array
{
    return test()->getJson('/api/erp/housekeeping?filter[unit_id]='.($unit ?? test()->unit)->id)->assertOk()->assertJsonCount(1, 'data')->json('data.0');
}

function setRoom(string $status, ?Unit $unit = null): TestResponse
{
    return test()->patchJson('/api/erp/housekeeping/'.($unit ?? test()->unit)->id, ['status' => $status]);
}

function reportDamage(array $extra = []): TestResponse
{
    return test()->post('/api/erp/maintenance-reports', ['unit_id' => test()->unit->id, 'description' => 'AC kurang dingin', ...$extra], ['Accept' => 'application/json']);
}

/** A fake upload takes its type from the name, a real one from the content. */
function realUpload(string $name, string $content): UploadedFile
{
    file_put_contents($path = tempnam(sys_get_temp_dir(), 'koristay'), $content);

    return new UploadedFile($path, $name, null, null, true);
}

function careLogs(): array
{
    return ActivityLog::withoutGlobalScope(TenantScope::class)->where(fn ($logs) => $logs->where('event', 'like', 'housekeeping.%')->orWhere('event', 'like', 'maintenance.%'))
        ->orderBy('id')->get(['event', 'old_values', 'new_values', 'user_id', 'property_id'])->all();
}

it('shows a new unit as ready', function () {
    expect(room())->toBe(['unit_id' => $this->unit->id, 'unit_name' => 'Suite Taman', 'property_id' => $this->ubud->ulid, 'timezone' => 'Asia/Makassar', 'check_in_time' => '14:00', 'check_out_time' => '12:00',
        'status' => 'ready', 'started_at' => null, 'cleaned_at' => null, 'updated_at' => null, 'updated_by' => null, 'guest' => null, 'next_stay' => null, 'open_reports' => 0]);
});

it('follows a stay from check-in to a clean room', function () {
    $booking = roomStay('2026-12-10', '2026-12-12');
    expect(room()['next_stay'])->toBe(['booking_id' => $booking->id, 'booking_code' => $booking->booking_code, 'guest_name' => 'Sarah Mitchell', 'status' => 'confirmed', 'check_in' => '2026-12-10', 'check_out' => '2026-12-12']);

    Sanctum::actingAs($this->desk);
    $this->postJson("/api/erp/bookings/{$booking->id}/check-in")->assertOk();
    expect(room())->toMatchArray(['status' => 'occupied', 'next_stay' => null, 'updated_by' => null, 'updated_at' => now()->toJSON()])
        ->and(room()['guest'])->toMatchArray(['booking_id' => $booking->id, 'check_out' => '2026-12-12', 'is_overdue' => false]);

    $this->travelTo('2026-12-12 03:00:00');
    $this->postJson("/api/erp/bookings/{$booking->id}/complete", ['reason' => 'Dibayar nanti'])->assertOk();
    expect(room())->toMatchArray(['status' => 'dirty', 'guest' => null]);

    Sanctum::actingAs($this->cleaner);
    setRoom('cleaning')->assertOk()->assertJsonPath('data.status', 'cleaning')->assertJsonPath('data.started_at', now()->toJSON())
        ->assertJsonPath('data.updated_by', ['id' => $this->cleaner->ulid, 'name' => 'Luh Sari']);
    $started = now()->toJSON();
    $this->travel(90)->minutes();
    setRoom('clean')->assertOk()->assertJsonPath('data.started_at', $started)->assertJsonPath('data.cleaned_at', now()->toJSON());
    $cleaned = now()->toJSON();
    $this->travel(1)->hour();
    setRoom('ready')->assertOk()->assertJsonPath('data.status', 'ready')->assertJsonPath('data.cleaned_at', $cleaned)->assertJsonPath('data.updated_at', now()->toJSON());
    setRoom('ready')->assertOk();

    $logs = careLogs();
    expect(array_map(fn ($log) => [$log->event, $log->old_values, $log->new_values, $log->user_id, $log->property_id], $logs))->toEqual([
        ['housekeeping.status_changed', ['unit' => $this->unit->id, 'status' => 'dirty'], ['unit' => $this->unit->id, 'status' => 'cleaning'], $this->cleaner->id, $this->ubud->id],
        ['housekeeping.status_changed', ['unit' => $this->unit->id, 'status' => 'cleaning'], ['unit' => $this->unit->id, 'status' => 'clean'], $this->cleaner->id, $this->ubud->id],
        ['housekeeping.status_changed', ['unit' => $this->unit->id, 'status' => 'clean'], ['unit' => $this->unit->id, 'status' => 'ready'], $this->cleaner->id, $this->ubud->id],
    ]);
});

it('lets staff clean on the last day before the check-out is recorded', function () {
    $booking = roomStay('2026-12-08', '2026-12-10');
    $booking->forceFill(['status' => 'checked_in'])->save();
    // 14.00, two hours late.
    expect(room())->toMatchArray(['status' => 'occupied'])->and(room()['guest']['is_overdue'])->toBeTrue();
    setRoom('cleaning')->assertOk()->assertJsonPath('data.status', 'cleaning')->assertJsonPath('data.guest.booking_id', $booking->id);
    // Undo brings the guest back.
    setRoom('dirty')->assertOk()->assertJsonPath('data.status', 'occupied')->assertJsonPath('data.started_at', null);
    setRoom('cleaning')->assertOk();
    setRoom('ready')->assertOk();

    Sanctum::actingAs($this->desk);
    $this->postJson("/api/erp/bookings/{$booking->id}/complete", ['reason' => 'Dibayar nanti'])->assertOk();
    // Recording the check-out late does not make the clean room dirty again.
    expect(room())->toMatchArray(['status' => 'ready', 'guest' => null]);
});

it('refuses to change a room while its guest stays longer', function () {
    roomStay('2026-12-09', '2026-12-11')->forceFill(['status' => 'checked_in'])->save();
    setRoom('ready')->assertConflict()->assertJsonPath('message', 'A guest is staying here until 2026-12-11.');
    // December 11 in Bali, still December 10 in UTC.
    $this->travelTo('2026-12-10 16:30:00');
    setRoom('cleaning')->assertOk();
});

it('counts a guest as late from the check-out time of the property', function (?string $time, string $now, bool $late) {
    $this->ubud->forceFill(['check_out_time' => $time])->save();
    roomStay('2026-12-08', '2026-12-10', 'checked_in');
    $this->travelTo($now);
    expect(room()['guest']['is_overdue'])->toBe($late);
})->with([
    'at 12.00' => ['12:00', '2026-12-10 04:00:00', false],
    'at 12.01' => ['12:00', '2026-12-10 04:01:00', true],
    'no time, same day' => [null, '2026-12-10 15:59:00', false],
    'no time, next day' => [null, '2026-12-10 16:01:00', true],
]);

it('keeps the starting time when cleaning resumes soon', function () {
    setRoom('cleaning')->assertOk();
    $started = now()->toJSON();
    $this->travel(30)->minutes();
    setRoom('ready')->assertOk();
    $this->travel(9)->minutes();
    setRoom('cleaning')->assertJsonPath('data.started_at', $started)->assertJsonPath('data.cleaned_at', null);
    setRoom('ready')->assertOk();
    $this->travel(11)->minutes();
    setRoom('cleaning')->assertJsonPath('data.started_at', now()->toJSON());
});

it('marks the new unit as used when a guest moves', function () {
    $other = Unit::factory()->for($this->tenant)->create(['property_id' => $this->ubud->id, 'max_guests' => 4]);
    // Cleaned before the guest came, so its times have to go.
    setRoom('cleaning', $other)->assertOk();
    setRoom('ready', $other)->assertOk();
    $booking = roomStay('2026-12-09', '2026-12-12');
    Sanctum::actingAs($this->desk);
    $this->postJson("/api/erp/bookings/{$booking->id}/check-in")->assertOk();
    $this->patchJson("/api/erp/bookings/{$booking->id}", ['unit_id' => $other->id])->assertOk();
    expect(room()['status'])->toBe('dirty')->and(room($other))->toMatchArray(['status' => 'occupied', 'started_at' => null, 'cleaned_at' => null, 'updated_by' => null]);

    // Changing something else does not touch the room.
    $this->travelTo('2026-12-12 03:00:00');
    Sanctum::actingAs($this->cleaner);
    setRoom('cleaning', $other)->assertOk();
    Sanctum::actingAs($this->desk);
    $this->patchJson("/api/erp/bookings/{$booking->id}", ['guest_name' => 'Sarah M.'])->assertOk();
    expect(room($other)['status'])->toBe('cleaning');
});

it('shows the next stay, also of a guest who is late', function () {
    roomStay('2026-12-06', '2026-12-08');
    $late = roomStay('2026-12-09', '2026-12-11');
    roomStay('2026-12-12', '2026-12-14', 'pending');
    roomStay('2026-12-11', '2026-12-12', 'cancelled');
    expect(room()['next_stay'])->toMatchArray(['booking_id' => $late->id, 'status' => 'confirmed']);
    // Units of another time zone have another today.
    $late->forceFill(['status' => 'completed'])->save();
    expect(room()['next_stay'])->toMatchArray(['check_in' => '2026-12-12', 'status' => 'pending']);
});

it('leaves out guests for staff who may not see bookings', function () {
    roomStay('2026-12-09', '2026-12-10', 'checked_in');
    roomStay('2026-12-12', '2026-12-14');
    Sanctum::actingAs($this->owner);
    $role = $this->postJson('/api/erp/roles', ['name' => 'Kebersihan', 'permissions' => ['housekeeping.view', 'housekeeping.update']])->assertCreated()->json('data.id');
    $member = TenantMember::withoutGlobalScope(TenantScope::class)->where('user_id', $this->cleaner->id)->sole();
    $this->putJson("/api/erp/staff/{$member->ulid}/roles", ['role_ids' => [$role]])->assertOk();
    Sanctum::actingAs($this->cleaner->fresh());

    $response = $this->getJson('/api/erp/housekeeping')->assertOk();
    expect($response->json('data.0.guest'))->toBe(['booking_id' => null, 'booking_code' => null, 'guest_name' => null, 'status' => 'checked_in', 'check_in' => '2026-12-09', 'check_out' => '2026-12-10', 'is_overdue' => true])
        ->and($response->json('data.0.next_stay.check_in'))->toBe('2026-12-12')
        ->and($response->getContent())->not->toContain('Sarah');
});

it('stores a report with a private photo and tells the owner', function () {
    $photo = UploadedFile::fake()->image('ac.png', 40, 30);
    $id = reportDamage(['photo' => $photo])->assertCreated()->assertJsonPath('data.status', 'open')->assertJsonPath('data.has_photo', true)->assertJsonPath('data.affects_guest', false)
        ->assertJsonPath('data.unit_name', 'Suite Taman')->assertJsonPath('data.property_id', $this->ubud->ulid)
        ->assertJsonPath('data.reported_by', ['id' => $this->cleaner->ulid, 'name' => 'Luh Sari'])->json('data.id');
    $report = MaintenanceReport::withoutGlobalScope(TenantScope::class)->sole();
    Storage::disk('local')->assertExists("maintenance/{$this->tenant->id}/{$id}.png");
    expect($report->toArray())->not->toHaveKey('photo_path')->and(room()['open_reports'])->toBe(1);

    $file = $this->get("/api/erp/maintenance-reports/{$id}/photo")->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($file->headers->get('Cache-Control'))->toContain('no-store')->and($file->streamedContent())->toBe($photo->getContent());

    Notification::assertSentTo($this->owner, function (MaintenanceReported $mail) {
        $message = $mail->toMail($this->owner);
        expect($message->subject)->toBe('Kerusakan di Suite Taman')
            ->and($message->introLines)->toContain('Luh Sari melaporkan kerusakan di unit Suite Taman (Rumah Sawah):', 'AC kurang dingin', 'Fotonya bisa dilihat di KoriStay.')
            ->and($message->introLines)->not->toContain('Kerusakan ini mengganggu tamu sekarang.');

        return true;
    });
    Notification::assertNotSentTo([$this->desk, $this->cleaner], MaintenanceReported::class);
    expect(careLogs())->toHaveCount(1)->and(careLogs()[0]->new_values)->toEqual(['unit' => $this->unit->id, 'affects_guest' => false]);
});

it('tells the front desk too when a guest is bothered', function () {
    reportDamage(['affects_guest' => '1'])->assertCreated()->assertJsonPath('data.affects_guest', true)->assertJsonPath('data.has_photo', false);
    Notification::assertSentTo([$this->owner, $this->desk], fn (MaintenanceReported $mail) => str_starts_with($mail->toMail($this->owner)->subject, 'Mengganggu tamu: kerusakan di'));
    Notification::assertNotSentTo($this->cleaner, MaintenanceReported::class);
});

it('emails only active staff of the property who can act on it', function () {
    $other = Tenant::factory()->create();
    addWorkspaceMember($foreign = User::factory()->create(), $other, 'front_desk');
    addWorkspaceMember($stranger = User::factory()->create(), $other, 'owner');
    $assigned = function (string $role, ?Property $property, array $state = []) {
        $user = User::factory()->create();
        $member = addWorkspaceMember($user, $this->tenant, $role);
        $member->forceFill(['property_access' => 'selected', ...$state])->save();
        if ($property) {
            DB::table('property_members')->insert(['tenant_id' => $this->tenant->id, 'tenant_member_id' => $member->id, 'property_id' => $property->id]);
        }

        return $user;
    };
    $here = $assigned('front_desk', $this->ubud);
    $elsewhere = $assigned('front_desk', $this->canggu);
    $gone = $assigned('front_desk', $this->ubud, ['status' => 'suspended']);
    $blocked = $assigned('front_desk', $this->ubud);
    $blocked->forceFill(['status' => 'suspended'])->save();
    // A front desk somewhere else, but only a cleaner here.
    $double = $assigned('housekeeping', $this->ubud);
    addWorkspaceMember($double, $other, 'front_desk');

    // The owner reports it, so only the others get an email.
    Sanctum::actingAs($this->owner);
    reportDamage(['affects_guest' => '1'])->assertCreated();
    Notification::assertSentTo([$here, $this->desk], MaintenanceReported::class);
    Notification::assertNotSentTo([$this->owner, $foreign, $stranger, $elsewhere, $gone, $blocked, $double, $this->cleaner], MaintenanceReported::class);
});

it('checks what is reported', function (Closure $input, string $field) {
    reportDamage($input())->assertUnprocessable()->assertJsonValidationErrors([$field]);
    expect(MaintenanceReport::withoutGlobalScope(TenantScope::class)->count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    'no description' => [fn () => ['description' => ''], 'description'],
    'long description' => [fn () => ['description' => str_repeat('a', 1001)], 'description'],
    'script as photo' => [fn () => ['photo' => realUpload('foto.png', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>')], 'photo'],
    'pdf' => [fn () => ['photo' => UploadedFile::fake()->create('foto.pdf', 10, 'application/pdf')], 'photo'],
    'large photo' => [fn () => ['photo' => UploadedFile::fake()->image('foto.jpg')->size(10241)], 'photo'],
    'someone else as reporter' => [fn () => ['reported_by' => 1], 'reported_by'],
    'unit of another workspace' => [fn () => ['unit_id' => Unit::factory()->create()->id], 'unit_id'],
]);

it('lets the owner settle a report and open it again', function () {
    reportDamage(['description' => 'Lampu mati'])->assertCreated();
    $this->travel(1)->hour();
    $id = reportDamage()->json('data.id');
    $this->postJson("/api/erp/maintenance-reports/{$id}/resolve")->assertForbidden();
    Sanctum::actingAs($this->owner);
    $this->postJson("/api/erp/maintenance-reports/{$id}/resolve")->assertOk()->assertJsonPath('data.status', 'resolved')
        ->assertJsonPath('data.resolved_by', ['id' => $this->owner->ulid, 'name' => 'Made Suarsana'])->assertJsonPath('data.resolved_at', now()->toJSON());
    $this->travel(1)->hour();
    $this->postJson("/api/erp/maintenance-reports/{$id}/resolve")->assertOk()->assertJsonPath('data.resolved_at', now()->subHour()->toJSON());
    expect(room()['open_reports'])->toBe(1);
    $this->getJson('/api/erp/maintenance-reports')->assertJsonCount(2, 'data')->assertJsonPath('data.0.description', 'Lampu mati')->assertJsonPath('data.1.id', $id);
    $this->getJson('/api/erp/maintenance-reports?filter[status]=open')->assertJsonCount(1, 'data')->assertJsonPath('data.0.description', 'Lampu mati');
    $this->getJson('/api/erp/maintenance-reports?filter[status]=resolved')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
    $this->postJson("/api/erp/maintenance-reports/{$id}/reopen")->assertOk()->assertJsonPath('data.status', 'open')->assertJsonPath('data.resolved_by', null);
    expect(array_column(careLogs(), 'event'))->toBe(['maintenance.reported', 'maintenance.reported', 'maintenance.resolved', 'maintenance.reopened']);
});

it('lets the front desk only look', function () {
    $id = reportDamage(['photo' => UploadedFile::fake()->image('ac.jpg')])->json('data.id');
    Sanctum::actingAs($this->desk);
    $this->getJson('/api/erp/housekeeping')->assertOk();
    $this->getJson('/api/erp/maintenance-reports')->assertOk()->assertJsonCount(1, 'data');
    $this->get("/api/erp/maintenance-reports/{$id}/photo")->assertOk();
    setRoom('ready')->assertForbidden();
    reportDamage()->assertForbidden();
    foreach (['resolve', 'reopen'] as $action) {
        $this->postJson("/api/erp/maintenance-reports/{$id}/{$action}")->assertForbidden();
    }

    Sanctum::actingAs($nobody = User::factory()->create());
    addWorkspaceMember($nobody, $this->tenant);
    foreach (['housekeeping', 'maintenance-reports', "maintenance-reports/{$id}/photo"] as $path) {
        $this->getJson("/api/erp/{$path}")->assertForbidden();
    }
});

it('stays within the properties and workspace of the person', function () {
    $away = Unit::factory()->for($this->tenant)->create(['property_id' => $this->canggu->id]);
    $loose = Unit::factory()->for($this->tenant)->create(['property_id' => null]);
    Sanctum::actingAs($this->owner);
    $this->getJson('/api/erp/housekeeping')->assertJsonCount(3, 'data')->assertJsonPath('data.2.timezone', 'Asia/Makassar')->assertJsonPath('data.2.property_id', null);
    $this->getJson("/api/erp/housekeeping?filter[property_id]={$this->canggu->ulid}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.unit_id', $away->id);
    reportDamage(['unit_id' => $loose->id])->assertCreated();
    $far = reportDamage(['unit_id' => $away->id, 'photo' => UploadedFile::fake()->image('ac.jpg')])->assertCreated()->json('data.id');
    $near = reportDamage()->json('data.id');
    $this->getJson("/api/erp/maintenance-reports?filter[property_id]={$this->canggu->ulid}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $far);
    $this->getJson("/api/erp/maintenance-reports?filter[unit_id]={$this->unit->id}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $near);

    $role = $this->postJson('/api/erp/roles', ['name' => 'Manajer', 'permissions' => ['housekeeping.view', 'housekeeping.update', 'housekeeping.resolve']])->assertCreated()->json('data.id');
    $member = TenantMember::withoutGlobalScope(TenantScope::class)->where('user_id', $this->cleaner->id)->sole();
    $this->putJson("/api/erp/staff/{$member->ulid}/roles", ['role_ids' => [$role]])->assertOk();
    $this->putJson("/api/erp/staff/{$member->ulid}/properties", ['property_access' => 'selected', 'property_ids' => [$this->ubud->ulid]])->assertOk();
    Sanctum::actingAs($this->cleaner->fresh());
    $this->getJson('/api/erp/housekeeping')->assertJsonCount(1, 'data')->assertJsonPath('data.0.unit_id', $this->unit->id);
    $this->getJson('/api/erp/maintenance-reports')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $near);
    setRoom('dirty', $away)->assertNotFound();
    reportDamage(['unit_id' => $away->id])->assertJsonValidationErrors(['unit_id']);
    $this->getJson("/api/erp/maintenance-reports/{$far}/photo")->assertNotFound();
    $this->postJson("/api/erp/maintenance-reports/{$far}/resolve")->assertNotFound();

    $other = Tenant::factory()->create();
    addWorkspaceMember($this->owner, $other, 'owner');
    Sanctum::actingAs($this->owner);
    $this->withHeader('X-Tenant', $other->slug);
    $this->getJson('/api/erp/housekeeping')->assertJsonCount(0, 'data');
    $this->getJson('/api/erp/maintenance-reports')->assertJsonCount(0, 'data');
    setRoom('dirty')->assertNotFound();
    $this->getJson("/api/erp/maintenance-reports/{$near}/photo")->assertNotFound();
});

it('removes the photos of a deleted unit', function () {
    $id = reportDamage(['photo' => UploadedFile::fake()->image('ac.jpg')])->json('data.id');
    setRoom('dirty')->assertOk();
    Sanctum::actingAs($this->owner);
    $this->deleteJson("/api/erp/units/{$this->unit->id}")->assertNoContent();
    Storage::disk('local')->assertMissing("maintenance/{$this->tenant->id}/{$id}.jpg");
    expect(MaintenanceReport::withoutGlobalScope(TenantScope::class)->count())->toBe(0);
});

it('answers a report without a photo or a wrong status', function () {
    $id = reportDamage()->json('data.id');
    $this->getJson("/api/erp/maintenance-reports/{$id}/photo")->assertNotFound();
    setRoom('occupied')->assertJsonValidationErrors(['status']);
    $this->patchJson("/api/erp/housekeeping/{$this->unit->id}", ['status' => 'ready', 'updated_by' => 1])->assertJsonValidationErrors(['updated_by']);
    $this->getJson('/api/erp/maintenance-reports?filter[status]=salah')->assertUnprocessable();
});

it('locks the workspace before it marks a room as used', function () {
    $booking = roomStay('2026-12-10', '2026-12-12');
    DB::enableQueryLog();
    DB::transaction(fn () => $booking->forceFill(['status' => 'checked_in'])->save());
    $queries = collect(DB::getQueryLog())->pluck('query');
    $lock = $queries->search(fn (string $query) => str_contains($query, 'from "tenants"') && str_ends_with($query, 'for update'));
    $read = $queries->search(fn (string $query) => str_contains($query, 'from "housekeeping_statuses"'));

    expect($lock)->toBeInt()->toBeLessThan($read);
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'SQLite has no row locks.');
