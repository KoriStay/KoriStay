<?php

namespace App\Notifications;

use App\Enums\InvitationType;
use App\Enums\TenantStatus;
use App\Models\Scopes\TenantScope;
use App\Models\TenantInvitation;
use App\Support\EmailText;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;

trait WorkspaceInvitation
{
    use Queueable;

    abstract protected function type(): InvitationType;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public function __construct(private string $workspace, private string $token)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        // A queued message can be superseded before the worker processes it.
        return TenantInvitation::withoutGlobalScope(TenantScope::class)
            ->where('type', $this->type())
            ->where('token_hash', hash('sha256', $this->token))
            ->where('email', $notifiable->routeNotificationFor('mail'))
            ->whereNull('accepted_at')->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->whereHas('tenant', fn ($query) => $query->where('status', $this->type() === InvitationType::Owner ? TenantStatus::PendingActivation : TenantStatus::Active))
            ->exists();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $owner = $this->type() === InvitationType::Owner;
        $workspace = EmailText::plain($this->workspace);
        $message = (new MailMessage)
            ->subject($owner ? 'Your KoriStay owner invitation' : 'Your KoriStay staff invitation')
            ->line($owner ? "You have been invited to manage {$workspace} as its owner." : "You have been invited to join {$workspace} as staff.")
            ->line('Sign in or register with this email address. Verify your email, then accept the invitation using this private code.')
            ->line($this->token)
            ->line('The invitation expires 72 hours after it was issued. Do not share this code.');

        if ($url = config('app.frontend_url')) {
            $message->action('Review invitation', rtrim($url, '/').'/invitations/accept#token='.$this->token);
        }

        return $message;
    }
}
