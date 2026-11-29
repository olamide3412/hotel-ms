<?php

namespace App\Actions\Hr;

use App\Enums\AttendanceStatusEnum;
use App\Enums\EmploymentStatusEnum;
use App\Enums\LeaveStatusEnum;
use App\Models\AttendanceRecord;
use App\Models\LeaveRequest;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

class ProcessLeaveRequestAction
{
    public function approve(LeaveRequest $leave, ?int $approverId = null): LeaveRequest
    {
        return DB::transaction(function () use ($leave, $approverId) {
            $userId = $approverId ?? auth()->id();

            $leave->update([
                'status' => LeaveStatusEnum::Approved->value,
                'approved_by' => $userId,
                'approved_at' => Carbon::now(),
            ]);

            // Auto-populate attendance records as On Leave
            $start = Carbon::parse($leave->start_date)->startOfDay();
            $end = Carbon::parse($leave->end_date)->endOfDay();
            $period = CarbonPeriod::create($start, $end);
            foreach ($period as $date) {
                AttendanceRecord::updateOrCreate(
                    [
                        'employee_id' => $leave->employee_id,
                        'date' => $date->format('Y-m-d'),
                    ],
                    [
                        'hotel_id' => $leave->hotel_id,
                        'recorded_by' => $userId,
                        'status' => AttendanceStatusEnum::OnLeave->value,
                        'notes' => "Approved {$leave->type->label()}",
                    ]
                );
            }

            // If leave period covers today, update employee status
            $today = Carbon::today();
            if ($today->between($leave->start_date, $leave->end_date)) {
                $leave->employee?->update(['employment_status' => EmploymentStatusEnum::OnLeave->value]);
            }

            if (function_exists('log_new')) {
                log_new("Approved leave request for {$leave->employee?->full_name} ({$leave->start_date->format('Y-m-d')} to {$leave->end_date->format('Y-m-d')})");
            }

            return $leave->fresh(['employee', 'approvedBy']);
        });
    }

    public function reject(LeaveRequest $leave, string $reason, ?int $approverId = null): LeaveRequest
    {
        return DB::transaction(function () use ($leave, $reason, $approverId) {
            $userId = $approverId ?? auth()->id();

            $leave->update([
                'status' => LeaveStatusEnum::Rejected->value,
                'approved_by' => $userId,
                'rejection_reason' => $reason,
                'approved_at' => Carbon::now(),
            ]);

            if (function_exists('log_new')) {
                log_new("Rejected leave request for {$leave->employee?->full_name}. Reason: {$reason}");
            }

            return $leave->fresh(['employee', 'approvedBy']);
        });
    }
}
