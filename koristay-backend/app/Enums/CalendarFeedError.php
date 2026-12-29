<?php

namespace App\Enums;

/** Why the last reading of another calendar went wrong. The dates from the reading before it stay closed. */
enum CalendarFeedError: string
{
    /** No answer, or an answer that says to try later. */
    case Unreachable = 'unreachable';

    /** The address no longer works. The owner needs to copy a new one. */
    case NotFound = 'not_found';

    /** The answer is not a calendar, or only a part of one. */
    case Invalid = 'invalid';

    /** Read, except for entries KoriStay does not understand, such as repeating ones. */
    case Incomplete = 'incomplete';
}
