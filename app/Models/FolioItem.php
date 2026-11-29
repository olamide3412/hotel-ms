<?php

namespace App\Models;

use App\Enums\FolioItemSourceEnum;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class FolioItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'folio_id',
        'source_type',
        'source_reference_type',
        'source_reference_id',
        'description',
        'quantity',
        'unit_price',
        'amount',
        'is_void',
        'voided_by',
        'void_reason',
        'voided_at',
        'posted_by',
    ];

    protected $casts = [
        'source_type' => FolioItemSourceEnum::class,
        'quantity' => 'integer',
        'unit_price' => 'decimal:2',
        'amount' => 'decimal:2',
        'is_void' => 'boolean',
        'voided_at' => 'datetime',
    ];

    public function folio(): BelongsTo
    {
        return $this->belongsTo(Folio::class);
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function sourceReference(): MorphTo
    {
        return $this->morphTo();
    }

    public function getAmountKoboAttribute(): int
    {
        return (int) round(((float) ($this->amount ?? 0)) * 100);
    }

    public function getUnitPriceKoboAttribute(): int
    {
        return (int) round(((float) ($this->unit_price ?? 0)) * 100);
    }
}
