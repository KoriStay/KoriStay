<?php

use App\Actions\Booking\CancelExpiredPendingBookings;
use App\Actions\Payment\RemindTransferProofs;
use App\Actions\Tenancy\SeedDefaultRoles;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\TransferProof;
use App\Models\UnitOccupancy;
use App\Models\User;
use App\Notifications\GuestBookingUpdate;
use App\Notifications\GuestProofRejected;
use App\Notifications\OwnerProofReminder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-01 03:00:00');
    Storage::fake(TransferProof::DISK);
    Notification::fake();
    $this->tenant = Tenant::factory()->create(['currency_code' => 'IDR']);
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
    $unit = fn (string $slug, Property $property) => $this->postJson('/api/erp/units', [
        'name' => str($slug)->headline()->toString(), 'slug' => $slug, 'base_price' => 500000, 'property_id' => $property->ulid,
    ])->assertCreated()->json('data.id');
    $this->unit = $unit('kamar-taman', $this->ubud);
    $this->away = $unit('kamar-pantai', $this->canggu);
});

/**
 * A two night stay worth 1.000.000, recorded by staff and already confirmed.
 */
function paidStay(array $overrides = []): int
{
    return test()->postJson('/api/erp/bookings', [
        'unit_id' => test()->unit, 'check_in' => '2026-12-10', 'check_out' => '2026-12-12', 'guests' => 2,
        'guest_name' => 'Ayu Lestari', 'guest_email' => 'ayu@example.com', ...$overrides,
    ])->assertCreated()->assertJsonPath('data.payment', ['charges' => 0, 'paid' => 0, 'refunded' => 0, 'balance_due' => 1000000, 'deposit_held' => 0, 'status' => 'unpaid'])->json('data.id');
}

/**
 * A pending website booking for the same amount.
 *
 * @return array<string, mixed>
 */
function websiteStay(array $overrides = []): array
{
    return test()->postJson('/api/public/bookings', [
        'unit_id' => test()->unit, 'check_in' => '2026-12-20', 'check_out' => '2026-12-22', 'guests' => 2, 'locale' => 'en',
        'guest_name' => 'Lisa', 'guest_email' => 'lisa@example.com', 'guest_phone' => '+6281234567890', ...$overrides,
    ])->assertCreated()->assertJsonPath('data.transfer_proof', null)->assertJsonPath('data.currency_code', 'IDR')->json('data');
}

function sendProof(string $code, array $overrides = []): TestResponse
{
    return test()->post('/api/public/bookings/transfer-proof', [
        'booking_code' => $code, 'guest_email' => 'Lisa@Example.com', 'file' => UploadedFile::fake()->image('bukti.jpg', 600, 800), ...$overrides,
    ], ['Accept' => 'application/json']);
}

function actAsCashier(array $permissions, Property ...$properties): void
{
    Sanctum::actingAs(test()->owner);
    $id = test()->postJson('/api/erp/roles', ['name' => 'Kasir '.uniqid(), 'permissions' => $permissions])->assertCreated()->json('data.id');
    test()->putJson('/api/erp/staff/'.test()->member->ulid.'/roles', ['role_ids' => [$id]])->assertOk();
    test()->putJson('/api/erp/staff/'.test()->member->ulid.'/properties', [
        'property_access' => 'selected', 'property_ids' => array_map(fn (Property $property) => $property->ulid, $properties),
    ])->assertOk();
    Sanctum::actingAs(test()->staff);
}

function waitingProof(): TransferProof
{
    return TransferProof::withoutGlobalScope(TenantScope::class)->where('status', 'submitted')->sole();
}

