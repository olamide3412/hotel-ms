<?php

namespace App\Enums;

enum PosOutletTypeEnum: string
{
    case Restaurant = 'restaurant';
    case Bar = 'bar';
    case RoomService = 'room_service';
    case Lounge = 'lounge';

    public function label(): string
    {
        return match ($this) {
            self::Restaurant => 'Restaurant',
            self::Bar => 'Bar & Grill',
            self::RoomService => 'Room Service',
            self::Lounge => 'Executive Lounge',
        };
    }
}
