<?php

namespace App\Notifications;

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OwnerProofReminder extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use BookingMail;

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject("Booking {$this->code}: bukti transfer belum dicek")
            ->greeting('Halo!')
            ->line("Bukti transfer untuk booking {$this->code} di {$this->villa} sudah menunggu lebih dari sehari.")
            ->line("Tamu: {$this->guest}")
            ->line("Unit: {$this->place}")
            ->line("Menginap: {$this->stay('id')}")
            ->line("Total: {$this->total}")
            ->line('Tanggalnya tetap ditahan sampai bukti diterima atau ditolak.')
            ->salutation('Salam, KoriStay');

        if ($url = config('app.frontend_url')) {
            $message->action('Buka KoriStay', $url);
        }

        return $message;
    }
}