it('records payments until the stay is paid and shows the balance everywhere', function () {
    $id = paidStay();
    $path = "/api/erp/bookings/{$id}/payments";

    $first = $this->postJson($path, ['amount' => 300000, 'method' => 'cash', 'note' => 'DP di villa'])->assertCreated()
        ->assertJsonPath('data.kind', 'payment')->assertJsonPath('data.method', 'cash')->assertJsonPath('data.amount', 300000)
        ->assertJsonPath('data.currency_code', 'IDR')->assertJsonPath('data.status', 'paid')->assertJsonPath('data.recorded_by.id', $this->owner->ulid)
        ->assertJsonPath('summary', ['total_price' => 1000000, 'currency_code' => 'IDR', 'charges' => 0, 'paid' => 300000, 'refunded' => 0, 'balance_due' => 700000, 'deposit_held' => 0, 'status' => 'partial'])
        ->assertJsonMissingPath('data.tenant_id')->assertJsonMissingPath('data.raw_payload')->json('data.id');
    expect(str($first)->isUlid())->toBeTrue();

    $this->postJson($path, ['amount' => 700001, 'method' => 'bank_transfer'])->assertJsonValidationErrors(['amount']);
    $this->postJson($path, ['amount' => 700000, 'method' => 'bank_transfer', 'paid_at' => '2026-11-30T10:00:00+08:00'])->assertCreated()
        ->assertJsonPath('summary.status', 'paid')->assertJsonPath('summary.balance_due', 0)->assertJsonPath('data.paid_at', '2026-11-30T02:00:00.000000Z');
    $this->postJson($path, ['amount' => 1, 'method' => 'cash'])->assertJsonValidationErrors(['amount']);

    $this->getJson($path)->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', $first)->assertJsonPath('summary.paid', 1000000);
    $this->getJson("/api/erp/bookings/{$id}")->assertJsonPath('data.payment.status', 'paid')->assertJsonPath('data.currency_code', 'IDR');
    $this->getJson('/api/erp/bookings')->assertJsonPath('data.0.payment', ['charges' => 0, 'paid' => 1000000, 'refunded' => 0, 'balance_due' => 0, 'deposit_held' => 0, 'status' => 'paid']);
    expect(Booking::withoutGlobalScope(TenantScope::class)->find($id)->status->value)->toBe('confirmed');

    $logs = ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'payment.recorded')->orderBy('id')->get();
    expect($logs)->toHaveCount(2)->and($logs[0]->new_values)->toEqual(['amount' => 300000, 'method' => 'cash'])
        ->and($logs[0]->property_id)->toBe($this->ubud->id)->and(json_encode($logs))->not->toContain('DP di villa');
});

it('records refunds with a reason and never more than was paid', function () {
    $id = paidStay();
    $this->postJson("/api/erp/bookings/{$id}/payments", ['amount' => 1000000, 'method' => 'bank_transfer'])->assertCreated();
    $path = "/api/erp/bookings/{$id}/refunds";

    $this->postJson($path, ['amount' => 400000, 'method' => 'bank_transfer'])->assertJsonValidationErrors(['note']);
    $this->postJson($path, ['amount' => 1000001, 'method' => 'bank_transfer', 'note' => 'Salah'])->assertJsonValidationErrors(['amount']);
    $this->postJson($path, ['amount' => 400000, 'method' => 'bank_transfer', 'note' => 'Pulang lebih awal'])->assertCreated()
        ->assertJsonPath('data.kind', 'refund')->assertJsonPath('data.note', 'Pulang lebih awal')
        ->assertJsonPath('summary', ['total_price' => 1000000, 'currency_code' => 'IDR', 'charges' => 0, 'paid' => 1000000, 'refunded' => 400000, 'balance_due' => 400000, 'deposit_held' => 0, 'status' => 'partial']);

    $this->postJson("/api/erp/bookings/{$id}/cancel")->assertOk();
    $this->postJson("/api/erp/bookings/{$id}/payments", ['amount' => 1, 'method' => 'cash'])->assertStatus(409);
    $this->postJson($path, ['amount' => 600000, 'method' => 'cash', 'note' => 'Batal, dikembalikan penuh'])->assertCreated()->assertJsonPath('summary.status', 'refunded');
    $this->postJson($path, ['amount' => 1, 'method' => 'cash', 'note' => 'Lagi'])->assertJsonValidationErrors(['amount']);
    expect(ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'payment.refunded')->count())->toBe(2);
});

