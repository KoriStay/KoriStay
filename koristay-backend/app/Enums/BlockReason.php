<?php

namespace App\Enums;

enum BlockReason: string
{
    case Maintenance = 'maintenance';
    case OwnerUse = 'owner_use';
    case Other = 'other';
}
