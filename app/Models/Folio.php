<?php

namespace App\Models;

use App\Enums\FolioStatusEnum;
use App\Traits\BelongsToHotel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Folio extends Model
{
    use HasFactory, BelongsToHotel, SoftDeletes;

    protected $fillable = [
        'hotel_id',
        'reservation_id',
        'guest_id',
        'folio_number',
        'status',
        'opened_at',
        'closed_at',
        'notes',
    ];

    protected $casts = [
        'status' => FolioStatusEnum::class,
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(FolioItem::class);
    }

    public function activeItems(): HasMany
    {
        return $this->hasMany(FolioItem::class)->where('is_void', false);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('received_at', 'desc');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->orderBy('issued_at', 'desc');
    }

    public function totalCharges(): string
    {
        return number_format((float) $this->activeItems()->sum('amount'), 2, '.', '');
    }

    public function totalPayments(): string
    {
        return number_format((float) $this->payments()->sum('amount'), 2, '.', '');
    }

    public function balance(): string
    {
        return bcsub($this->totalCharges(), $this->totalPayments(), 2);
    }

    public function totalChargesKobo(): int
    {
        return (int) round(((float) $this->totalCharges()) * 100);
    }

    public function totalPaymentsKobo(): int
    {
        return (int) round(((float) $this->totalPayments()) * 100);
    }

    public function balanceKobo(): int
    {
        return (int) round(((float) $this->balance()) * 100);
    }

    public function isSettled(): bool
    {
        return (float) $this->balance() <= 0;
    }

    public function isLockedForBilling(): bool
    {
        if ($this->status === FolioStatusEnum::Closed) {
            return true;
        }

        return $this->reservation?->status === \App\Enums\ReservationStatusEnum::Cancelled;
    }

    public function billingLockReason(): ?string
    {
        if ($this->reservation?->status === \App\Enums\ReservationStatusEnum::Cancelled) {
            return 'Billing is locked because this reservation has been cancelled.';
        }

        if ($this->status === FolioStatusEnum::Closed) {
            return 'Billing is locked because this folio is closed.';
        }

        return null;
    }
}
