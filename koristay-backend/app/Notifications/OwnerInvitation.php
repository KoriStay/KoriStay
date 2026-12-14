<?php

namespace App\Notifications;

use App\Enums\InvitationType;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class OwnerInvitation extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use WorkspaceInvitation;

    protected function type(): InvitationType
    {
        return InvitationType::Owner;
    }
}
