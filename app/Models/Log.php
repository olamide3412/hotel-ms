<?php

namespace App\Models;

use App\Traits\BelongsToHotel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Log extends Model
{
    use BelongsToHotel;

    protected $guarded = [];

    protected $casts = [
        'changes' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $log) {
            if (empty($log->hotel_id) && ! empty($log->user_id)) {
                $log->hotel_id = User::whereKey($log->user_id)->value('current_hotel_id');
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
