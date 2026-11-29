<?php

namespace App\Enums;

enum StockUnitEnum: string
{
    case Pcs = 'pcs';
    case Kg = 'kg';
    case Litre = 'litre';
    case Carton = 'carton';
    case Pack = 'pack';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Pcs => 'Pieces (pcs)',
            self::Kg => 'Kilograms (kg)',
            self::Litre => 'Litres (L)',
            self::Carton => 'Cartons (ctn)',
            self::Pack => 'Packs (pk)',
            self::Other => 'Other',
        };
    }
}