it('validates payment input and keeps the ledger closed to edits', function () {
    $id = paidStay();
    $path = "/api/erp/bookings/{$id}/payments";

    $this->postJson($path, ['amount' => 0, 'method' => 'gateway', 'paid_at' => '2026-12-02', 'note' => str_repeat('a', 501)])
        ->assertJsonValidationErrors(['amount', 'method', 'paid_at', 'note']);
    $this->postJson($path, ['amount' => 100, 'method' => 'cash', 'status' => 'unpaid', 'kind' => 'refund', 'currency_code' => 'USD', 'tenant_id' => $this->other->id])
        ->assertJsonValidationErrors(['status', 'kind', 'currency_code', 'tenant_id']);
    $this->postJson('/api/erp/bookings/999999/payments', ['amount' => 100, 'method' => 'cash'])->assertNotFound();

    $payment = $this->postJson($path, ['amount' => 100, 'method' => 'cash'])->assertCreated()->json('data.id');
    $this->patchJson("{$path}/{$payment}", ['amount' => 1])->assertNotFound();
    $this->deleteJson("{$path}/{$payment}")->assertNotFound();
});

it('separates viewing, recording and refunding, within the property scope and the workspace', function () {
    $id = paidStay();
    $away = paidStay(['unit_id' => $this->away]);
    $this->postJson("/api/erp/bookings/{$id}/payments", ['amount' => 500000, 'method' => 'cash'])->assertCreated();

    actAsCashier(['bookings.view'], $this->ubud);
    $this->getJson("/api/erp/bookings/{$id}/payments")->assertForbidden();

    actAsCashier(['bookings.view', 'payments.view'], $this->ubud);
    $this->getJson("/api/erp/bookings/{$id}/payments")->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/erp/bookings/{$away}/payments")->assertNotFound();
    $this->postJson("/api/erp/bookings/{$id}/payments", ['amount' => 1, 'method' => 'cash'])->assertForbidden();

    actAsCashier(['bookings.view', 'payments.view', 'payments.record'], $this->ubud);
    $this->postJson("/api/erp/bookings/{$id}/payments", ['amount' => 1, 'method' => 'cash'])->assertCreated();
    $this->postJson("/api/erp/bookings/{$away}/payments", ['amount' => 1, 'method' => 'cash'])->assertNotFound();
    $this->postJson("/api/erp/bookings/{$id}/refunds", ['amount' => 1, 'method' => 'cash', 'note' => 'x'])->assertForbidden();

    $stranger = User::factory()->create();
    addWorkspaceMember($stranger, $this->other, 'owner');
    Sanctum::actingAs($stranger);
    $this->withHeader('X-Tenant', $this->other->slug);
    $this->getJson("/api/erp/bookings/{$id}/payments")->assertNotFound();
    $this->postJson("/api/erp/bookings/{$id}/payments", ['amount' => 1, 'method' => 'cash'])->assertNotFound();
    $this->postJson("/api/erp/bookings/{$id}/refunds", ['amount' => 1, 'method' => 'cash', 'note' => 'x'])->assertNotFound();
});

it('keeps the dates of a website booking once the guest hands in a transfer proof', function () {
    $booking = websiteStay();
    app('auth')->forgetGuards();

    $response = sendProof($booking['booking_code'])->assertCreated()->assertJsonPath('data.expires_at', null)
        ->assertJsonPath('data.transfer_proof.status', 'submitted')->assertJsonPath('data.transfer_proof.reject_reason', null)
        ->assertJsonMissingPath('data.transfer_proof.id')->assertJsonMissingPath('data.transfer_proof.path');
    $proof = waitingProof();
    expect($proof->mime)->toBe('image/jpeg')->and($proof->path)->toBe("transfer-proofs/{$this->tenant->id}/{$proof->ulid}.jpg")
        ->and($proof->tenant_id)->toBe($this->tenant->id)->and($response->getContent())->not->toContain('transfer-proofs/');
    Storage::disk(TransferProof::DISK)->assertExists($proof->path);

    sendProof($booking['booking_code'])->assertStatus(409);
    $this->travel(3)->hours();
    expect(CancelExpiredPendingBookings::run())->toBe(0)
        ->and(UnitOccupancy::withoutGlobalScope(TenantScope::class)->count())->toBe(1);
    $this->postJson('/api/public/bookings/lookup', ['booking_code' => $booking['booking_code'], 'guest_email' => 'lisa@example.com'])
        ->assertOk()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.transfer_proof.status', 'submitted');
    expect(ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'proof.submitted')->sole()->user_id)->toBeNull();
});

