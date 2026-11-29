<?php

namespace App\Enums;

enum HousekeepingTaskStatusEnum: string
{
    case Pending = 'pending';
    case InProgress = 'in_progress';
    case Done = 'done';
    case Verified = 'verified';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::InProgress => 'In Progress',
            self::Done => 'Done (Awaiting Inspection)',
            self::Verified => 'Verified',
        };
    }
}
