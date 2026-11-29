<?php

namespace Database\Seeders;

use App\Actions\Payroll\ComputeTaxAndPensionAction;
use App\Actions\Payroll\ProcessPayrollRunAction;
use App\Actions\Payroll\RunPayrollAction;
use App\Models\Hotel;
use App\Models\PayrollSetting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class PayrollSeeder extends Seeder
{
    public function run(): void
    {
        $hotel = Hotel::first();
        if (!$hotel) {
            return;
        }

        $superAdmin = User::where('is_super_admin', true)->first();

        // 1. Seed standard Nigerian statutory settings
        $setting = PayrollSetting::firstOrCreate(
            ['hotel_id' => $hotel->id],
            [
                'paye_bands' => ComputeTaxAndPensionAction::defaultPayeBands(),
                'consolidated_relief_allowance_rule' => [
                    'fixed_annual' => 200000.00, // ₦200,000
                    'fixed_annual_kobo' => 20000000,
                    'gross_percentage_part1' => 1.0,
                    'gross_percentage_part2' => 20.0,
                ],
                'pension_employee_rate_bps' => 800, // 8%
                'pension_employer_rate_bps' => 1000, // 10%
                'nhf_rate_bps' => null,
                'effective_from' => Carbon::now()->startOfYear()->toDateString(),
            ]
        );

        // 2. Generate previous month run (Paid)
        $prevMonthDate = Carbon::now()->subMonth();
        $runAction = app(RunPayrollAction::class);
        $processAction = app(ProcessPayrollRunAction::class);

        $prevRun = $runAction->execute(
            hotel: $hotel,
            month: (int) $prevMonthDate->format('n'),
            year: (int) $prevMonthDate->format('Y'),
            userId: $superAdmin?->id ?? 1,
            notes: 'Monthly salary disbursement completed successfully via electronic bank transfer.'
        );

        $processAction->approve($prevRun, $superAdmin?->id ?? 1);
        $processAction->markPaid($prevRun, $superAdmin?->id ?? 1);

        // 3. Generate current month run (Approved)
        $currentDate = Carbon::now();
        $currRun = $runAction->execute(
            hotel: $hotel,
            month: (int) $currentDate->format('n'),
            year: (int) $currentDate->format('Y'),
            userId: $superAdmin?->id ?? 1,
            notes: 'Regular monthly staff payroll awaiting final bank authorization.'
        );

        $processAction->approve($currRun, $superAdmin?->id ?? 1);
    }
}
