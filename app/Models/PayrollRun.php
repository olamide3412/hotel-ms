<?php

namespace App\Models;

use App\Enums\PayrollStatusEnum;
use App\Traits\BelongsToHotel;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollRun extends Model
{
    use HasFactory, BelongsToHotel;

    protected $fillable = [
        'hotel_id',
        'period_month',
        'period_year',
        'status',
        'run_by',
        'approved_by',
        'total_gross',
        'total_deductions',
        'total_net',
        'total_employer_pension',
        'notes',
        'approved_at',
        'paid_at',
    ];

    protected $casts = [
        'status' => PayrollStatusEnum::class,
        'period_month' => 'integer',
        'period_year' => 'integer',
        'total_gross' => 'decimal:2',
        'total_deductions' => 'decimal:2',
        'total_net' => 'decimal:2',
        'total_employer_pension' => 'decimal:2',
        'approved_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    protected $appends = [
        'period_label',
    ];

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }

    public function runBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'run_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    protected function periodLabel(): Attribute
    {
        return Attribute::make(
            get: fn () => Carbon::createFromDate($this->period_year, $this->period_month, 1)->format('F Y')
        );
    }

    public function getTotalGrossKoboAttribute(): int
    {
        return (int) round(((float) ($this->total_gross ?? 0)) * 100);
    }

    public function getTotalNetKoboAttribute(): int
    {
        return (int) round(((float) ($this->total_net ?? 0)) * 100);
    }

    public function getTotalDeductionsKoboAttribute(): int
    {
        return (int) round(((float) ($this->total_deductions ?? 0)) * 100);
    }

    public function getTotalEmployerPensionKoboAttribute(): int
    {
        return (int) round(((float) ($this->total_employer_pension ?? 0)) * 100);
    }
}
