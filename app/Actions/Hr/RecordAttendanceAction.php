<?php

namespace App\Actions\Hr;

use App\Enums\AttendanceStatusEnum;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\ShiftAssignment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class RecordAttendanceAction
{
    public function clockIn(
        Employee $employee,
        string $date,
        ?string $time = null,
        ?string $status = null,
        ?string $notes = null,
        ?int $userId = null,
        ?int $supervisorId = null
    ): AttendanceRecord {
        return DB::transaction(function () use ($employee, $date, $time, $status, $notes, $userId, $supervisorId) {
            $effectiveSupervisorId = $supervisorId ?? $userId ?? auth()->id();
            $clockInDateTime = $time ? Carbon::parse("{$date} {$time}") : Carbon::now();

            // Determine status (present vs late) if not explicitly supplied
            $calculatedStatus = $status;
            if (!$calculatedStatus) {
                $assignment = ShiftAssignment::where('employee_id', $employee->id)
                    ->where('date', $date)
                    ->with('shift')
                    ->first();

                if ($assignment && $assignment->shift) {
                    $shiftStart = Carbon::parse("{$date} {$assignment->shift->start_time}");
                    // 15 minutes grace period for Nigerian traffic/transit reality
                    if ($clockInDateTime->gt($shiftStart->copy()->addMinutes(15))) {
                        $calculatedStatus = AttendanceStatusEnum::Late->value;
                    } else {
                        $calculatedStatus = AttendanceStatusEnum::Present->value;
                    }
                } else {
                    $calculatedStatus = AttendanceStatusEnum::Present->value;
                }
            }

            $record = AttendanceRecord::updateOrCreate(
                [
                    'employee_id' => $employee->id,
                    'date' => $date,
                ],
                [
                    'hotel_id' => $employee->hotel_id,
                    'clock_in_at' => $clockInDateTime,
                    'recorded_by' => $effectiveSupervisorId,
                    'status' => $calculatedStatus,
                    'notes' => $notes,
                ]
            );

            if (function_exists('log_new')) {
                log_new("Supervisor clocked in {$employee->full_name} for {$date} ({$calculatedStatus})");
            }

            return $record->fresh(['employee.department', 'recordedBy']);
        });
    }

    public function clockOut(AttendanceRecord $record, ?string $time = null): AttendanceRecord
    {
        $clockOutDateTime = $time ? Carbon::parse("{$record->date->format('Y-m-d')} {$time}") : Carbon::now();

        $record->update([
            'clock_out_at' => $clockOutDateTime,
        ]);

        if (function_exists('log_new')) {
            log_new("Clocked out {$record->employee?->full_name} for {$record->date->format('Y-m-d')}");
        }

        return $record->fresh(['employee.department', 'recordedBy']);
    }

    public function markAbsent(
        Employee $employee,
        string $date,
        ?string $notes = null,
        ?int $userId = null,
        ?int $supervisorId = null
    ): AttendanceRecord {
        $effectiveSupervisorId = $supervisorId ?? $userId ?? auth()->id();

        $record = AttendanceRecord::updateOrCreate(
            [
                'employee_id' => $employee->id,
                'date' => $date,
            ],
            [
                'hotel_id' => $employee->hotel_id,
                'clock_in_at' => null,
                'clock_out_at' => null,
                'recorded_by' => $effectiveSupervisorId,
                'status' => AttendanceStatusEnum::Absent->value,
                'notes' => $notes ?? 'Marked absent by supervisor',
            ]
        );

        if (function_exists('log_new')) {
            log_new("Marked {$employee->full_name} absent for {$date}");
        }

        return $record->fresh(['employee.department', 'recordedBy']);
    }
}