it('takes a proof only for a waiting website booking of that guest, as an image or PDF up to 5 MB', function () {
    $booking = websiteStay();
    $manual = Booking::withoutGlobalScope(TenantScope::class)->findOrFail(paidStay());
    app('auth')->forgetGuards();

    sendProof($booking['booking_code'], ['guest_email' => 'orang@example.com'])->assertNotFound();
    sendProof('KS-ZZZZZZ')->assertNotFound();
    sendProof($manual->booking_code, ['guest_email' => 'ayu@example.com'])->assertStatus(409);
    sendProof($booking['booking_code'], ['file' => UploadedFile::fake()->create('bukti.exe', 10, 'application/x-msdownload')])->assertJsonValidationErrors(['file']);
    // A real file, because the fake one reports its type from the name alone.
    file_put_contents($script = tempnam(sys_get_temp_dir(), 'proof'), '<?php echo 1;');
    sendProof($booking['booking_code'], ['file' => new UploadedFile($script, 'bukti.jpg', 'image/jpeg', null, true)])->assertJsonValidationErrors(['file']);
    sendProof($booking['booking_code'], ['file' => UploadedFile::fake()->create('bukti.pdf', 5121, 'application/pdf')])->assertJsonValidationErrors(['file']);
    sendProof($booking['booking_code'], ['file' => null])->assertJsonValidationErrors(['file']);
    $this->withHeader('X-Tenant', $this->other->slug);
    sendProof($booking['booking_code'])->assertNotFound();
    $this->withHeader('X-Tenant', $this->tenant->slug);
    expect(TransferProof::withoutGlobalScope(TenantScope::class)->count())->toBe(0);

    sendProof($booking['booking_code'], ['file' => UploadedFile::fake()->create('bukti.pdf', 5120, 'application/pdf')])->assertCreated();
    expect(waitingProof()->mime)->toBe('application/pdf');

    $late = websiteStay(['check_in' => '2027-01-10', 'check_out' => '2027-01-11', 'guest_email' => 'telat@example.com']);
    $this->travel(61)->minutes();
    sendProof($late['booking_code'], ['guest_email' => 'telat@example.com'])->assertStatus(409);
});

