<?php

namespace App\Models;

use App\Enums\PaymentMethodEnum;
use App\Traits\BelongsToHotel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    use HasFactory, BelongsToHotel;

    protected $fillable = [
        'hotel_id',
        'folio_id',
        'payment_number',
        'method',
        'amount',
        'reference',
        'bank_name',
        'notes',
        'gateway_response',
        'received_by',
        'received_at',
    ];

    protected $casts = [
        'method' => PaymentMethodEnum::class,
        'amount' => 'decimal:2',
        'received_at' => 'datetime',
        'gateway_response' => 'array',
    ];

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }

    public function folio(): BelongsTo
    {
        return $this->belongsTo(Folio::class);
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
