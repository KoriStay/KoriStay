<?php

namespace App\Enums;

/** What KoriStay does with a reported review. */
enum ReviewDecision: string
{
    case Keep = 'keep';
    case Mask = 'mask';
    case Hide = 'hide';
}
