<?php

namespace App\Enums;

enum LeaveTypeEnum: string
{
    case Annual = 'annual';
    case Sick = 'sick';
    case Casual = 'casual';
    case Maternity = 'maternity';
    case Unpaid = 'unpaid';

    public function label(): string
    {
        return match ($this) {
            self::Annual => 'Annual Leave',
            self::Sick => 'Sick Leave',
            self::Casual => 'Casual Leave',
            self::Maternity => 'Maternity Leave',
            self::Unpaid => 'Unpaid Leave',
        };
    }
}
