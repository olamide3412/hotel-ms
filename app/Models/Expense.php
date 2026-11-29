<?php

namespace App\Models;

use App\Enums\ExpenseCategoryEnum;
use App\Traits\BelongsToHotel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    use HasFactory, BelongsToHotel;

    protected $fillable = [
        'hotel_id',
        'category',
        'title',
        'amount',
        'date',
        'payment_method',
        'recorded_by',
        'vendor',
        'receipt_reference',
        'notes',
    ];

    protected $casts = [
        'category' => ExpenseCategoryEnum::class,
        'amount' => 'decimal:2',
        'date' => 'date',
    ];

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
