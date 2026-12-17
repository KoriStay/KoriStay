<?php

namespace App\Notifications;

use App\Enums\ProofRejection;
use App\Models\Booking;
use App\Support\EmailText;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class GuestProofRejected extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use BookingMail {
        __construct as private copyBooking;
    }

    private ?string $message;

    public function __construct(Booking $booking, private ProofRejection $reason, ?string $message)
    {
        $this->copyBooking($booking);
        $this->message = $message === null ? null : EmailText::plain($message);
    }

    /**
     * Written in the language of the booking. The message is typed by staff, never by the guest.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $english = $this->locale === 'en';
        $reason = match ($this->reason) {
            ProofRejection::FundsNotReceived => $english ? 'The transfer has not arrived in the villa account.' : 'Dana belum masuk ke rekening villa.',
            ProofRejection::AmountMismatch => $english ? 'The amount transferred does not match the total.' : 'Jumlah transfer tidak sesuai dengan total.',
            ProofRejection::Unreadable => $english ? 'The proof could not be read.' : 'Bukti transfer tidak terbaca.',
            ProofRejection::Other => $english ? 'The proof could not be accepted.' : 'Bukti transfer belum dapat diterima.',
        };
        $deadline = $this->deadline($english ? 'en' : 'id');

        $mail = (new MailMessage)
            ->subject($english ? "Booking {$this->code}: transfer proof needs another look" : "Booking {$this->code}: bukti transfer perlu dikirim ulang")
            ->greeting($english ? 'Hello!' : 'Halo!')
            ->line($english ? "{$this->villa} could not accept the transfer proof for your booking." : "{$this->villa} belum dapat menerima bukti transfer untuk booking Anda.")
            ->line($reason);
        if ($this->message) {
            $mail->line(($english ? 'Note from the villa: ' : 'Catatan dari villa: ').$this->message);
        }
        $mail->line($english
            ? "Please send a new proof before {$deadline}. After that the booking is cancelled automatically."
            : "Silakan kirim bukti baru sebelum {$deadline}. Setelah itu booking batal otomatis.")
            ->line(($english ? 'Booking code: ' : 'Kode booking: ').$this->code)
            ->line('Total: '.$this->total)
            // The guest may have paid already, so the accounts are a reference and not a request to pay again.
            ->lines($this->accounts ? [
                $english ? 'Villa accounts, in case you still need to transfer:' : 'Rekening villa, bila Anda masih perlu transfer:',
                ...$this->accountLines($english ? 'en' : 'id'),
            ] : [])
            ->salutation($this->villa);

        return $this->contact ? $mail->replyTo($this->contact, $this->villa) : $mail;
    }
}
