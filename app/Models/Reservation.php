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
        'arrival_date' => 'date:Y-m-d',
        'departure_date' => 'date:Y-m-d',
        'hold_expires_at' => 'datetime',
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

    /**
     * Reservations actively occupying room inventory (ignores expired unpaid tentative holds).
     */
    public function scopeOccupyingInventory($query)
    {
        return $query
            ->whereIn('status', [
                ReservationStatusEnum::Tentative->value,
                ReservationStatusEnum::Confirmed->value,
                ReservationStatusEnum::CheckedIn->value,
            ])
            ->where(function ($q) {
                $q->where('status', '!=', ReservationStatusEnum::Tentative->value)
                  ->orWhereNull('hold_expires_at')
                  ->orWhere('hold_expires_at', '>', Carbon::now());
            });
    }

    /**
     * Checked-in stays whose checkout time (12:00 PM Africa/Lagos on departure date) has passed.
     */
    public function scopeOverdueCheckout($query, ?Carbon $now = null)
    {
        $nowLagos = ($now ? $now->copy() : Carbon::now())->setTimezone('Africa/Lagos');
        $todayStr = $nowLagos->toDateString();
        $pastCheckoutCutoff = $nowLagos->hour >= 12;

        return $query
            ->where('status', ReservationStatusEnum::CheckedIn->value)
            ->where(function ($q) use ($todayStr, $pastCheckoutCutoff) {
                $q->whereDate('departure_date', '<', $todayStr);
                if ($pastCheckoutCutoff) {
                    $q->orWhereDate('departure_date', '=', $todayStr);
                }
            });
    }

    public function isOverdueCheckout(?Carbon $now = null): bool
    {
        if ($this->status !== ReservationStatusEnum::CheckedIn || ! $this->departure_date) {
            return false;
        }

        $nowLagos = ($now ? $now->copy() : Carbon::now())->setTimezone('Africa/Lagos');
        $todayStr = $nowLagos->toDateString();
        $depStr = Carbon::parse($this->departure_date)->toDateString();

        if ($depStr < $todayStr) {
            return true;
        }

        return $depStr === $todayStr && $nowLagos->hour >= 12;
    }

    /**
     * A reservation can be cancelled before check-in (tentative/confirmed),
     * or on the exact same calendar day of check-in (Africa/Lagos) for accidental check-ins.
     * Once 1+ night has passed after check-in, staff must use Early Checkout or Check Out.
     */
    public function canBeCancelled(?Carbon $now = null): bool
    {
        if (in_array($this->status, [ReservationStatusEnum::Cancelled, ReservationStatusEnum::CheckedOut], true)) {
            return false;
        }

        if ($this->status === ReservationStatusEnum::CheckedIn) {
            $todayLagos = ($now ? $now->copy() : Carbon::now())->setTimezone('Africa/Lagos')->toDateString();
            $checkInDate = $this->actual_check_in_at
                ? Carbon::parse($this->actual_check_in_at)->setTimezone('Africa/Lagos')->toDateString()
                : Carbon::parse($this->arrival_date)->toDateString();

            return $todayLagos <= $checkInDate;
        }

        return true;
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
