<?php

namespace App\Enums;

enum ProofRejection: string
{
    case FundsNotReceived = 'funds_not_received';
    case AmountMismatch = 'amount_mismatch';
    case Unreadable = 'unreadable';
    case Other = 'other';
}