it('confirms the booking and records the transfer when staff accept the proof', function () {
    $booking = websiteStay();
    sendProof($booking['booking_code'])->assertCreated();
    $proof = waitingProof();
    $id = $proof->booking_id;

    $this->getJson('/api/erp/bookings?filter[transfer_proof]=waiting')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.transfer_proof.id', $proof->ulid)->assertJsonPath('data.0.transfer_proof.status', 'submitted')
        ->assertJsonPath('data.0.transfer_proof.overdue', false);
    $this->getJson('/api/erp/dashboard')->assertJsonPath('data.bookings.proofs_waiting', 1);
    $this->getJson("/api/erp/bookings/{$id}/transfer-proofs")->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $proof->ulid)->assertJsonPath('data.0.mime', 'image/jpeg')->assertJsonMissingPath('data.0.path');
    $file = $this->get("/api/erp/transfer-proofs/{$proof->ulid}/file")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($file->headers->get('Content-Type'))->toBe('image/jpeg')->and($file->headers->get('Cache-Control'))->toContain('no-store')
        ->and($file->headers->get('Content-Security-Policy'))->toContain('sandbox');

    $this->postJson("/api/erp/transfer-proofs/{$proof->ulid}/accept", ['amount' => 1000001])->assertJsonValidationErrors(['amount']);
    $this->postJson("/api/erp/transfer-proofs/{$proof->ulid}/accept", ['status' => 'rejected'])->assertJsonValidationErrors(['status']);
    $this->postJson("/api/erp/transfer-proofs/{$proof->ulid}/accept")->assertOk()->assertJsonPath('data.status', 'accepted');

    $this->getJson("/api/erp/bookings/{$id}")->assertJsonPath('data.status', 'confirmed')->assertJsonPath('data.expires_at', null)
        ->assertJsonPath('data.payment.status', 'paid')->assertJsonPath('data.transfer_proof.status', 'accepted');
    $payment = Payment::withoutGlobalScope(TenantScope::class)->sole();
    expect($payment->amount)->toBe(1000000)->and($payment->method->value)->toBe('bank_transfer')->and($payment->transfer_proof_id)->toBe($proof->id)
        ->and($payment->recorded_by)->toBe($this->owner->id);
    Notification::assertSentTo(new AnonymousNotifiable, GuestBookingUpdate::class, fn ($mail, $channels, $to) => $to->routes['mail'] === 'lisa@example.com' && $mail->locale === 'en');

    $this->postJson("/api/erp/transfer-proofs/{$proof->ulid}/accept")->assertStatus(409);
    $this->postJson("/api/erp/transfer-proofs/{$proof->ulid}/reject", ['reason' => 'other'])->assertStatus(409);
    $this->getJson('/api/erp/bookings?filter[transfer_proof]=waiting')->assertJsonCount(0, 'data');
    $log = ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'proof.accepted')->sole();
    expect($log->new_values)->toEqual(['status' => 'accepted', 'amount' => 1000000])->and($log->user_id)->toBe($this->owner->id);
});

it('accepts a proof for part of the total and leaves the rest due', function () {
    $booking = websiteStay();
    sendProof($booking['booking_code'])->assertCreated();
    $proof = waitingProof();

    $this->postJson("/api/erp/transfer-proofs/{$proof->ulid}/accept", ['amount' => 300000])->assertOk();
    $this->getJson("/api/erp/bookings/{$proof->booking_id}")->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.payment', ['charges' => 0, 'paid' => 300000, 'refunded' => 0, 'balance_due' => 700000, 'deposit_held' => 0, 'status' => 'partial']);
});

it('tells the guest why a proof was refused and gives an hour to send another', function () {
    $booking = websiteStay();
    sendProof($booking['booking_code'])->assertCreated();
    $proof = waitingProof();
    $this->travel(5)->hours();

    $this->postJson("/api/erp/transfer-proofs/{$proof->ulid}/reject", ['reason' => 'salah'])->assertJsonValidationErrors(['reason']);
    $this->postJson("/api/erp/transfer-proofs/{$proof->ulid}/reject", [])->assertJsonValidationErrors(['reason']);
    $this->postJson("/api/erp/transfer-proofs/{$proof->ulid}/reject", ['reason' => 'amount_mismatch', 'message' => 'Kurang Rp100.000, lihat www.contoh.com'])
        ->assertOk()->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.reject_reason', 'amount_mismatch');

    $lookup = ['booking_code' => $booking['booking_code'], 'guest_email' => 'lisa@example.com'];
    $this->postJson('/api/public/bookings/lookup', $lookup)->assertOk()->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.transfer_proof.status', 'rejected')->assertJsonPath('data.transfer_proof.reject_reason', 'amount_mismatch')
        ->assertJsonPath('data.transfer_proof.reject_message', 'Kurang Rp100.000, lihat www.contoh.com')
        ->assertJsonPath('data.expires_at', now()->addMinutes(60)->toJSON());
    Notification::assertSentTo(new AnonymousNotifiable, GuestProofRejected::class, function (GuestProofRejected $mail, array $channels, AnonymousNotifiable $to) {
        $text = implode(' ', $mail->locale('en')->toMail($to)->introLines);

        return $to->routes['mail'] === 'lisa@example.com' && $mail->locale === 'en' && str_contains($text, 'does not match')
            && str_contains($text, 'www. contoh. com') && ! str_contains($text, 'www.contoh.com');
    });
    expect(Payment::withoutGlobalScope(TenantScope::class)->count())->toBe(0);

    sendProof($booking['booking_code'])->assertCreated()->assertJsonPath('data.expires_at', null)->assertJsonPath('data.transfer_proof.status', 'submitted');
    $second = waitingProof();
    $this->postJson("/api/erp/transfer-proofs/{$second->ulid}/reject", ['reason' => 'unreadable'])->assertOk();
    $this->travel(61)->minutes();
    sendProof($booking['booking_code'])->assertStatus(409);
    expect(CancelExpiredPendingBookings::run())->toBe(1)
        ->and(UnitOccupancy::withoutGlobalScope(TenantScope::class)->count())->toBe(0);
    $this->postJson('/api/public/bookings/lookup', $lookup)->assertJsonPath('data.status', 'cancelled');
    expect(ActivityLog::withoutGlobalScope(TenantScope::class)->where('event', 'proof.rejected')->count())->toBe(2)
        ->and(json_encode(ActivityLog::withoutGlobalScope(TenantScope::class)->get()))->not->toContain('Kurang');
});

