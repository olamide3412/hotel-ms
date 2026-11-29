<?php

namespace App\Models;

use App\Enums\PosOrderItemStatusEnum;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PosOrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'pos_order_id',
        'menu_item_id',
        'quantity',
        'unit_price',
        'total_price',
        'notes',
        'status',
        'void_reason',
    ];

    protected $casts = [
        'status' => PosOrderItemStatusEnum::class,
        'quantity' => 'integer',
        'unit_price' => 'decimal:2',
        'total_price' => 'decimal:2',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(PosOrder::class, 'pos_order_id');
    }

    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class, 'menu_item_id');
    }

    public function getTotalPriceKoboAttribute(): int
    {
        return (int) round(((float) ($this->total_price ?? 0)) * 100);
    }

    public function getUnitPriceKoboAttribute(): int
    {
        return (int) round(((float) ($this->unit_price ?? 0)) * 100);
    }
}
