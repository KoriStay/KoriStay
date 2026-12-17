<?php

use App\Actions\Booking\CancelExpiredPendingBookings;
use App\Actions\Tenancy\SeedDefaultRoles;
use App\Models\ActivityLog;
use App\Models\BankAccount;
use App\Models\Booking;
use App\Models\Property;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\TransferProof;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\GuestBookingUpdate;
use App\Notifications\GuestProofRejected;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-01 03:00:00');
    Storage::fake(TransferProof::DISK);
    Notification::fake();
    $this->tenant = Tenant::factory()->create(['name' => 'Villa Pagi', 'slug' => 'villa-pagi', 'currency_code' => 'IDR']);
    $this->other = Tenant::factory()->create(['slug' => 'villa-lain']);
    $this->owner = User::factory()->create();
    addWorkspaceMember($this->owner, $this->tenant, 'owner');
    $this->staff = User::factory()->create();
    $this->member = TenantMember::factory()->for($this->tenant)->for($this->staff)->create();
    SeedDefaultRoles::run($this->tenant);
    $property = Property::factory()->for($this->tenant)->create(['name' => 'Rumah Sorong', 'timezone' => 'Asia/Jayapura']);
    $this->unit = Unit::factory()->for($this->tenant)->create(['name' => 'Kamar Laut', 'base_price' => 500000]);
    $this->unit->property()->associate($property)->save();
    app()->forgetInstance(TenantContext::class);
    $this->withHeader('X-Tenant', 'villa-pagi');
    Sanctum::actingAs($this->owner);
    $this->path = '/api/erp/bank-accounts';
});

/**
 * @param  array<string, mixed>  $overrides
 */
function addBankAccount(array $overrides = []): TestResponse
{
    return test()->postJson(test()->path, [
        'bank_name' => 'BCA', 'account_number' => '7710 2238 41', 'account_holder' => 'PT Rumah Sawah', ...$overrides,
    ]);
}

/**
 * @param  array<string, mixed>  $overrides
 */
function bookForTransfer(array $overrides = []): TestResponse
{
    return test()->postJson('/api/public/bookings', [
        'unit_id' => test()->unit->id, 'check_in' => '2026-12-10', 'check_out' => '2026-12-12', 'guests' => 1,
        'guest_name' => 'Ayu', 'guest_email' => 'ayu@example.com', 'guest_phone' => '+6281234567890', ...$overrides,
    ]);
}

function lookUpTransfer(string $code): TestResponse
{
    return test()->postJson('/api/public/bookings/lookup', ['booking_code' => $code, 'guest_email' => 'ayu@example.com'])->assertOk();
}

function grantSettingsPermissions(string ...$permissions): void
{
    $id = test()->postJson('/api/erp/roles', ['name' => 'Manajer', 'permissions' => $permissions])->assertCreated()->json('data.id');
    $staff = '/api/erp/staff/'.test()->member->ulid;
    test()->putJson($staff.'/roles', ['role_ids' => [$id]])->assertOk();
    test()->putJson($staff.'/properties', ['property_access' => 'all'])->assertOk();
    Sanctum::actingAs(test()->staff);
}

const GUEST_ACCOUNT = ['bank_name' => 'BCA', 'account_number' => '7710223841', 'account_holder' => 'PT Rumah Sawah'];

it('lets the owner list, add, change and remove accounts', function () {
    $this->getJson($this->path)->assertOk()->assertExactJson(['data' => []]);

    $id = addBankAccount()->assertCreated()->assertJsonPath('data.bank_name', 'BCA')->assertJsonPath('data.account_number', '7710223841')
        ->assertJsonPath('data.account_holder', 'PT Rumah Sawah')->assertJsonMissingPath('data.tenant_id')->json('data.id');
    expect(str($id)->isUlid())->toBeTrue();
    addBankAccount(['bank_name' => 'Mandiri', 'account_number' => '0450-0118.8229'])->assertCreated()->assertJsonPath('data.account_number', '045001188229');

    $this->patchJson("{$this->path}/{$id}", ['account_number' => '7710 2238 42'])->assertOk()
        ->assertJsonPath('data.account_number', '7710223842')->assertJsonPath('data.bank_name', 'BCA');
    $this->getJson($this->path)->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', $id)->assertJsonPath('data.1.bank_name', 'Mandiri');
    $this->deleteJson("{$this->path}/{$id}")->assertNoContent();
    $this->getJson($this->path)->assertJsonCount(1, 'data');
});

