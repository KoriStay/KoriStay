<?php

namespace App\Enums;

/** Used means that the villa kept it to settle the bill. */
enum DepositKind: string
{
    case Received = 'received';
    case Returned = 'returned';
    case Used = 'used';
}
