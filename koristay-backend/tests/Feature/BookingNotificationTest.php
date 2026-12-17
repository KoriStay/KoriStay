<?php

use App\Actions\Booking\CancelExpiredPendingBookings;
use App\Enums\UserStatus;
use App\Models\Booking;
use App\Models\Property;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\GuestBookingUpdate;
use App\Notifications\OwnerBookingRequest;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-01 03:00:00');
    $this->tenant = Tenant::factory()->create(['name' => 'Villa Pagi', 'slug' => 'villa-pagi', 'email' => 'halo@villapagi.test', 'currency_code' => 'IDR']);
    $this->owner = User::factory()->create();
    addWorkspaceMember($this->owner, $this->tenant, 'owner');
    $property = Property::factory()->for($this->tenant)->create(['name' => 'Rumah Sorong', 'timezone' => 'Asia/Jayapura']);
    $this->unit = Unit::factory()->for($this->tenant)->create(['name' => 'Kamar Laut', 'base_price' => 1500000, 'max_guests' => 4]);
    $this->unit->property()->associate($property)->save();
    app()->forgetInstance(TenantContext::class);
    Notification::fake();
});

/**
 * Every call comes from another visitor, so only the limit under test applies.
 */
function bookFromWebsite(array $overrides = []): TestResponse
{
    static $visitor = 0;
    $visitor++;

    return test()->postJson('/api/public/bookings', [
        'unit_id' => test()->unit->id, 'check_in' => '2026-12-10', 'check_out' => '2026-12-13', 'guests' => 2,
        'guest_name' => 'Ayu Lestari', 'guest_email' => 'ayu@example.com', 'guest_phone' => '+6281234567890', ...$overrides,
    ], ['X-Tenant' => 'villa-pagi', 'X-Forwarded-For' => '10.0.'.intdiv($visitor, 250).'.'.($visitor % 250 + 1)]);
}

function latestGuestMail(): GuestBookingUpdate
{
    return Notification::sent(new AnonymousNotifiable, GuestBookingUpdate::class)->last();
}

function websiteBooking(): Booking
{
    return Booking::withoutGlobalScope(TenantScope::class)->sole();
}

it('asks the owner to confirm a website booking before the hold ends at the property', function () {
    $code = bookFromWebsite()->assertCreated()->json('data.booking_code');

    $mail = Notification::sent($this->owner, OwnerBookingRequest::class)->sole()->toMail($this->owner);
    expect($mail->subject)->toContain($code)
        ->and(implode("\n", $mail->introLines))->toContain(
            'Ayu Lestari, 2 orang', 'Kamar Laut, Rumah Sorong', '10 Desember 2026 – 13 Desember 2026', 'IDR 4.500.000', '1 Desember 2026 13:00 WIT',
        );
});

it('tells the guest about the request, the confirmation and the cancellation in the language they booked in', function (array $input, string $requested, string $confirmed, string $cancelled, string $stay) {
    $code = bookFromWebsite($input)->assertCreated()->json('data.booking_code');
    $guest = Notification::route('mail', 'ayu@example.com');
    Notification::assertSentOnDemand(GuestBookingUpdate::class, fn ($mail, $channels, $notifiable) => $notifiable->routes['mail'] === 'ayu@example.com');
    $request = latestGuestMail();
    expect($request->toMail($guest)->subject)->toBe("Booking {$code} {$requested}")
        ->and(implode("\n", $request->toMail($guest)->introLines))->toContain($stay, 'Kamar Laut, Rumah Sorong', 'IDR 4.500.000')
        ->and($request->toMail($guest)->replyTo)->toBe([['halo@villapagi.test', 'Villa Pagi']]);

    Sanctum::actingAs($this->owner);
    $path = '/api/erp/bookings/'.websiteBooking()->id;
    $this->postJson($path.'/confirm', [], ['X-Tenant' => 'villa-pagi'])->assertOk()->assertJsonPath('data.unit_name', 'Kamar Laut');
    expect(latestGuestMail()->toMail($guest)->subject)->toBe("Booking {$code} {$confirmed}")
        ->and($request->shouldSend($guest, 'mail'))->toBeFalse()
        ->and(latestGuestMail()->shouldSend($guest, 'mail'))->toBeTrue();

    $this->postJson($path.'/cancel', [], ['X-Tenant' => 'villa-pagi'])->assertOk();
    expect(latestGuestMail()->toMail($guest)->subject)->toBe("Booking {$code} {$cancelled}");

    Notification::assertSentOnDemandTimes(GuestBookingUpdate::class, 3);
    Notification::assertSentToTimes($this->owner, OwnerBookingRequest::class, 1);
})->with([
    'no language sent' => [[], 'menunggu konfirmasi', 'dikonfirmasi', 'dibatalkan', '10 Desember 2026 – 13 Desember 2026'],
    'Indonesian' => [['locale' => 'id'], 'menunggu konfirmasi', 'dikonfirmasi', 'dibatalkan', '10 Desember 2026 – 13 Desember 2026'],
    'English' => [['locale' => 'en'], 'awaiting confirmation', 'confirmed', 'cancelled', '10 December 2026 – 13 December 2026'],
]);

