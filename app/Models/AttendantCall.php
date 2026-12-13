<?php

namespace App\Models;

use App\Traits\BelongsToHotel;
use Illuminate\Database\Eloquent\Model;

class AttendantCall extends Model
{
    use BelongsToHotel;

    protected $guarded = [];

    protected $casts = [
        'resolved_at' => 'datetime',
    ];
}

