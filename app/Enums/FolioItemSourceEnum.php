<?php

namespace App\Enums;

enum FolioItemSourceEnum: string
{
    case RoomCharge = 'room_charge';
    case Pos = 'pos';
    case Misc = 'misc';
    case Laundry = 'laundry';
    case Discount = 'discount';
    case Tax = 'tax';
    case ServiceCharge = 'service_charge';

    public function label(): string
    {
        return match ($this) {
            self::RoomCharge => 'Room Charge',
            self::Pos => 'POS / Bar / Restaurant',
            self::Misc => 'Miscellaneous',
            self::Laundry => 'Laundry',
            self::Discount => 'Discount / Concession',
            self::Tax => 'Taxes & Levies',
            self::ServiceCharge => 'Service Charge',
        };
    }
}
