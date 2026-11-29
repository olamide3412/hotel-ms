<?php

namespace App\Models;

use App\Enums\PurchaseOrderStatusEnum;
use App\Traits\BelongsToHotel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    use HasFactory, BelongsToHotel;

    protected $fillable = [
        'hotel_id',
        'supplier_id',
        'po_number',
        'status',
        'ordered_by',
        'ordered_at',
        'received_at',
        'received_by',
        'total',
        'notes',
    ];

    protected $casts = [
        'status' => PurchaseOrderStatusEnum::class,
        'ordered_at' => 'datetime',
        'received_at' => 'datetime',
        'total' => 'decimal:2',
    ];

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function orderedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ordered_by');
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function getTotalKoboAttribute(): int
    {
        return (int) round(((float) ($this->total ?? 0)) * 100);
    }
}
