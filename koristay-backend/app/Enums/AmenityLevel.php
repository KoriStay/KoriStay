<?php

namespace App\Enums;

/** Whether an amenity is shared by the whole property or belongs to one unit. */
enum AmenityLevel: string
{
    case Property = 'property';
    case Unit = 'unit';
}
