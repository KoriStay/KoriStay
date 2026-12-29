<?php

namespace App\Exceptions;

use App\Enums\CalendarFeedError;
use RuntimeException;

class CalendarUnreadableException extends RuntimeException
{
    public function __construct(public readonly CalendarFeedError $error)
    {
        parent::__construct($error->value);
    }
}
