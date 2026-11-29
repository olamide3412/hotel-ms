<?php

namespace App\Enums;

enum PosOrderItemStatusEnum: string
{
    case New = 'new';
    case Acknowledged = 'acknowledged';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Served = 'served';
    case Voided = 'voided';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Acknowledged => 'Acknowledged',
            self::Preparing => 'Preparing',
            self::Ready => 'Ready',
            self::Served => 'Served',
            self::Voided => 'Voided',
        };
    }
}
