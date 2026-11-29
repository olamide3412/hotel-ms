<?php

namespace App\Enums;

enum StockAdjustmentTypeEnum: string
{
    case In = 'in';
    case Out = 'out';
    case Wastage = 'wastage';
    case CountCorrection = 'count_correction';

    public function label(): string
    {
        return match ($this) {
            self::In => 'Stock In / Intake',
            self::Out => 'Stock Out / Usage',
            self::Wastage => 'Wastage / Spoilage / Damage',
            self::CountCorrection => 'Count Correction',
        };
    }
}