it('logs every change with the bank and the last digits only', function () {
    $id = addBankAccount()->assertCreated()->json('data.id');
    $this->patchJson("{$this->path}/{$id}", ['bank_name' => 'BNI', 'account_number' => '9900112233'])->assertOk();
    $this->patchJson("{$this->path}/{$id}", ['bank_name' => 'BNI'])->assertOk();
    $this->deleteJson("{$this->path}/{$id}")->assertNoContent();

    $logs = ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'like', 'bank_account.%')->orderBy('id')->get();
    expect($logs->pluck('event')->all())->toBe(['bank_account.created', 'bank_account.updated', 'bank_account.deleted'])
        ->and($logs[0]->old_values)->toBeNull()->and($logs[0]->new_values)->toEqual(['bank_name' => 'BCA', 'account_ending' => '3841'])
        ->and($logs[1]->old_values)->toEqual(['bank_name' => 'BCA', 'account_ending' => '3841'])
        ->and($logs[1]->new_values)->toEqual(['bank_name' => 'BNI', 'account_ending' => '2233'])
        ->and($logs[1]->metadata['fields'])->toEqualCanonicalizing(['bank_name', 'account_number'])
        ->and($logs[2]->old_values)->toEqual(['bank_name' => 'BNI', 'account_ending' => '2233'])
        ->and($logs->pluck('user_id')->unique()->all())->toBe([$this->owner->id])
        ->and(json_encode($logs))->not->toContain('7710223841')->not->toContain('9900112233')->not->toContain('Rumah Sawah');
});

it('lets only the owner decide where guests send their money', function () {
    $id = addBankAccount()->assertCreated()->json('data.id');
    $refused = function () use ($id) {
        addBankAccount(['bank_name' => 'Penipu'])->assertForbidden();
        test()->patchJson(test()->path."/{$id}", ['account_number' => '1111111111'])->assertForbidden();
        test()->deleteJson(test()->path."/{$id}")->assertForbidden();
    };

    grantSettingsPermissions('settings.view', 'settings.update');
    $this->getJson($this->path)->assertOk()->assertJsonCount(1, 'data');
    $refused();

    Sanctum::actingAs(User::factory()->create(['is_super_admin' => true]));
    $this->getJson($this->path)->assertOk()->assertJsonCount(1, 'data');
    $refused();

    expect(BankAccount::withoutGlobalScope(TenantScope::class)->sole()->only(['bank_name', 'account_number']))
        ->toBe(['bank_name' => 'BCA', 'account_number' => '7710223841']);
});

it('hides accounts from staff without settings.view', function () {
    grantSettingsPermissions('bookings.view', 'payments.view');

    $this->getJson($this->path)->assertForbidden();
    addBankAccount()->assertForbidden();
});

it('keeps accounts inside their workspace', function () {
    $id = addBankAccount()->assertCreated()->json('data.id');
    $this->getJson($this->path, ['X-Tenant' => 'villa-lain'])->assertForbidden();

    $stranger = User::factory()->create();
    addWorkspaceMember($stranger, $this->other, 'owner');
    Sanctum::actingAs($stranger);
    $this->withHeader('X-Tenant', 'villa-lain');
    $this->getJson($this->path)->assertOk()->assertJsonCount(0, 'data');
    $this->patchJson("{$this->path}/{$id}", ['account_number' => '1111111111'])->assertNotFound();
    $this->deleteJson("{$this->path}/{$id}")->assertNotFound();
    addBankAccount(['tenant_id' => $this->tenant->id])->assertJsonValidationErrors(['tenant_id']);

    $this->flushHeaders()->getJson($this->path)->assertForbidden();
});

