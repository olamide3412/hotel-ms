<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payslip extends Model
{
    use HasFactory;

    protected $fillable = [
        'payroll_run_id',
        'employee_id',
        'gross',
        'cra_relief',
        'taxable_income',
        'paye',
        'pension_employee',
        'pension_employer',
        'nhf',
        'other_deductions',
        'total_deductions',
        'net',
        'pdf_path',
    ];

    protected $casts = [
        'gross' => 'decimal:2',
        'cra_relief' => 'decimal:2',
        'taxable_income' => 'decimal:2',
        'paye' => 'decimal:2',
        'pension_employee' => 'decimal:2',
        'pension_employer' => 'decimal:2',
        'nhf' => 'decimal:2',
        'other_deductions' => 'decimal:2',
        'total_deductions' => 'decimal:2',
        'net' => 'decimal:2',
    ];

    public function payrollRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function getGrossKoboAttribute(): int
    {
        return (int) round(((float) ($this->gross ?? 0)) * 100);
    }

    public function getNetKoboAttribute(): int
    {
        return (int) round(((float) ($this->net ?? 0)) * 100);
    }

    public function getTotalDeductionsKoboAttribute(): int
    {
        return (int) round(((float) ($this->total_deductions ?? 0)) * 100);
    }

    public function getPayeKoboAttribute(): int
    {
        return (int) round(((float) ($this->paye ?? 0)) * 100);
    }

    public function getPensionEmployeeKoboAttribute(): int
    {
        return (int) round(((float) ($this->pension_employee ?? 0)) * 100);
    }

    public function getPensionEmployerKoboAttribute(): int
    {
        return (int) round(((float) ($this->pension_employer ?? 0)) * 100);
    }

    public function getCraReliefKoboAttribute(): int
    {
        return (int) round(((float) ($this->cra_relief ?? 0)) * 100);
    }

    public function getTaxableIncomeKoboAttribute(): int
    {
        return (int) round(((float) ($this->taxable_income ?? 0)) * 100);
    }
}
