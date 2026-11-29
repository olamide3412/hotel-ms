<?php

namespace App\Http\Controllers\Hr;

use App\Actions\Hr\RecordAttendanceAction;
use App\Enums\AttendanceStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Hotel;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AttendanceController extends Controller
{
    public function index(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $selectedDate = $request->query('date', Carbon::today()->toDateString());

        $employees = Employee::where('hotel_id', $hotel->id)
            ->where('employment_status', '!=', 'terminated')
            ->with([
                'department',
                'shiftAssignments' => fn ($q) => $q->where('date', $selectedDate)->with('shift'),
                'attendanceRecords' => fn ($q) => $q->where('date', $selectedDate)->with('recordedBy'),
            ])
            ->orderBy('first_name')
            ->get();

        $roster = $employees->map(function ($emp) {
            $assignment = $emp->shiftAssignments->first();
            $record = $emp->attendanceRecords->first();

            return [
                'employee' => $emp,
                'department' => $emp->department,
                'shift' => $assignment?->shift,
                'record' => $record,
                'status' => $record?->status->value ?? 'not_marked',
            ];
        });

        $recordsToday = AttendanceRecord::where('hotel_id', $hotel->id)
            ->whereDate('date', $selectedDate)
            ->get();

        $stats = [
            'total_staff' => $employees->count(),
            'present' => $recordsToday->where('status', AttendanceStatusEnum::Present)->count(),
            'late' => $recordsToday->where('status', AttendanceStatusEnum::Late)->count(),
            'absent' => $recordsToday->where('status', AttendanceStatusEnum::Absent)->count(),
            'on_leave' => $recordsToday->where('status', AttendanceStatusEnum::OnLeave)->count(),
            'unmarked' => $employees->count() - $recordsToday->count(),
        ];

        return Inertia::render('Attendance/Index', [
            'roster' => $roster,
            'selectedDate' => $selectedDate,
            'stats' => $stats,
        ]);
    }

    public function clockIn(Request $request, RecordAttendanceAction $action)
    {
        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'date' => 'required|date',
            'time' => 'nullable|date_format:H:i',
            'status' => 'nullable|string|in:present,late',
            'notes' => 'nullable|string|max:255',
        ]);

        $employee = Employee::findOrFail($validated['employee_id']);

        $action->clockIn(
            employee: $employee,
            date: $validated['date'],
            time: $validated['time'] ?? null,
            status: $validated['status'] ?? null,
            notes: $validated['notes'] ?? null
        );

        return back()->with('success', "Clocked in {$employee->full_name}.");
    }

    public function clockOut(AttendanceRecord $attendanceRecord, Request $request, RecordAttendanceAction $action)
    {
        $validated = $request->validate([
            'time' => 'nullable|date_format:H:i',
        ]);

        $action->clockOut(
            record: $attendanceRecord,
            time: $validated['time'] ?? null
        );

        return back()->with('success', "Clocked out {$attendanceRecord->employee?->full_name}.");
    }

    public function markAbsent(Request $request, RecordAttendanceAction $action)
    {
        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'date' => 'required|date',
            'notes' => 'nullable|string|max:255',
        ]);

        $employee = Employee::findOrFail($validated['employee_id']);

        $action->markAbsent(
            employee: $employee,
            date: $validated['date'],
            notes: $validated['notes'] ?? null
        );

        return back()->with('success', "Marked {$employee->full_name} absent for {$validated['date']}.");
    }

    public function report(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $startDate = $request->query('start_date', Carbon::now()->startOfMonth()->toDateString());
        $endDate = $request->query('end_date', Carbon::today()->toDateString());

        $employeesQuery = Employee::where('hotel_id', $hotel->id)
            ->where('employment_status', '!=', 'terminated')
            ->with(['department']);

        if ($request->filled('department_id')) {
            $employeesQuery->where('department_id', $request->query('department_id'));
        }

        $employees = $employeesQuery->orderBy('first_name')->get();

        $attendanceRecords = AttendanceRecord::where('hotel_id', $hotel->id)
            ->whereBetween('date', [$startDate, $endDate])
            ->get();

        $reportData = $employees->map(function ($emp) use ($attendanceRecords, $startDate, $endDate) {
            $empRecords = $attendanceRecords->where('employee_id', $emp->id);

            $present = $empRecords->where('status', AttendanceStatusEnum::Present)->count();
            $late = $empRecords->where('status', AttendanceStatusEnum::Late)->count();
            $absent = $empRecords->where('status', AttendanceStatusEnum::Absent)->count();
            $onLeave = $empRecords->where('status', AttendanceStatusEnum::OnLeave)->count();
            $totalDays = $present + $late + $absent + $onLeave;

            $attendanceRate = $totalDays > 0 ? round((($present + $late) / $totalDays) * 100, 1) : 0;

            return [
                'employee' => $emp,
                'department' => $emp->department,
                'present_days' => $present,
                'late_days' => $late,
                'absent_days' => $absent,
                'on_leave_days' => $onLeave,
                'total_tracked_days' => $totalDays,
                'attendance_rate' => $attendanceRate,
            ];
        });

        $departments = Department::where('hotel_id', $hotel->id)->orderBy('name')->get();

        return Inertia::render('Attendance/Report', [
            'reportData' => $reportData,
            'departments' => $departments,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'filters' => $request->only(['department_id']),
        ]);
    }
}
