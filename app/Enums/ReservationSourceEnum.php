<?php

namespace App\Enums;

enum ReservationSourceEnum: string
{
    case WalkIn = 'walk_in';
    case Phone = 'phone';
    case Online = 'online';
    case Agent = 'agent';
}
