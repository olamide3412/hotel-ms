<?php

namespace App\Models;

use App\Traits\BelongsToHotel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromoCode extends Model
{
    use BelongsToHotel;

    protected $guarded = [];

    protected $casts = [
        'room_type_id' => 'integer',
        'discount_value' => 'decimal:2',
        'min_order_amount' => 'decimal:2',
        'max_uses' => 'integer',
        'used_count' => 'integer',
        'expires_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    public function isValidForRoomType(?int $roomTypeId): bool
    {
        if ($this->room_type_id === null) {
            return true;
        }

        return $roomTypeId !== null && (int) $this->room_type_id === (int) $roomTypeId;
    }

    public function isValidForAmount(float $amount, ?int $roomTypeId = null): bool
    {
        if (! $this->is_active) return false;
        if ($this->expires_at && $this->expires_at->isPast()) return false;
        if ($this->max_uses !== null && $this->used_count >= $this->max_uses) return false;
        if ($amount < (float) $this->min_order_amount) return false;
        if (! $this->isValidForRoomType($roomTypeId)) return false;

        return true;
    }

    public function calculateDiscount(float $amount, ?int $roomTypeId = null): float
    {
        if (! $this->isValidForAmount($amount, $roomTypeId)) return 0.0;

        if ($this->discount_type === 'percent') {
            return round($amount * ((float) $this->discount_value / 100), 2);
        }

        return min($amount, round((float) $this->discount_value, 2));
    }
}
