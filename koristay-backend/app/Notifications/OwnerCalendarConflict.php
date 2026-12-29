<?php

namespace App\Notifications;

use App\Models\CalendarEvent;
use App\Models\CalendarFeed;
use App\Models\UnitOccupancy;
use App\Support\EmailText;
use App\Support\UnitCalendar;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OwnerCalendarConflict extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300];

    private string $villa;

    private string $unit;

    private string $channel;

    /** @var list<string> */
    private array $clashes;

    /**
     * Copies plain values, because a queue worker has no tenant to reload the events with.
     *
     * @param  non-empty-list<CalendarEvent>  $events
     */
    public function __construct(CalendarFeed $feed, array $events)
    {
        $this->afterCommit();
        $this->villa = EmailText::plain($feed->tenant->name);
        $this->unit = EmailText::plain($feed->unit->name);
        $this->channel = $feed->channel->label();
        $this->clashes = array_map(fn (CalendarEvent $event) => $event->starts_on->locale('id')->isoFormat('D MMMM YYYY').' sampai '
            .$event->ends_on->locale('id')->isoFormat('D MMMM YYYY').', bentrok dengan booking '
            .UnitCalendar::bookings($event, $feed->unit_id)->map(fn (UnitOccupancy $range) => $range->booking->booking_code)->implode(', '), $events);
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->subject("Tanggal bentrok di {$this->unit}")->greeting('Halo!')
            ->line("Kalender {$this->channel} menutup tanggal di unit {$this->unit} ({$this->villa}) yang sudah dipesan lewat KoriStay:");
        foreach ($this->clashes as $clash) {
            $message->line($clash);
        }
        $message->line("Buka {$this->channel} dan periksa apakah ada tamu lain di tanggal itu. Bila ada, hubungi salah satu tamu secepatnya.")
            ->line('Setelah selesai, tandai bentrok ini sebagai sudah ditangani di KoriStay.')
            ->salutation('Salam, KoriStay');
        if ($url = config('app.frontend_url')) {
            $message->action('Buka KoriStay', $url);
        }

        return $message;
    }
}
