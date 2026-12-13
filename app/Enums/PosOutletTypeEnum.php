<?php

namespace App\Enums;

enum PosOutletTypeEnum: string
{
    case Restaurant = 'restaurant';
    case Bar = 'bar';
    case RoomService = 'room_service';
    case Lounge = 'lounge';
    case Services = 'services';
    case Reception = 'reception';

    public function label(): string
    {
        return match ($this) {
            self::Restaurant => 'Restaurant & Kitchen',
            self::Bar => 'Bar & Grill',
            self::RoomService => 'Room Service',
            self::Lounge => 'Executive Lounge',
            self::Services => 'Recreation & Services (Pool, Gym, Spa)',
            self::Reception => 'Reception & Concierge Services',
        };
    }
}
