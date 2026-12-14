<?php

namespace App\Enums;

enum TenantMemberStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Removed = 'removed';
}
