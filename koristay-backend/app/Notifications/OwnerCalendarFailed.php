<?php

namespace App\Notifications;

use App\Actions\Calendar\SyncCalendarFeeds;
use App\Enums\CalendarFeedError;
use App\Models\CalendarFeed;
use App\Support\EmailText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OwnerCalendarFailed extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300];

    private string $villa;

    private string $unit;

    private string $channel;

    /** Copies plain values, because a queue worker has no tenant to reload the connection with. */
    public function __construct(CalendarFeed $feed, private readonly CalendarFeedError $error)
    {
        $this->afterCommit();
        $this->villa = EmailText::plain($feed->tenant->name);
        $this->unit = EmailText::plain($feed->unit->name);
        $this->channel = $feed->channel->label();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->subject("Kalender {$this->channel} di {$this->unit} tidak terbaca")->greeting('Halo!')
            ->line('KoriStay sudah lebih dari '.SyncCalendarFeeds::PATIENCE_HOURS." jam tidak bisa membaca kalender {$this->channel} untuk unit {$this->unit} ({$this->villa}).")
            ->line("Pesanan baru di {$this->channel} belum menutup tanggal di KoriStay, jadi tamu bisa memesan tanggal yang sama.")
            ->line($this->error === CalendarFeedError::NotFound
                ? "Alamat kalendernya sudah tidak berlaku. Salin alamat baru dari {$this->channel}, lalu ganti di KoriStay."
                : 'Kami terus mencoba. Bila email ini tidak disusul perbaikan, periksa alamat kalendernya di KoriStay.')
            ->line('Tanggal yang sudah terbaca sebelumnya tetap tertutup.')
            ->salutation('Salam, KoriStay');
        if ($url = config('app.frontend_url')) {
            $message->action('Buka KoriStay', $url);
        }

        return $message;
    }
}