it('lets only staff who may record payments and confirm bookings answer a proof, inside their properties', function () {
    $booking = websiteStay();
    sendProof($booking['booking_code'])->assertCreated();
    $far = websiteStay(['unit_id' => $this->away, 'guest_email' => 'jauh@example.com']);
    sendProof($far['booking_code'], ['guest_email' => 'jauh@example.com'])->assertCreated();
    [$near, $away] = TransferProof::withoutGlobalScope(TenantScope::class)->orderBy('id')->get()->all();

    actAsCashier(['bookings.view', 'payments.view', 'payments.record'], $this->ubud);
    $this->get("/api/erp/transfer-proofs/{$near->ulid}/file")->assertOk();
    $this->get("/api/erp/transfer-proofs/{$away->ulid}/file", ['Accept' => 'application/json'])->assertNotFound();
    $this->getJson("/api/erp/bookings/{$away->booking_id}/transfer-proofs")->assertNotFound();
    $this->postJson("/api/erp/transfer-proofs/{$near->ulid}/accept")->assertForbidden();
    $this->postJson("/api/erp/transfer-proofs/{$near->ulid}/reject", ['reason' => 'other'])->assertForbidden();

    actAsCashier(['bookings.view', 'bookings.update'], $this->ubud);
    $this->get("/api/erp/transfer-proofs/{$near->ulid}/file", ['Accept' => 'application/json'])->assertForbidden();
    $this->postJson("/api/erp/transfer-proofs/{$near->ulid}/accept")->assertForbidden();

    actAsCashier(['bookings.view', 'bookings.update', 'payments.view', 'payments.record'], $this->ubud);
    $this->postJson("/api/erp/transfer-proofs/{$away->ulid}/accept")->assertNotFound();
    $this->postJson("/api/erp/transfer-proofs/{$near->ulid}/accept")->assertOk();

    $stranger = User::factory()->create();
    addWorkspaceMember($stranger, $this->other, 'owner');
    Sanctum::actingAs($stranger);
    $this->withHeader('X-Tenant', $this->other->slug);
    $this->get("/api/erp/transfer-proofs/{$away->ulid}/file", ['Accept' => 'application/json'])->assertNotFound();
    $this->postJson("/api/erp/transfer-proofs/{$away->ulid}/reject", ['reason' => 'other'])->assertNotFound();
    expect($away->fresh()->status->value)->toBe('submitted');
});

