<?php

namespace App\Models;

use App\Enums\PosTableStatusEnum;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PosTable extends Model
{
    use HasFactory;

    protected $fillable = [
        'pos_outlet_id',
        'label',
        'capacity',
        'status',
    ];

    protected $casts = [
        'status' => PosTableStatusEnum::class,
        'capacity' => 'integer',
    ];

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(PosOutlet::class, 'pos_outlet_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(PosOrder::class, 'pos_table_id');
    }

    public function activeOrder()
    {
        return $this->hasOne(PosOrder::class, 'pos_table_id')
            ->whereNotIn('status', ['settled', 'voided'])
            ->latest('opened_at');
    }
}
