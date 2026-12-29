<?php

namespace App\Notifications;

use App\Models\MaintenanceReport;
use App\Models\Tenant;
use App\Support\EmailText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MaintenanceReported extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300];

    private string $villa;

    private string $unit;

    private string $reporter;

    private string $description;

    private bool $urgent;

    private bool $photo;

    /** Copies plain values, because a queue worker has no tenant to reload the report with. */
    public function __construct(MaintenanceReport $report, Tenant $tenant)
    {
        $this->afterCommit();
        $this->villa = EmailText::plain($tenant->name);
        $this->unit = EmailText::plain($report->unit->name);
        $this->reporter = EmailText::plain($report->reporter->name);
        $this->description = EmailText::plain($report->description);
        $this->urgent = $report->affects_guest;
        $this->photo = $report->photo_path !== null;
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->subject(($this->urgent ? 'Mengganggu tamu: k' : 'K')."erusakan di {$this->unit}")->greeting('Halo!')
            ->line("{$this->reporter} melaporkan kerusakan di unit {$this->unit} ({$this->villa}):")
            ->line($this->description)
            ->lineIf($this->urgent, 'Kerusakan ini mengganggu tamu sekarang.')
            ->lineIf($this->photo, 'Fotonya bisa dilihat di KoriStay.')
            ->line('Setelah diperbaiki, tandai laporan ini sebagai beres.')
            ->salutation('Salam, KoriStay');
        if ($url = config('app.frontend_url')) {
            $message->action('Buka KoriStay', $url);
        }

        return $message;
    }
}
