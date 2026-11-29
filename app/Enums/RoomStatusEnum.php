<?php

namespace App\Enums;

enum RoomStatusEnum: string
{
    case Available = 'available';
    case Occupied = 'occupied';
    case Dirty = 'dirty';
    case Cleaning = 'cleaning';
    case OutOfService = 'out_of_service';
    case Maintenance = 'maintenance';
}
