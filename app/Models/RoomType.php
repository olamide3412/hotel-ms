<?php

namespace App\Models;

use App\Support\Money;
use App\Traits\BelongsToHotel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RoomType extends Model
{
    use HasFactory, BelongsToHotel;

    protected $guarded = [];

    protected $casts = [
        'base_rate' => 'decimal:2',
        'max_occupancy' => 'integer',
        'amenities' => 'array',
        'images' => 'array',
        'is_active' => 'boolean',
    ];

    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function getBaseRateMoneyAttribute(): Money
    {
        return Money::of($this->base_rate ?? 0);
    }
}
