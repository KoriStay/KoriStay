<?php

namespace App\Enums;

enum ChangeRequestStatus: string
{
    case Open = 'open';
    case Done = 'done';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
}
