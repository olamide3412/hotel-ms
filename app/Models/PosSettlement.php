<?php

namespace App\Models;

use App\Enums\PosSettlementMethodEnum;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PosSettlement extends Model
{
    use HasFactory;

    protected $fillable = [
        'pos_order_id',
        'method',
        'amount',
        'folio_item_id',
        'reference',
        'bank_name',
        'cashier_id',
    ];

    protected $casts = [
        'method' => PosSettlementMethodEnum::class,
        'amount' => 'decimal:2',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(PosOrder::class, 'pos_order_id');
    }

    public function folioItem(): BelongsTo
    {
        return $this->belongsTo(FolioItem::class);
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }
}
