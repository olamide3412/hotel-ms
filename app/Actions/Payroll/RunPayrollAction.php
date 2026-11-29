<?php

namespace App\Actions\Payroll;

use App\Enums\EmploymentStatusEnum;
use App\Enums\PayrollStatusEnum;
use App\Models\Employee;
use App\Models\Hotel;
use App\Models\PayrollRun;
use App\Models\PayrollSetting;
use App\Models\Payslip;
use Illuminate\Support\Facades\DB;

class RunPayrollAction
{
    public function __construct(
        protected ComputeTaxAndPensionAction $computeAction
    ) {}

    public function execute(
        Hotel $hotel,
        int $month,
        int $year,
        int $userId,
        ?string $notes = null
    ): PayrollRun {
        return DB::transaction(function () use ($hotel, $month, $year, $userId, $notes) {
            $setting = PayrollSetting::where('hotel_id', $hotel->id)
                ->where('effective_from', '<=', "{$year}-{$month}-01")
                ->latest('effective_from')
                ->first();

            // Find or create draft run for this month/year
            $run = PayrollRun::updateOrCreate(
                [
                    'hotel_id' => $hotel->id,
                    'period_month' => $month,
                    'period_year' => $year,
                ],
                [
                    'status' => PayrollStatusEnum::Draft->value,
                    'run_by' => $userId,
                    'notes' => $notes,
                ]
            );

            // Fetch active staff
            $employees = Employee::where('hotel_id', $hotel->id)
                ->where('employment_status', EmploymentStatusEnum::Active)
                ->get();

            $totalGross = '0.00';
            $totalDeductions = '0.00';
            $totalNet = '0.00';
            $totalEmployerPension = '0.00';

            foreach ($employees as $emp) {
                $gross = $emp->base_salary;
                $computed = $this->computeAction->execute($gross, $setting);

                Payslip::updateOrCreate(
                    [
                        'payroll_run_id' => $run->id,
                        'employee_id' => $emp->id,
                    ],
                    [
                        'gross' => $computed['gross'],
                        'cra_relief' => $computed['cra_relief'],
                        'taxable_income' => $computed['taxable_income'],
                        'paye' => $computed['paye'],
                        'pension_employee' => $computed['pension_employee'],
                        'pension_employer' => $computed['pension_employer'],
                        'nhf' => $computed['nhf'],
                        'other_deductions' => $computed['other_deductions'],
                        'total_deductions' => $computed['total_deductions'],
                        'net' => $computed['net'],
                    ]
                );

                $totalGross = bcadd($totalGross, (string) $computed['gross'], 2);
                $totalDeductions = bcadd($totalDeductions, (string) $computed['total_deductions'], 2);
                $totalNet = bcadd($totalNet, (string) $computed['net'], 2);
                $totalEmployerPension = bcadd($totalEmployerPension, (string) $computed['pension_employer'], 2);
            }

            $run->update([
                'total_gross' => $totalGross,
                'total_deductions' => $totalDeductions,
                'total_net' => $totalNet,
                'total_employer_pension' => $totalEmployerPension,
            ]);

            if (function_exists('log_new')) {
                log_new("Created draft payroll run for {$run->period_label} with {$employees->count()} employees.");
            }

            return $run->fresh(['payslips.employee.department', 'runBy']);
        });
    }
}
