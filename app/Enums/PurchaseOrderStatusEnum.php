<?php

namespace App\Enums;

enum PurchaseOrderStatusEnum: string
{
    case Draft = 'draft';
    case Ordered = 'ordered';
    case Received = 'received';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Ordered => 'Ordered / Sent',
            self::Received => 'Received & Restocked',
            self::Cancelled => 'Cancelled',
        };
    }
}
