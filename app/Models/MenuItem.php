<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MenuItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'menu_category_id',
        'name',
        'description',
        'price',
        'is_taxable',
        'is_service_chargeable',
        'is_available',
        'image_path',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'is_taxable' => 'boolean',
        'is_service_chargeable' => 'boolean',
        'is_available' => 'boolean',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(MenuCategory::class, 'menu_category_id');
    }

    public function stations(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(KitchenStation::class, 'menu_item_station')
            ->withTimestamps();
    }

    public function getFormattedPriceAttribute(): string
    {
        return Money::of($this->price ?? 0)->format();
    }

    public function getPriceKoboAttribute(): int
    {
        return (int) round(((float) ($this->price ?? 0)) * 100);
    }
}
