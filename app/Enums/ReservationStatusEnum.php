<?php

namespace App\Enums;

enum ReservationStatusEnum: string
{
    case Tentative = 'tentative';
    case Confirmed = 'confirmed';
    case CheckedIn = 'checked_in';
    case CheckedOut = 'checked_out';
    case NoShow = 'no_show';
    case Cancelled = 'cancelled';
}
