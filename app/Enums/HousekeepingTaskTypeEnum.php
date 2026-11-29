<?php

namespace App\Enums;

enum HousekeepingTaskTypeEnum: string
{
    case Cleaning = 'cleaning';
    case Inspection = 'inspection';
    case Maintenance = 'maintenance';

    public function label(): string
    {
        return match ($this) {
            self::Cleaning => 'Cleaning',
            self::Inspection => 'Inspection',
            self::Maintenance => 'Maintenance',
        };
    }
}
