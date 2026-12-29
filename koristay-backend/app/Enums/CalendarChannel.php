<?php

namespace App\Enums;

/** Booking sites whose calendars a unit can be connected to. A unit has one connection per site, and any number of others. */
enum CalendarChannel: string
{
    case Airbnb = 'airbnb';
    case BookingCom = 'booking_com';
    case Agoda = 'agoda';
    case Vrbo = 'vrbo';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Airbnb => 'Airbnb',
            self::BookingCom => 'Booking.com',
            self::Agoda => 'Agoda',
            self::Vrbo => 'Vrbo',
            self::Other => 'kalender lain',
        };
    }

    /**
     * Airbnb names nights that its own settings or the host closed, so those are no second guest. Other sites use one
     * text for guests and closed nights.
     */
    public function onlyClosed(string $summary): bool
    {
        return $this === self::Airbnb && stripos($summary, 'not available') !== false;
    }
}
