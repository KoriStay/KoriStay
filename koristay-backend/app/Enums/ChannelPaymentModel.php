<?php

namespace App\Enums;

/** Who collects the money of a reservation from another site. */
enum ChannelPaymentModel: string
{
    case OtaCollect = 'ota_collect';
    case HotelCollect = 'hotel_collect';
}
