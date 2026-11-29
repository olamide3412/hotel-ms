<?php

namespace App\Models;

use App\Enums\ReservationSourceEnum;
use App\Enums\ReservationStatusEnum;
use App\Support\Money;
use App\Traits\BelongsToHotel;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Reservation extends Model
{
    use HasFactory, SoftDeletes, BelongsToHotel;

    protected $guarded = [];

    protected $casts = [
        'status' => ReservationStatusEnum::class,
        'source' => ReservationSourceEnum::class,
        'arrival_date' => 'date',
        'departure_date' => 'date',
        'actual_check_in_at' => 'datetime',
        'actual_check_out_at' => 'datetime',
        'rate_applied' => 'decimal:2',
        'deposit_required' => 'decimal:2',
        'adults' => 'integer',
        'children' => 'integer',
    ];

    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(ReservationStatusHistory::class);
    }

    public function folio(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Folio::class);
    }

    public function getNightsCountAttribute(): int
    {
        if (!$this->arrival_date || !$this->departure_date) return 1;
        $diff = Carbon::parse($this->arrival_date)->diffInDays(Carbon::parse($this->departure_date));
        return max(1, $diff);
    }

    public function getTotalCostAttribute(): string
    {
        return bcmul((string) ($this->rate_applied ?? '0.00'), (string) $this->nights_count, 2);
    }

    public function getRateAppliedMoneyAttribute(): Money
    {
        return Money::of($this->rate_applied ?? 0);
    }

    public function getTotalCostMoneyAttribute(): Money
    {
        return Money::of($this->total_cost);
    }
}
