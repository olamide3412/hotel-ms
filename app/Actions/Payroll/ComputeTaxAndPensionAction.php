<?php

namespace App\Actions\Payroll;

use App\Models\PayrollSetting;

class ComputeTaxAndPensionAction
{
    /**
     * Compute statutory deductions, tax relief, PAYE, pension, and net salary in decimal Naira.
     *
     * @param float|int|string $gross Monthly gross earnings in Naira
     * @param PayrollSetting|null $setting Property payroll settings with configured tax bands
     * @param float|int|string $otherDeductions Optional ad-hoc deductions
     * @return array
     */
    public function execute(float|int|string $gross, ?PayrollSetting $setting = null, float|int|string $otherDeductions = 0): array
    {
        $grossVal = (float) str_replace(',', '', (string) $gross);
        if ($grossVal > 5000000 && is_int($gross)) {
            $grossVal = $grossVal / 100;
        }

        if ($grossVal <= 0) {
            return [
                'gross' => '0.00',
                'cra_relief' => '0.00',
                'taxable_income' => '0.00',
                'paye' => '0.00',
                'pension_employee' => '0.00',
                'pension_employer' => '0.00',
                'nhf' => '0.00',
                'other_deductions' => '0.00',
                'total_deductions' => '0.00',
                'net' => '0.00',
                'gross_kobo' => 0,
                'cra_relief_kobo' => 0,
                'taxable_income_kobo' => 0,
                'paye_kobo' => 0,
                'pension_employee_kobo' => 0,
                'pension_employer_kobo' => 0,
                'nhf_kobo' => 0,
                'other_deductions_kobo' => 0,
                'total_deductions_kobo' => 0,
                'net_kobo' => 0,
            ];
        }

        $grossStr = number_format($grossVal, 2, '.', '');

        // 1. Pension Reform Act calculations (Default: 8% employee, 10% employer)
        $pensionEmployeeRateBps = $setting?->pension_employee_rate_bps ?? 800;
        $pensionEmployerRateBps = $setting?->pension_employer_rate_bps ?? 1000;

        $pensionEmployee = bcmul($grossStr, bcdiv((string) $pensionEmployeeRateBps, '10000', 6), 2);
        $pensionEmployer = bcmul($grossStr, bcdiv((string) $pensionEmployerRateBps, '10000', 6), 2);

        // 2. NHF (National Housing Fund) - Optional (Default 0 or 2.5% = 250 bps)
        $nhfRateBps = $setting?->nhf_rate_bps ?? 0;
        $nhf = $nhfRateBps > 0 ? bcmul($grossStr, bcdiv((string) $nhfRateBps, '10000', 6), 2) : '0.00';

        // 3. Consolidated Relief Allowance (CRA): Higher of (₦200,000/yr [₦16,666.67/mo] OR 1% of gross) + 20% of gross
        $craBaseRule = $setting?->consolidated_relief_allowance_rule ?? [
            'fixed_annual' => 200000.00, // ₦200,000
            'gross_percentage_part1' => 1.0,
            'gross_percentage_part2' => 20.0,
        ];

        $fixedAnnual = $craBaseRule['fixed_annual'] ?? (isset($craBaseRule['fixed_annual_kobo']) ? $craBaseRule['fixed_annual_kobo'] / 100 : 200000.00);
        $fixedMonthlyBase = round($fixedAnnual / 12, 2);
        $part1 = round(($grossVal * ($craBaseRule['gross_percentage_part1'] ?? 1.0)) / 100, 2);
        $baseCra = max($fixedMonthlyBase, $part1);
        $part2 = round(($grossVal * ($craBaseRule['gross_percentage_part2'] ?? 20.0)) / 100, 2);
        $craRelief = number_format($baseCra + $part2, 2, '.', '');

        // Total Tax Relief = CRA + Employee Pension + NHF
        $totalRelief = bcadd(bcadd($craRelief, $pensionEmployee, 2), $nhf, 2);
        $taxableIncome = (float) $grossStr > (float) $totalRelief ? bcsub($grossStr, $totalRelief, 2) : '0.00';

        // 4. Progressive PAYE Tax Bands (Monthized)
        $bands = $setting?->paye_bands ?? self::defaultPayeBands();

        $paye = '0.00';
        $remainingTaxable = $taxableIncome;

        foreach ($bands as $band) {
            if ((float) $remainingTaxable <= 0) {
                break;
            }

            $rate = ($band['rate_percentage'] ?? 0) / 100;
            $monthlyLimit = $band['monthly_limit'] ?? (isset($band['monthly_limit_kobo']) ? $band['monthly_limit_kobo'] / 100 : null);

            if ($monthlyLimit === null || (float) $monthlyLimit <= 0) {
                // Top uncapped bracket
                $taxInBand = number_format(round(((float) $remainingTaxable) * $rate, 2), 2, '.', '');
                $paye = bcadd($paye, $taxInBand, 2);
                $remainingTaxable = '0.00';
            } else {
                $taxableInThisBand = min((float) $remainingTaxable, (float) $monthlyLimit);
                $taxInBand = number_format(round(((float) $taxableInThisBand) * $rate, 2), 2, '.', '');
                $paye = bcadd($paye, $taxInBand, 2);
                $remainingTaxable = bcsub($remainingTaxable, (string) $taxableInThisBand, 2);
            }
        }

        // Minimum Tax Rule (1% of Gross if taxable income is zero or PAYE < 1% of gross for taxable earners)
        $minTax = number_format($grossVal * 0.01, 2, '.', '');
        if ((float) $paye < (float) $minTax && $grossVal > $fixedMonthlyBase) {
            $paye = $minTax;
        }

        $otherDeductionsVal = (float) str_replace(',', '', (string) $otherDeductions);
        if ($otherDeductionsVal > 5000000 && is_int($otherDeductions)) {
            $otherDeductionsVal = $otherDeductionsVal / 100;
        }
        $otherDeductionsStr = number_format($otherDeductionsVal, 2, '.', '');

        // 5. Total Deductions & Net Pay
        $totalDeductions = bcadd(bcadd(bcadd($paye, $pensionEmployee, 2), $nhf, 2), $otherDeductionsStr, 2);
        $net = (float) $grossStr > (float) $totalDeductions ? bcsub($grossStr, $totalDeductions, 2) : '0.00';

        return [
            'gross' => $grossStr,
            'cra_relief' => $craRelief,
            'taxable_income' => $taxableIncome,
            'paye' => $paye,
            'pension_employee' => $pensionEmployee,
            'pension_employer' => $pensionEmployer,
            'nhf' => $nhf,
            'other_deductions' => $otherDeductionsStr,
            'total_deductions' => $totalDeductions,
            'net' => $net,
            // Backward-compatibility kobo aliases
            'gross_kobo' => (int) round(((float) $grossStr) * 100),
            'cra_relief_kobo' => (int) round(((float) $craRelief) * 100),
            'taxable_income_kobo' => (int) round(((float) $taxableIncome) * 100),
            'paye_kobo' => (int) round(((float) $paye) * 100),
            'pension_employee_kobo' => (int) round(((float) $pensionEmployee) * 100),
            'pension_employer_kobo' => (int) round(((float) $pensionEmployer) * 100),
            'nhf_kobo' => (int) round(((float) $nhf) * 100),
            'other_deductions_kobo' => (int) round(((float) $otherDeductionsStr) * 100),
            'total_deductions_kobo' => (int) round(((float) $totalDeductions) * 100),
            'net_kobo' => (int) round(((float) $net) * 100),
        ];
    }

    /**
     * Standard Nigerian PITA progressive bands monthized.
     */
    public static function defaultPayeBands(): array
    {
        return [
            ['name' => 'First ₦300k/yr (₦25k/mo)', 'monthly_limit' => 25000.00, 'rate_percentage' => 7.0],
            ['name' => 'Next ₦300k/yr (₦25k/mo)', 'monthly_limit' => 25000.00, 'rate_percentage' => 11.0],
            ['name' => 'Next ₦500k/yr (₦41,666.67/mo)', 'monthly_limit' => 41666.67, 'rate_percentage' => 15.0],
            ['name' => 'Next ₦500k/yr (₦41,666.67/mo)', 'monthly_limit' => 41666.67, 'rate_percentage' => 19.0],
            ['name' => 'Next ₦1.6m/yr (₦133,333.33/mo)', 'monthly_limit' => 133333.33, 'rate_percentage' => 21.0],
            ['name' => 'Above ₦3.2m/yr (Uncapped)', 'monthly_limit' => null, 'rate_percentage' => 24.0],
        ];
    }
}
