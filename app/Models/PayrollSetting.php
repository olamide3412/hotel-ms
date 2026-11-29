<?php

namespace App\Models;

use App\Traits\BelongsToHotel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollSetting extends Model
{
    use HasFactory, BelongsToHotel;

    protected $fillable = [
        'hotel_id',
        'paye_bands',
        'consolidated_relief_allowance_rule',
        'pension_employee_rate_bps',
        'pension_employer_rate_bps',
        'nhf_rate_bps',
        'effective_from',
    ];

    protected $casts = [
        'paye_bands' => 'array',
        'consolidated_relief_allowance_rule' => 'array',
        'pension_employee_rate_bps' => 'integer',
        'pension_employer_rate_bps' => 'integer',
        'nhf_rate_bps' => 'integer',
        'effective_from' => 'date',
    ];

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }
}
