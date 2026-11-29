<?php

namespace App\Traits;

use App\Models\Hotel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToHotel
{
    public static function bootBelongsToHotel(): void
    {
        // Automatically set hotel_id on creation if authenticated and not explicitly passed
        static::creating(function ($model) {
            if (empty($model->hotel_id) && auth()->check() && auth()->user()->current_hotel_id) {
                $model->hotel_id = auth()->user()->current_hotel_id;
            }
        });

        // Global scope restricting to active hotel
        static::addGlobalScope('hotel', function (Builder $builder) {
            if (auth()->check() && auth()->user()->current_hotel_id) {
                // If user is super admin and explicitly requesting all hotels, we can allow without scope,
                // otherwise enforce current_hotel_id:
                $builder->where($builder->getModel()->getTable() . '.hotel_id', auth()->user()->current_hotel_id);
            }
        });
    }

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }
}
