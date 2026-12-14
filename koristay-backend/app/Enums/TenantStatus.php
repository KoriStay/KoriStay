<?php

namespace App\Enums;

enum TenantStatus: string
{
    case PendingActivation = 'pending_activation';
    case Active = 'active';
    case Suspended = 'suspended';
}