it('keeps the language staff choose and rejects other languages', function () {
    Sanctum::actingAs($this->owner);
    $booking = ['unit_id' => $this->unit->id, 'check_in' => '2026-12-10', 'check_out' => '2026-12-12', 'guests' => 1, 'guest_name' => 'Lisa', 'guest_email' => 'lisa@example.com', 'guest_phone' => '+6281234567890'];

    $this->postJson('/api/erp/bookings', [...$booking, 'locale' => 'en'], ['X-Tenant' => 'villa-pagi'])
        ->assertCreated()->assertJsonPath('data.locale', 'en');
    $this->postJson('/api/erp/bookings', [...$booking, 'locale' => 'fr'], ['X-Tenant' => 'villa-pagi'])
        ->assertUnprocessable()->assertJsonValidationErrors('locale');
    bookFromWebsite(['locale' => 'EN'])->assertUnprocessable()->assertJsonValidationErrors('locale');
});

it('tells the guest when the hold expires, without a tenant and after the workspace is archived', function () {
    bookFromWebsite()->assertCreated();
    $this->tenant->delete();
    $this->travel(61)->minutes();

    expect(CancelExpiredPendingBookings::run())->toBe(1)
        ->and(latestGuestMail()->toMail(new AnonymousNotifiable)->subject)->toContain('dibatalkan')
        ->and(latestGuestMail()->shouldSend(new AnonymousNotifiable, 'mail'))->toBeTrue();
    Notification::assertSentToTimes($this->owner, OwnerBookingRequest::class, 1);
});

it('sends nothing for bookings recorded by staff or for a check in', function () {
    Sanctum::actingAs($this->owner);
    $id = $this->postJson('/api/erp/bookings', [
        'unit_id' => $this->unit->id, 'check_in' => '2026-12-01', 'check_out' => '2026-12-03', 'guests' => 1,
        'guest_name' => 'Walk In', 'guest_email' => 'walkin@example.com',
    ], ['X-Tenant' => 'villa-pagi'])->assertCreated()->json('data.id');
    $this->postJson("/api/erp/bookings/{$id}/check-in", [], ['X-Tenant' => 'villa-pagi'])->assertOk();

    Notification::assertNothingSent();
});

it('skips a suspended owner and still answers the guest', function () {
    $this->owner->forceFill(['status' => UserStatus::Suspended])->save();

    bookFromWebsite()->assertCreated();

    Notification::assertNotSentTo($this->owner, OwnerBookingRequest::class);
    Notification::assertSentOnDemandTimes(GuestBookingUpdate::class, 1);
});

it('keeps the guest name out of the guest email and harmless in the owner email', function () {
    bookFromWebsite(['guest_name' => '[Klik](evil.example/login) <b>hadiah</b> Moh.Rizki'])->assertCreated();

    $owner = (string) Notification::sent($this->owner, OwnerBookingRequest::class)->sole()->toMail($this->owner)->render();
    $guest = (string) latestGuestMail()->toMail(new AnonymousNotifiable)->render();

    expect($owner)->toContain('Klik', 'Moh. Rizki')->not->toContain('evil.example', '<b>hadiah</b>')
        ->and($guest)->toContain('Villa Pagi')->not->toContain('evil.example', 'hadiah');
});

