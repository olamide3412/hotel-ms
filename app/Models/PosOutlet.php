<?php

namespace App\Models;

use App\Enums\PosOutletTypeEnum;
use App\Traits\BelongsToHotel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PosOutlet extends Model
{
    use HasFactory, BelongsToHotel;

    protected $fillable = [
        'hotel_id',
        'name',
        'type',
        'description',
        'cover_image',
        'is_active',
    ];

    protected $casts = [
        'type' => PosOutletTypeEnum::class,
        'is_active' => 'boolean',
    ];

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }

    public function tables(): HasMany
    {
        return $this->hasMany(PosTable::class)->orderBy('label');
    }

    public function categories(): HasMany
    {
        return $this->hasMany(MenuCategory::class)->orderBy('sort_order');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(PosOrder::class);
    }
}
