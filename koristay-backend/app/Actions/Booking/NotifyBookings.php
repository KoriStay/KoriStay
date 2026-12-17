<?php

namespace App\Actions\Booking;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\UserStatus;
use App\Models\Booking;
use App\Models\Scopes\TenantScope;
use App\Models\User;
use App\Notifications\GuestBookingUpdate;
use App\Notifications\OwnerBookingRequest;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Lorisleiva\Actions\Concerns\AsAction;

class NotifyBookings
{
    use AsAction;

    /**
     * Anyone can book, so a flood of requests must not fill the owner's inbox. Every booking still shows in the console.
     */
    public const OWNER_EMAILS_PER_HOUR = 10;

    /**
     * Emails guests about the status of a booking made on a villa website, and the owner while it awaits confirmation.
     * Bookings recorded by staff send nothing. The expiry job runs without a tenant, so relations are read unscoped.
     *
     * @param  Collection<int, Booking>  $bookings
     */
    public function handle(Collection $bookings): void
    {
        $bookings = $bookings->filter(fn (Booking $booking) => $booking->source === BookingSource::VILLA_WEB)->load(self::mailRelations());

        foreach ($bookings as $booking) {
            Notification::route('mail', $booking->guest_email)->notify((new GuestBookingUpdate($booking))->locale($booking->locale));

            if ($booking->status === BookingStatus::PENDING) {
                DB::afterCommit(fn () => $this->notifyOwner($booking));
            }
        }
    }

    /**
     * What a booking email reads. Jobs run without a tenant, so these are loaded unscoped.
     *
     * @return array<string, \Closure>
     */
    public static function mailRelations(): array
    {
        return [
            'tenant' => fn ($tenants) => $tenants->withTrashed(),
            'tenant.bankAccounts' => fn ($accounts) => $accounts->withoutGlobalScope(TenantScope::class),
            'unit' => fn ($units) => $units->withoutGlobalScope(TenantScope::class),
            'unit.property' => fn ($properties) => $properties->withoutGlobalScope(TenantScope::class),
        ];
    }

    public static function owner(Booking $booking): ?User
    {
        return $booking->tenant->users()->wherePivot('is_owner', true)->where('users.status', UserStatus::Active)->first();
    }

    private function notifyOwner(Booking $booking): void
    {
        $owner = self::owner($booking);
        $key = 'owner-booking-mail:'.$booking->tenant_id;
        if (! $owner || RateLimiter::tooManyAttempts($key, self::OWNER_EMAILS_PER_HOUR)) {
            return;
        }

        RateLimiter::hit($key, 3600);
        $notification = new OwnerBookingRequest($booking);
        $notification->lastThisHour = RateLimiter::tooManyAttempts($key, self::OWNER_EMAILS_PER_HOUR);
        $owner->notify($notification);
    }
}