it('queues encrypted mail only after the booking is saved', function () {
    // Use the real sender again, so the jobs reach the queue.
    app()->forgetInstance(ChannelManager::class);
    Notification::clearResolvedInstance(ChannelManager::class);
    config(['queue.default' => 'database']);
    DB::beginTransaction();
    bookFromWebsite()->assertCreated();
    expect(DB::table('jobs')->count())->toBe(0);
    DB::rollBack();
    expect(DB::table('jobs')->count())->toBe(0);

    bookFromWebsite(['locale' => 'en'])->assertCreated();
    $payloads = DB::table('jobs')->pluck('payload');
    expect($payloads)->toHaveCount(2)
        ->and($payloads->implode(''))->not->toContain('ayu@example.com', 'Ayu Lestari');

    // The worker has no tenant.
    app()->forgetInstance(TenantContext::class);
    $this->artisan('queue:work', ['--stop-when-empty' => true])->assertSuccessful();
    $sent = app('mailer')->getSymfonyTransport()->messages();
    expect($sent->map(fn ($message) => $message->getEnvelope()->getRecipients()[0]->getAddress())->sort()->values()->all())
        ->toBe(collect(['ayu@example.com', $this->owner->email])->sort()->values()->all())
        ->and($sent->map(fn ($message) => $message->getOriginalMessage()->getSubject())->implode("\n"))->toContain('awaiting confirmation', 'menunggu konfirmasi')
        ->and(DB::table('failed_jobs')->count())->toBe(0);
});

it('limits how often one address can be booked for without counting rejected tries', function () {
    foreach (range(1, 6) as $try) {
        bookFromWebsite(['check_out' => '2026-12-10'])->assertUnprocessable();
    }
    bookFromWebsite(['guest_email' => ['ayu@example.com']])->assertUnprocessable()->assertJsonValidationErrors('guest_email');

    foreach (range(1, 5) as $day) {
        bookFromWebsite(['check_in' => "2027-01-0{$day}", 'check_out' => '2027-01-0'.($day + 1), 'guest_email' => $day % 2 ? 'ayu@example.com' : 'AYU@example.com'])->assertCreated();
    }

    bookFromWebsite(['check_in' => '2027-02-01', 'check_out' => '2027-02-02'])->assertTooManyRequests();
    bookFromWebsite(['check_in' => '2027-02-01', 'check_out' => '2027-02-02', 'guest_email' => 'lain@example.com'])->assertCreated();
});

it('counts aliases of one inbox together', function () {
    foreach (['korban@gmail.com', 'korban+1@gmail.com', 'kor.ban@gmail.com', 'KORBAN+promo@Gmail.com', 'k.o.r.b.a.n+2@gmail.com'] as $index => $email) {
        bookFromWebsite(['check_in' => '2027-01-0'.($index + 1), 'check_out' => '2027-01-0'.($index + 2), 'guest_email' => $email])->assertCreated();
    }

    bookFromWebsite(['check_in' => '2027-02-01', 'check_out' => '2027-02-02', 'guest_email' => 'korban+3@gmail.com'])->assertTooManyRequests();
    bookFromWebsite(['check_in' => '2027-02-01', 'check_out' => '2027-02-02', 'guest_email' => 'kor.ban@example.com'])->assertCreated();
});

it('stops emailing the owner during a flood and says so in the last email', function () {
    foreach (range(1, 14) as $day) {
        bookFromWebsite(['check_in' => now()->addDays(30 + $day)->toDateString(), 'check_out' => now()->addDays(31 + $day)->toDateString(), 'guest_email' => "tamu{$day}@example.com"])->assertCreated();
    }

    $mails = Notification::sent($this->owner, OwnerBookingRequest::class);
    $lines = $mails->map(fn ($mail) => implode("\n", $mail->toMail($this->owner)->introLines));
    expect($mails)->toHaveCount(10)
        ->and($lines->last())->toContain('Booking berikutnya tidak dikirim lewat email')
        ->and($lines->first())->not->toContain('Booking berikutnya');

    $this->travel(61)->minutes();
    bookFromWebsite(['guest_email' => 'besok@example.com'])->assertCreated();
    Notification::assertSentToTimes($this->owner, OwnerBookingRequest::class, 11);
});
