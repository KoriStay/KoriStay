<?php

namespace App\Notifications;

use App\Enums\ChangeRequestArea;
use App\Models\ChangeRequest;
use App\Models\Tenant;
use App\Support\EmailText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ChangeRequested extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300];

    private string $villa;

    private string $person;

    private ChangeRequestArea $area;

    private ?string $unit;

    private ?string $dates = null;

    private string $body;

    /** Copies plain values, because a queue worker has no tenant to reload the request with. */
    public function __construct(ChangeRequest $change, Tenant $tenant)
    {
        $this->afterCommit();
        $this->villa = EmailText::plain($tenant->name);
        $this->person = EmailText::plain($change->requester->name);
        $this->area = $change->area;
        $this->unit = $change->unit ? EmailText::plain($change->unit->name) : null;
        $this->body = EmailText::plain($change->body);
        if ($change->starts_on !== null) {
            $day = fn ($date) => $date->locale('id')->isoFormat('D MMMM YYYY');
            $this->dates = $change->starts_on->equalTo($change->ends_on) ? $day($change->starts_on) : $day($change->starts_on).' sampai '.$day($change->ends_on);
        }
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $wish = match ($this->area) {
            ChangeRequestArea::Price => 'perubahan harga',
            ChangeRequestArea::Unit => 'perubahan data unit',
            ChangeRequestArea::Amenity => 'perubahan fasilitas',
            ChangeRequestArea::Housekeeping => 'perubahan status kamar',
            ChangeRequestArea::Website => 'website diterbitkan',
        };
        $message = (new MailMessage)->subject("{$this->person} minta {$wish}")->greeting('Halo!')
            ->line("{$this->person} minta {$wish} di {$this->villa}.")
            ->lineIf($this->unit !== null, "Unit: {$this->unit}")
            ->lineIf($this->dates !== null, "Tanggal: {$this->dates}")
            ->line('Isi permintaan:')
            ->line($this->body)
            ->line($this->area === ChangeRequestArea::Website
                ? 'Permintaan ini selesai sendiri saat website diterbitkan. Bila belum bisa, tolak dengan alasannya.'
                : 'Setelah diubah, tandai permintaan ini selesai. Bila tidak bisa, tolak dengan alasannya.')
            ->salutation('Salam, KoriStay');
        if ($url = config('app.frontend_url')) {
            $message->action('Buka KoriStay', $url);
        }

        return $message;
    }
}
