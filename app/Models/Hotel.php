<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Hotel extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'vat_rate_bps' => 'integer',
        'service_charge_rate_bps' => 'integer',
        'consumption_tax_rate_bps' => 'integer',
        'is_active' => 'boolean',
        'caution_fee_amount' => 'decimal:2',
        'max_advance_booking_days' => 'integer',
        'max_online_stay_nights' => 'integer',
        'cover_images' => 'array',
        'social_links' => 'array',
        'feature_flags' => 'array',
        'payment_gateway_config' => 'array',
        'sms_config' => 'array',
    ];

    protected $hidden = [
        'payment_gateway_config',
        'sms_config',
    ];

    public function resolvedFeatures(): array
    {
        $defaults = \App\Enums\HotelFeatureEnum::defaults();
        $stored = is_array($this->feature_flags) ? $this->feature_flags : [];

        $resolved = [];
        foreach ($defaults as $key => $defaultVal) {
            $resolved[$key] = array_key_exists($key, $stored) ? (bool) $stored[$key] : $defaultVal;
        }

        return $resolved;
    }

    public function hasFeature(string|\App\Enums\HotelFeatureEnum $feature): bool
    {
        $key = $feature instanceof \App\Enums\HotelFeatureEnum ? $feature->value : $feature;
        $resolved = $this->resolvedFeatures();

        return (bool) ($resolved[$key] ?? false);
    }

    public function setFeature(string|\App\Enums\HotelFeatureEnum $feature, bool $enabled): void
    {
        $key = $feature instanceof \App\Enums\HotelFeatureEnum ? $feature->value : $feature;
        $flags = $this->resolvedFeatures();
        $flags[$key] = $enabled;
        $this->update(['feature_flags' => $flags]);
    }

    public function roomTypes(): HasMany
    {
        return $this->hasMany(RoomType::class);
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function guests(): HasMany
    {
        return $this->hasMany(Guest::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'current_hotel_id');
    }
}
