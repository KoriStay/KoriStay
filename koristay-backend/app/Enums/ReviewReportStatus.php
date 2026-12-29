<?php

namespace App\Enums;

enum ReviewReportStatus: string
{
    case Open = 'open';
    case Decided = 'decided';
    case Withdrawn = 'withdrawn';
}
