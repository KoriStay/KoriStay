<?php

namespace App\Enums;

enum PlatformFeeKind: string
{
    case FreePlan = 'free_plan';
    case Marketplace = 'marketplace';
}
