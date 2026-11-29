<?php

namespace App\Actions\Hr;

use App\Models\Employee;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

class AssignShiftAction
{
    public function execute(
        Employee $employee,
        Shift $shift,
        string $startDate,
        ?string $endDate = null,
        ?string $notes = null
    ): int {
        return DB::transaction(function () use ($employee, $shift, $startDate, $endDate, $notes) {
            $start = Carbon::parse($startDate)->startOfDay();
            $end = $endDate ? Carbon::parse($endDate)->endOfDay() : $start->copy()->endOfDay();

            $period = CarbonPeriod::create($start, $end);
            $count = 0;

            foreach ($period as $date) {
                ShiftAssignment::updateOrCreate(
                    [
                        'employee_id' => $employee->id,
                        'date' => $date->format('Y-m-d'),
                    ],
                    [
                        'hotel_id' => $employee->hotel_id,
                        'shift_id' => $shift->id,
                        'notes' => $notes,
                    ]
                );
                $count++;
            }

            if (function_exists('log_new')) {
                log_new("Assigned shift {$shift->name} to {$employee->full_name} for {$count} day(s)");
            }

            return $count;
        });
    }
}
