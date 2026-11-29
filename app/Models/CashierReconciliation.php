<?php

namespace App\Models;

use App\Traits\BelongsToHotel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashierReconciliation extends Model
{
    use BelongsToHotel;

    protected $guarded = [];

    protected $casts = [
        'shift_date' => 'date',
        'reconciled_at' => 'datetime',
    ];

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }
}