it('reminds the owner once when a proof has waited a day, without cancelling the booking', function () {
    $booking = websiteStay();
    sendProof($booking['booking_code'])->assertCreated();
    $proof = waitingProof();
    $this->travel(23)->hours();
    expect(RemindTransferProofs::run())->toBe(0);
    Notification::assertNotSentTo($this->owner, OwnerProofReminder::class);

    $this->travel(61)->minutes();
    $this->getJson('/api/erp/bookings?filter[transfer_proof]=waiting')->assertJsonPath('data.0.transfer_proof.overdue', true);
    app('auth')->forgetGuards();
    $this->artisan('bookings:remind-transfer-proofs')->assertSuccessful();
    Notification::assertSentToTimes($this->owner, OwnerProofReminder::class, 1);
    expect(RemindTransferProofs::run())->toBe(0)
        ->and(CancelExpiredPendingBookings::run())->toBe(0)
        ->and($proof->fresh()->reminded_at)->not->toBeNull()
        ->and(Booking::withoutGlobalScope(TenantScope::class)->find($proof->booking_id)->status->value)->toBe('pending');
    Notification::assertSentToTimes($this->owner, OwnerProofReminder::class, 1);
});

it('skips the reminder when staff already cancelled the booking', function () {
    $booking = websiteStay();
    sendProof($booking['booking_code'])->assertCreated();
    $proof = waitingProof();
    $this->postJson("/api/erp/bookings/{$proof->booking_id}/cancel")->assertOk();
    $this->travel(25)->hours();

    expect(RemindTransferProofs::run())->toBe(0);
    $this->getJson('/api/erp/bookings?filter[transfer_proof]=waiting')->assertJsonCount(0, 'data');
    $this->postJson("/api/erp/transfer-proofs/{$proof->ulid}/accept")->assertStatus(409);
});

it('stores the currency of the workspace on the booking and its payments', function () {
    $this->tenant->forceFill(['currency_code' => 'USD'])->save();
    $id = paidStay();
    $this->tenant->forceFill(['currency_code' => 'IDR'])->save();

    $this->postJson("/api/erp/bookings/{$id}/payments", ['amount' => 100, 'method' => 'cash'])->assertCreated()
        ->assertJsonPath('data.currency_code', 'USD')->assertJsonPath('summary.currency_code', 'USD');
});

describe('on Postgres', function () {
    beforeEach(function () {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('These constraints exist on Postgres only.');
        }
    });

    it('rejects unknown statuses, empty amounts and a second waiting proof', function () {
        $id = paidStay();
        $booking = websiteStay();
        sendProof($booking['booking_code'])->assertCreated();
        $proof = waitingProof();
        $attempt = fn (Closure $write) => fn () => DB::transaction($write);

        expect($attempt(fn () => DB::table('bookings')->where('id', $id)->update(['status' => 'no_show'])))->toThrow(QueryException::class)
            ->and($attempt(fn () => DB::table('bookings')->where('id', $id)->update(['source' => 'ota'])))->toThrow(QueryException::class)
            ->and($attempt(fn () => DB::table('payments')->insert(['ulid' => (string) str()->ulid(), 'tenant_id' => $this->tenant->id, 'booking_id' => $id, 'gateway' => 'manual', 'amount' => 0])))->toThrow(QueryException::class)
            ->and($attempt(fn () => DB::table('payments')->insert(['ulid' => (string) str()->ulid(), 'tenant_id' => $this->tenant->id, 'booking_id' => $id, 'gateway' => 'manual', 'amount' => 5, 'status' => 'lunas'])))->toThrow(QueryException::class)
            ->and($attempt(fn () => DB::table('transfer_proofs')->insert(['ulid' => (string) str()->ulid(), 'tenant_id' => $this->tenant->id, 'booking_id' => $proof->booking_id, 'path' => 'x', 'mime' => 'image/png', 'size' => 1])))->toThrow(QueryException::class)
            ->and($attempt(fn () => DB::table('transfer_proofs')->where('id', $proof->id)->update(['status' => 'rejected'])))->toThrow(QueryException::class);
    });

    it('keeps booking and payment times with their zone', function () {
        $types = collect(DB::select("select table_name, column_name, data_type from information_schema.columns where table_schema = current_schema() and table_name in ('bookings', 'payments', 'transfer_proofs') and column_name in ('expires_at', 'created_at', 'updated_at', 'paid_at', 'reviewed_at')"));

        expect($types)->not->toBeEmpty()->and($types->pluck('data_type')->unique()->all())->toBe(['timestamp with time zone']);
    });
});
