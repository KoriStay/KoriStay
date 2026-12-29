<?php

namespace App\Enums;

enum ChangeRequestArea: string
{
    case Price = 'price';
    case Unit = 'unit';
    case Amenity = 'amenity';
    case Message = 'message';
    case Website = 'website';
}
