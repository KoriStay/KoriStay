<?php

namespace App\Enums;

enum PaymentAccountStatus: string
{
    case Pending = 'pending';
    case Verified = 'verified';
    case Rejected = 'rejected';
    case Disabled = 'disabled';
}
