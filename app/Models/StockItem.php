<?php

namespace App\Models;

use App\Enums\StockUnitEnum;
use App\Traits\BelongsToHotel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockItem extends Model
{
    use HasFactory, BelongsToHotel;

    protected $fillable = [
        'hotel_id',
        'stock_category_id',
        'name',
        'sku',
        'unit',
        'reorder_level',
        'current_quantity',
        'cost_per_unit',
        'is_active',
    ];

    protected $casts = [
        'unit' => StockUnitEnum::class,
        'current_quantity' => 'float',
        'reorder_level' => 'float',
        'cost_per_unit' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(StockCategory::class, 'stock_category_id');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(StockAdjustment::class)->latest();
    }

    public function purchaseOrderItems(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function isLowStock(): bool
    {
        return $this->current_quantity <= $this->reorder_level;
    }

    public function getCostPerUnitKoboAttribute(): int
    {
        return (int) round(((float) ($this->cost_per_unit ?? 0)) * 100);
    }

    public function scopeLowStock(Builder $query): Builder
    {
        return $query->whereColumn('current_quantity', '<=', 'reorder_level');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
