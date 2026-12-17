<?php

namespace App\Notifications;

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OwnerBookingRequest extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use BookingMail;

    public bool $lastThisHour = false;

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject("Booking {$this->code} menunggu konfirmasi")
            ->greeting('Halo!')
            ->line("Ada booking baru dari website {$this->villa}.")
            ->line("Tamu: {$this->guest}, {$this->guests} orang")
            ->line("Unit: {$this->place}")
            ->line("Menginap: {$this->stay('id')}")
            ->line("Total: {$this->total}")
            ->line("Konfirmasi sebelum {$this->deadline('id')}. Setelah itu booking batal otomatis dan tanggalnya dibuka kembali.")
            ->salutation('Salam, KoriStay');

        if ($this->lastThisHour) {
            $message->line('Banyak booking masuk dalam satu jam ini. Booking berikutnya tidak dikirim lewat email, periksa daftar reservasi di KoriStay.');
        }

        if ($url = config('app.frontend_url')) {
            $message->action('Buka KoriStay', $url);
        }

        return $message;
    }
}
