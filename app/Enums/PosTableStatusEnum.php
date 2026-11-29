<?php

namespace App\Enums;

enum PosTableStatusEnum: string
{
    case Free = 'free';
    case Occupied = 'occupied';
    case Reserved = 'reserved';

    public function label(): string
    {
        return match ($this) {
            self::Free => 'Free',
            self::Occupied => 'Occupied',
            self::Reserved => 'Reserved',
        };
    }
}
