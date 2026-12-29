<?php

namespace App\Notifications;

use App\Enums\WebsiteDomainFailure;
use App\Models\Tenant;
use App\Models\WebsiteDomain;
use App\Support\EmailText;
use App\Support\SiteHost;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OwnerDomainFailed extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300];

    private string $villa;

    private string $hosts;

    private WebsiteDomainFailure $reason;

    private string $address;

    /**
     * Copies plain values, because a queue worker has no tenant to reload the domain with.
     *
     * @param  non-empty-list<WebsiteDomain>  $domains
     */
    public function __construct(Tenant $tenant, array $domains)
    {
        $this->afterCommit();
        $this->villa = EmailText::plain($tenant->name);
        $this->hosts = implode(' dan ', array_column($domains, 'host'));
        $this->reason = $domains[0]->failure;
        $this->address = SiteHost::primary($tenant);
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->subject("Domain {$this->hosts} perlu diperiksa")->greeting('Halo!');
        if ($this->reason === WebsiteDomainFailure::Ssl) {
            $message->line("Sertifikat HTTPS untuk {$this->hosts} belum bisa dibuat setelah 24 jam, jadi domain ini belum dipakai untuk website {$this->villa}.")
                ->line('Penyebab yang sering: record CAA di DNS domain itu menolak penerbit sertifikat. Tanyakan ke penyedia domain Anda.');
        } else {
            $message->line("{$this->hosts} sudah tiga hari tidak mengarah ke KoriStay, jadi domain ini tidak lagi dipakai untuk website {$this->villa}.")
                ->line('Periksa apakah domain masih aktif dan data DNS-nya masih sama dengan petunjuk di KoriStay.');
        }
        $message->line("Tamu tetap bisa membuka website di {$this->address}.")
            ->line('Setelah diperbaiki, buka pengaturan domain di KoriStay lalu tekan Periksa.')
            ->salutation('Salam, KoriStay');
        if ($url = config('app.frontend_url')) {
            $message->action('Buka KoriStay', $url);
        }

        return $message;
    }

    /** @param  list<WebsiteDomain>  $domains  Hosts that failed for the same reason */
    public static function send(Tenant $tenant, array $domains): void
    {
        if ($domains !== []) {
            $tenant->owner()?->notify(new self($tenant, $domains));
        }
    }
}
