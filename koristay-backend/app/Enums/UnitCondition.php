<?php

namespace App\Enums;

/** Clean means cleaned, but not prepared for a guest yet. */
enum UnitCondition: string
{
    case Ready = 'ready';
    case Clean = 'clean';
    case Cleaning = 'cleaning';
    case Dirty = 'dirty';
}