it('validates accounts and keeps the list short', function () {
    $this->postJson($this->path, [])->assertJsonValidationErrors(['bank_name', 'account_number', 'account_holder']);
    addBankAccount(['account_number' => '12345'])->assertJsonValidationErrors(['account_number']);
    addBankAccount(['account_number' => str_repeat('1', 21)])->assertJsonValidationErrors(['account_number']);
    addBankAccount(['account_number' => '77102238AB'])->assertJsonValidationErrors(['account_number']);
    addBankAccount(['account_number' => 7710223841])->assertJsonValidationErrors(['account_number']);
    addBankAccount(['account_number' => ['7710223841']])->assertJsonValidationErrors(['account_number']);
    addBankAccount(['bank_name' => 'www.bank-palsu.com', 'account_holder' => 'Lihat https://contoh.com'])->assertJsonValidationErrors(['bank_name', 'account_holder']);
    addBankAccount(['bank_name' => str_repeat('a', 101)])->assertJsonValidationErrors(['bank_name']);

    $id = addBankAccount()->assertCreated()->json('data.id');
    $this->patchJson("{$this->path}/{$id}", [])->assertJsonValidationErrors(['bank_account']);
    $this->patchJson("{$this->path}/{$id}", ['account_holder' => ''])->assertJsonValidationErrors(['account_holder']);
    foreach (range(2, 5) as $number) {
        addBankAccount(['account_number' => '77102238'.$number.'0'])->assertCreated();
    }
    addBankAccount()->assertStatus(409);
    $this->patchJson("{$this->path}/{$id}", ['account_holder' => 'Made'])->assertOk();
    expect(BankAccount::withoutGlobalScope(TenantScope::class)->count())->toBe(5);
});

