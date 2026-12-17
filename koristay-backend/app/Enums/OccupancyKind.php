<?php

namespace App\Enums;

enum OccupancyKind: string
{
    case Booking = 'booking';
    case Block = 'block';
    case External = 'external';
}
