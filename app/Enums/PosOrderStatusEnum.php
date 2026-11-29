<?php

namespace App\Enums;

enum PosOrderStatusEnum: string
{
    case Open = 'open';
    case SentToKitchen = 'sent_to_kitchen';
    case Ready = 'ready';
    case Served = 'served';
    case Settled = 'settled';
    case Voided = 'voided';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::SentToKitchen => 'Sent to Kitchen',
            self::Ready => 'Ready',
            self::Served => 'Served',
            self::Settled => 'Settled',
            self::Voided => 'Voided',
        };
    }
}
