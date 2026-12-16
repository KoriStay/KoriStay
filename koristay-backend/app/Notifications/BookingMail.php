<?php

namespace App\Notifications;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Scopes\TenantScope;
use App\Support\EmailText;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;

trait BookingMail
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300];

    private string $code;

    private BookingStatus $status;

    private string $villa;

    private string $place;

    private ?string $contact;

    private string $guest;

    private int $guests;

    private CarbonImmutable $checkIn;

    private CarbonImmutable $checkOut;

    private string $total;

    private ?CarbonImmutable $deadline;

    /**
     * Copies plain values, because a queue worker has no tenant to reload the booking with.
     */
    public function __construct(Booking $booking)
    {
        $this->afterCommit();

        $property = $booking->unit->property;
        $this->code = $booking->booking_code;
        $this->status = $booking->status;
        $this->villa = EmailText::plain($booking->tenant->name);
        $this->place = EmailText::plain($booking->unit->name.($property ? ', '.$property->name : ''));
        $this->contact = $property?->email ?? $booking->tenant->email;
        $this->guest = EmailText::plain($booking->guest_name);
        $this->guests = $booking->guests;
        $this->checkIn = $booking->check_in->toImmutable();
        $this->checkOut = $booking->check_out->toImmutable();
        $this->total = $booking->tenant->currency_code.' '.number_format($booking->total_price, 0, ',', '.');
        $this->deadline = $booking->expires_at?->toImmutable()->setTimezone($property?->timezone ?? Booking::LOCAL_TIMEZONE);
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        // The booking can move on before the worker processes a queued message.
        return Booking::withoutGlobalScope(TenantScope::class)
            ->where('booking_code', $this->code)->where('status', $this->status)->exists();
    }

    private function stay(string $locale): string
    {
        return $this->checkIn->locale($locale)->isoFormat('D MMMM YYYY').' – '.$this->checkOut->locale($locale)->isoFormat('D MMMM YYYY');
    }

    private function deadline(string $locale): string
    {
        return $this->deadline->locale($locale)->isoFormat('D MMMM YYYY HH:mm').' '.$this->deadline->format('T');
    }
}
