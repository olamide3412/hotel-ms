<?php

namespace App\Models;

use App\Enums\PosOrderStatusEnum;
use App\Traits\BelongsToHotel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PosOrder extends Model
{
    use HasFactory, BelongsToHotel;

    protected $fillable = [
        'hotel_id',
        'pos_outlet_id',
        'pos_table_id',
        'reservation_id',
        'order_number',
        'status',
        'guest_name',
        'opened_by',
        'opened_at',
        'settled_at',
        'notes',
    ];

    protected $casts = [
        'status' => PosOrderStatusEnum::class,
        'opened_at' => 'datetime',
        'settled_at' => 'datetime',
    ];

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(PosOutlet::class, 'pos_outlet_id');
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(PosTable::class, 'pos_table_id');
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PosOrderItem::class);
    }

    public function activeItems(): HasMany
    {
        return $this->hasMany(PosOrderItem::class)->where('status', '!=', 'voided');
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(PosSettlement::class);
    }

    public function subtotal(): string
    {
        return number_format((float) $this->activeItems()->sum('total_price'), 2, '.', '');
    }

    public function totalSettled(): string
    {
        return number_format((float) $this->settlements()->sum('amount'), 2, '.', '');
    }

    public function balance(): string
    {
        $diff = bcsub($this->subtotal(), $this->totalSettled(), 2);
        return (float) $diff < 0 ? '0.00' : $diff;
    }

    public function subtotalKobo(): int
    {
        return (int) round(((float) $this->subtotal()) * 100);
    }

    public function totalSettledKobo(): int
    {
        return (int) round(((float) $this->totalSettled()) * 100);
    }

    public function balanceKobo(): int
    {
        return (int) round(((float) $this->balance()) * 100);
    }

    public function isSettled(): bool
    {
        return $this->status === PosOrderStatusEnum::Settled || ((float) $this->subtotal() > 0 && (float) $this->balance() == 0);
    }
}