it('shows guests where to transfer only while their transfer still helps', function () {
    addBankAccount()->assertCreated();
    BankAccount::forceCreate(['tenant_id' => $this->other->id, 'bank_name' => 'BRI', 'account_number' => '123456789012345', 'account_holder' => 'Tenant lain']);
    $booking = bookForTransfer()->assertCreated()->assertJsonPath('data.bank_accounts', [GUEST_ACCOUNT])
        ->assertJsonPath('data.timezone', 'Asia/Jayapura')->assertJsonPath('data.expires_at', '2026-12-01T04:00:00.000000Z')->json('data');
    $code = $booking['booking_code'];
    lookUpTransfer($code)->assertJsonPath('data.bank_accounts', [GUEST_ACCOUNT])->assertJsonPath('data.timezone', 'Asia/Jayapura');

    $this->post('/api/public/bookings/transfer-proof', ['booking_code' => $code, 'guest_email' => 'ayu@example.com', 'file' => UploadedFile::fake()->image('bukti.jpg')], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('data.bank_accounts', []);
    lookUpTransfer($code)->assertJsonPath('data.bank_accounts', []);

    $proof = TransferProof::withoutGlobalScope(TenantScope::class)->sole();
    $this->postJson("/api/erp/transfer-proofs/{$proof->ulid}/reject", ['reason' => 'unreadable'])->assertOk();
    lookUpTransfer($code)->assertJsonPath('data.bank_accounts', [GUEST_ACCOUNT]);

    $this->travel(61)->minutes();
    lookUpTransfer($code)->assertJsonPath('data.status', 'pending')->assertJsonPath('data.bank_accounts', []);
    expect(CancelExpiredPendingBookings::run())->toBe(1);
    lookUpTransfer($code)->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.bank_accounts', []);
});

it('stops showing accounts once staff confirm the booking, and never adds them to staff responses', function () {
    addBankAccount()->assertCreated();
    $code = bookForTransfer()->assertCreated()->json('data.booking_code');
    $id = Booking::withoutGlobalScope(TenantScope::class)->sole()->id;

    foreach (["/api/erp/bookings/{$id}", '/api/erp/bookings'] as $path) {
        expect($this->getJson($path)->assertOk()->getContent())->not->toContain('bank_accounts')->not->toContain('7710223841');
    }
    $this->postJson("/api/erp/bookings/{$id}/confirm")->assertOk();
    lookUpTransfer($code)->assertJsonPath('data.status', 'confirmed')->assertJsonPath('data.bank_accounts', []);
});

it('answers with an empty list and the default time zone when nothing is set up', function () {
    $loose = Unit::factory()->for($this->tenant)->create(['base_price' => 500000]);
    app()->forgetInstance(TenantContext::class);

    bookForTransfer(['unit_id' => $loose->id])->assertCreated()->assertJsonPath('data.bank_accounts', [])->assertJsonPath('data.timezone', 'Asia/Makassar');
});

it('emails the guest where, how much and until when to transfer', function (string $locale, array $expected, string $single) {
    addBankAccount()->assertCreated();
    addBankAccount(['bank_name' => 'Bank.Mandiri', 'account_number' => '1450011882291'])->assertCreated();
    $code = bookForTransfer(['locale' => $locale])->assertCreated()->json('data.booking_code');
    $text = fn () => implode("\n", Notification::sent(new AnonymousNotifiable, GuestBookingUpdate::class)->last()->toMail(new AnonymousNotifiable)->introLines);

    expect($text())->toContain(...array_map(fn (string $line) => str_replace(':code', $code, $line), $expected));

    BankAccount::withoutGlobalScope(TenantScope::class)->where('bank_name', '!=', 'BCA')->delete();
    bookForTransfer(['locale' => $locale, 'check_in' => '2026-12-20', 'check_out' => '2026-12-21'])->assertCreated();
    expect($text())->toContain($single)->not->toContain('1450011882291');
})->with([
    'Indonesian' => ['id', [
        'Transfer IDR 1.000.000 ke salah satu rekening berikut', 'sebelum 1 Desember 2026 13:00 WIT', 'BCA 7710223841 a.n. PT Rumah Sawah',
        'Bank. Mandiri 1450011882291 a.n. PT Rumah Sawah', 'Cantumkan kode booking :code di berita transfer.',
    ], 'ke rekening berikut'],
    'English' => ['en', [
        'Transfer IDR 1.000.000 to one of these accounts', 'before 1 December 2026 13:00 WIT', 'BCA 7710223841 in the name of PT Rumah Sawah',
        'Put booking code :code in the transfer note.',
    ], 'to this account'],
]);

it('repeats the accounts when a proof is refused and leaves them out of other emails', function () {
    addBankAccount()->assertCreated();
    $code = bookForTransfer()->assertCreated()->json('data.booking_code');
    $this->post('/api/public/bookings/transfer-proof', ['booking_code' => $code, 'guest_email' => 'ayu@example.com', 'file' => UploadedFile::fake()->image('bukti.jpg')], ['Accept' => 'application/json'])->assertCreated();
    $proof = TransferProof::withoutGlobalScope(TenantScope::class)->sole();
    $this->postJson("/api/erp/transfer-proofs/{$proof->ulid}/reject", ['reason' => 'funds_not_received'])->assertOk();

    $rejected = Notification::sent(new AnonymousNotifiable, GuestProofRejected::class)->sole()->toMail(new AnonymousNotifiable);
    expect(implode("\n", $rejected->introLines))->toContain('Rekening villa, bila Anda masih perlu transfer:', 'BCA 7710223841 a.n. PT Rumah Sawah')
        ->not->toContain('Transfer IDR');

    $this->postJson('/api/erp/bookings/'.$proof->booking_id.'/confirm')->assertOk();
    $confirmed = Notification::sent(new AnonymousNotifiable, GuestBookingUpdate::class)->last()->toMail(new AnonymousNotifiable);
    expect($confirmed->subject)->toContain('dikonfirmasi')->and(implode("\n", $confirmed->introLines))->not->toContain('7710223841');
});

it('keeps the amount in emails in the currency the booking was made in', function () {
    addBankAccount()->assertCreated();
    bookForTransfer()->assertCreated();
    $this->tenant->forceFill(['currency_code' => 'USD'])->save();
    $this->postJson('/api/erp/bookings/'.Booking::withoutGlobalScope(TenantScope::class)->sole()->id.'/confirm')->assertOk();

    $mail = Notification::sent(new AnonymousNotifiable, GuestBookingUpdate::class)->last()->toMail(new AnonymousNotifiable);
    expect(implode("\n", $mail->introLines))->toContain('IDR 1.000.000')->not->toContain('USD');
});

it('turns names into harmless text in the rendered email', function () {
    addBankAccount(['bank_name' => 'BCA [klik](//jahat.test)', 'account_holder' => '<b>Made</b> jahat.com'])->assertCreated();
    bookForTransfer()->assertCreated();

    $html = (string) Notification::sent(new AnonymousNotifiable, GuestBookingUpdate::class)->sole()->toMail(new AnonymousNotifiable)->render();
    expect($html)->not->toContain('href="//jahat.test"')->not->toContain('<b>Made</b>')->not->toContain('jahat.com')->toContain('7710223841');
});
