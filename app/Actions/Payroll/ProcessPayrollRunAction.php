<?php

namespace App\Actions\Payroll;

use App\Enums\PayrollStatusEnum;
use App\Models\PayrollRun;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class ProcessPayrollRunAction
{
    public function approve(PayrollRun $run, int $userId): PayrollRun
    {
        if ($run->status !== PayrollStatusEnum::Draft) {
            throw ValidationException::withMessages([
                'status' => "Only draft payroll runs can be approved. Current status: {$run->status->value}",
            ]);
        }

        $run->update([
            'status' => PayrollStatusEnum::Approved->value,
            'approved_by' => $userId,
            'approved_at' => Carbon::now(),
        ]);

        if (function_exists('log_new')) {
            log_new("Approved payroll run for {$run->period_label} by User #{$userId}");
        }

        return $run->fresh(['approvedBy', 'runBy', 'payslips.employee']);
    }

    public function markPaid(PayrollRun $run, int $userId): PayrollRun
    {
        if ($run->status !== PayrollStatusEnum::Approved) {
            throw ValidationException::withMessages([
                'status' => "Only approved payroll runs can be marked as paid. Current status: {$run->status->value}",
            ]);
        }

        $run->update([
            'status' => PayrollStatusEnum::Paid->value,
            'paid_at' => Carbon::now(),
        ]);

        if (function_exists('log_new')) {
            log_new("Marked payroll run for {$run->period_label} as paid / disbursed by User #{$userId}");
        }

        return $run->fresh(['approvedBy', 'runBy', 'payslips.employee']);
    }
}
