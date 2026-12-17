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
        [$subject, $lines] = match ($this->status) {
            BookingStatus::CONFIRMED => ['dikonfirmasi', ["Booking Anda di {$this->villa} sudah dikonfirmasi."]],
            BookingStatus::CANCELLED => ['dibatalkan', ["Booking Anda di {$this->villa} dibatalkan. Silakan pesan ulang bila Anda masih ingin menginap."]],
            default => ['menunggu konfirmasi', $this->accounts ? [
                "Permintaan booking Anda di {$this->villa} sudah diterima.",
                "Transfer {$this->total} ke ".(count($this->accounts) > 1 ? 'salah satu rekening' : 'rekening')." berikut, lalu unggah buktinya di halaman Cek booking pada website villa sebelum {$this->deadline('id')}. Tanpa bukti sampai waktu itu, booking batal otomatis.",
                ...$this->accountLines('id'),
                "Cantumkan kode booking {$this->code} di berita transfer.",
            ] : ["Permintaan booking Anda di {$this->villa} sudah diterima. Booking batal otomatis bila belum dikonfirmasi sampai {$this->deadline('id')}."]],
        };

        return (new MailMessage)->subject("Booking {$this->code} {$subject}")->greeting('Halo!')
            ->lines([...$lines, "Kode booking: {$this->code}", "Unit: {$this->place}", "Menginap: {$this->stay('id')}", "Total: {$this->total}"]);
    }

    private function english(): MailMessage
    {
        [$subject, $lines] = match ($this->status) {
            BookingStatus::CONFIRMED => ['confirmed', ["Your booking at {$this->villa} is confirmed."]],
            BookingStatus::CANCELLED => ['cancelled', ["Your booking at {$this->villa} has been cancelled. Please book again if you still want to stay."]],
            default => ['awaiting confirmation', $this->accounts ? [
                "We received your booking request at {$this->villa}.",
                "Transfer {$this->total} to ".(count($this->accounts) > 1 ? 'one of these accounts' : 'this account').", then upload the receipt on the Check booking page of the villa website before {$this->deadline('en')}. Without a receipt by then, the booking is cancelled automatically.",
                ...$this->accountLines('en'),
                "Put booking code {$this->code} in the transfer note.",
            ] : ["We received your booking request at {$this->villa}. It is cancelled automatically if it is not confirmed by {$this->deadline('en')}."]],
        };

        return (new MailMessage)->subject("Booking {$this->code} {$subject}")->greeting('Hello!')
            ->lines([...$lines, "Booking code: {$this->code}", "Unit: {$this->place}", "Stay: {$this->stay('en')}", "Total: {$this->total}"]);
    }
}
