<?php

namespace App\Enums;

enum PropertyType: string
{
    case Villa = 'villa';
    case Hotel = 'hotel';
    case Resort = 'resort';
    case Apartment = 'apartment';
    case GuestHouse = 'guest_house';
    case Other = 'other';
}
