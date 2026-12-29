<?php

namespace App\Enums;

enum ChannelConnectionStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Failing = 'failing';
    case Disabled = 'disabled';
}
