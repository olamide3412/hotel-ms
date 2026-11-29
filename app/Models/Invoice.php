<?php

namespace App\Models;

use App\Traits\BelongsToHotel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invoice extends Model
{
    use HasFactory, BelongsToHotel;

    protected $fillable = [
        'hotel_id',
        'folio_id',
        'invoice_number',
        'status',
        'subtotal',
        'vat',
        'service_charge',
        'consumption_tax',
        'total',
        'total_paid',
        'balance',
        'pdf_path',
        'notes',
        'issued_at',
        'issued_by',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'vat' => 'decimal:2',
        'service_charge' => 'decimal:2',
        'consumption_tax' => 'decimal:2',
        'total' => 'decimal:2',
        'total_paid' => 'decimal:2',
        'balance' => 'decimal:2',
        'issued_at' => 'datetime',
    ];

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }

    public function folio(): BelongsTo
    {
        return $this->belongsTo(Folio::class);
    }

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function getTotalKoboAttribute(): int
    {
        return (int) round(((float) ($this->total ?? 0)) * 100);
    }

    public function getTotalPaidKoboAttribute(): int
    {
        return (int) round(((float) ($this->total_paid ?? 0)) * 100);
    }

    public function getBalanceKoboAttribute(): int
    {
        return (int) round(((float) ($this->balance ?? 0)) * 100);
    }

    public function getSubtotalKoboAttribute(): int
    {
        return (int) round(((float) ($this->subtotal ?? 0)) * 100);
    }

    public function getVatKoboAttribute(): int
    {
        return (int) round(((float) ($this->vat ?? 0)) * 100);
    }

    public function getServiceChargeKoboAttribute(): int
    {
        return (int) round(((float) ($this->service_charge ?? 0)) * 100);
    }

    public function getConsumptionTaxKoboAttribute(): int
    {
        return (int) round(((float) ($this->consumption_tax ?? 0)) * 100);
    }
}
