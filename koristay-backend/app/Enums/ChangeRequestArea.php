<?php

namespace App\Enums;

enum ChangeRequestArea: string
{
    case Price = 'price';
    case Unit = 'unit';
    case Amenity = 'amenity';
    case Housekeeping = 'housekeeping';
    case Website = 'website';

    /** Whoever may look at something may ask for a change to it. */
    public function askedWith(): string
    {
        return match ($this) {
            self::Price, self::Unit, self::Amenity => 'units.view',
            self::Housekeeping => 'housekeeping.view',
            self::Website => 'website.view',
        };
    }

    /** Whoever may make the change answers the request. For rooms that is not the cleaner, but who runs the place. */
    public function answeredWith(): string
    {
        return match ($this) {
            self::Price, self::Unit, self::Amenity => 'units.update',
            self::Housekeeping => 'housekeeping.resolve',
            self::Website => 'website.publish',
        };
    }
}
