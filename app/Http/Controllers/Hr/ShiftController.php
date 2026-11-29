<?php

namespace App\Http\Controllers\Hr;

use App\Actions\Hr\AssignShiftAction;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Hotel;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ShiftController extends Controller
{
    public function index(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $shifts = Shift::where('hotel_id', $hotel->id)->orderBy('start_time')->get();

        $selectedDate = $request->query('date', Carbon::today()->toDateString());

        $assignments = ShiftAssignment::where('hotel_id', $hotel->id)
            ->whereDate('date', $selectedDate)
            ->with(['employee.department', 'shift'])
            ->get();

        $employees = Employee::where('hotel_id', $hotel->id)
            ->where('employment_status', 'active')
            ->with('department')
            ->orderBy('first_name')
            ->get();

        return Inertia::render('Hr/Shifts/Index', [
            'shifts' => $shifts,
            'assignments' => $assignments,
            'employees' => $employees,
            'selectedDate' => $selectedDate,
        ]);
    }

    public function store(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i',
        ]);

        $shift = Shift::create([
            'hotel_id' => $hotel->id,
            'name' => $validated['name'],
            'start_time' => $validated['start_time'],
            'end_time' => $validated['end_time'],
        ]);

        return back()->with('success', "Shift '{$shift->name}' added.");
    }

    public function assign(Request $request, AssignShiftAction $action)
    {
        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'shift_id' => 'required|exists:shifts,id',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'notes' => 'nullable|string|max:255',
        ]);

        $employee = Employee::findOrFail($validated['employee_id']);
        $shift = Shift::findOrFail($validated['shift_id']);

        $count = $action->execute(
            employee: $employee,
            shift: $shift,
            startDate: $validated['start_date'],
            endDate: $validated['end_date'] ?? null,
            notes: $validated['notes'] ?? null
        );

        return back()->with('success', "Assigned {$shift->name} to {$employee->full_name} for {$count} day(s).");
    }
}
