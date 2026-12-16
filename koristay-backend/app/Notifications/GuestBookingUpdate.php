<?php

namespace App\Notifications;

use App\Enums\BookingStatus;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class GuestBookingUpdate extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use BookingMail;

    /**
     * Written in the language of the booking, which the sender sets as the notification locale.
     * The address is unverified, so the guest's own text is left out and cannot reach someone else.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $message = $this->locale === 'en' ? $this->english() : $this->indonesian();
        $message->salutation($this->villa);

        return $this->contact ? $message->replyTo($this->contact, $this->villa) : $message;
    }

    private function indonesian(): MailMessage
    {
        [$subject, $line] = match ($this->status) {
            BookingStatus::CONFIRMED => ['dikonfirmasi', "Booking Anda di {$this->villa} sudah dikonfirmasi."],
            BookingStatus::CANCELLED => ['dibatalkan', "Booking Anda di {$this->villa} dibatalkan. Silakan pesan ulang bila Anda masih ingin menginap."],
            default => ['menunggu konfirmasi', "Permintaan booking Anda di {$this->villa} sudah diterima. Booking batal otomatis bila belum dikonfirmasi sampai {$this->deadline('id')}."],
        };

        return (new MailMessage)->subject("Booking {$this->code} {$subject}")->greeting('Halo!')
            ->lines([$line, "Kode booking: {$this->code}", "Unit: {$this->place}", "Menginap: {$this->stay('id')}", "Total: {$this->total}"]);
    }

    private function english(): MailMessage
    {
        [$subject, $line] = match ($this->status) {
            BookingStatus::CONFIRMED => ['confirmed', "Your booking at {$this->villa} is confirmed."],
            BookingStatus::CANCELLED => ['cancelled', "Your booking at {$this->villa} has been cancelled. Please book again if you still want to stay."],
            default => ['awaiting confirmation', "We received your booking request at {$this->villa}. It is cancelled automatically if it is not confirmed by {$this->deadline('en')}."],
        };

        return (new MailMessage)->subject("Booking {$this->code} {$subject}")->greeting('Hello!')
            ->lines([$line, "Booking code: {$this->code}", "Unit: {$this->place}", "Stay: {$this->stay('en')}", "Total: {$this->total}"]);
    }
}
