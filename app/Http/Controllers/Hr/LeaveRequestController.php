<?php

namespace App\Http\Controllers\Hr;

use App\Actions\Hr\ProcessLeaveRequestAction;
use App\Enums\LeaveStatusEnum;
use App\Enums\LeaveTypeEnum;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Hotel;
use App\Models\LeaveRequest;
use Illuminate\Http\Request;
use Inertia\Inertia;

class LeaveRequestController extends Controller
{
    public function index(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $query = LeaveRequest::where('hotel_id', $hotel->id)
            ->with(['employee.department', 'approvedBy'])
            ->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $leaveRequests = $query->paginate(15)->withQueryString();

        $employees = Employee::where('hotel_id', $hotel->id)
            ->where('employment_status', '!=', 'terminated')
            ->orderBy('first_name')
            ->get();

        $allRequests = LeaveRequest::where('hotel_id', $hotel->id)->get();
        $stats = [
            'total' => $allRequests->count(),
            'pending' => $allRequests->where('status', LeaveStatusEnum::Pending)->count(),
            'approved' => $allRequests->where('status', LeaveStatusEnum::Approved)->count(),
            'rejected' => $allRequests->where('status', LeaveStatusEnum::Rejected)->count(),
        ];

        return Inertia::render('Hr/Leave/Index', [
            'leaveRequests' => $leaveRequests,
            'employees' => $employees,
            'stats' => $stats,
            'leaveTypes' => collect(LeaveTypeEnum::cases())->map(fn ($t) => ['value' => $t->value, 'label' => $t->label()]),
            'filters' => $request->only(['status']),
        ]);
    }

    public function store(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'type' => 'required|string|in:annual,sick,casual,maternity,unpaid',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'reason' => 'required|string|max:1000',
        ]);

        $leave = LeaveRequest::create([
            'hotel_id' => $hotel->id,
            'employee_id' => $validated['employee_id'],
            'type' => LeaveTypeEnum::from($validated['type']),
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'status' => LeaveStatusEnum::Pending->value,
            'reason' => $validated['reason'],
        ]);

        return back()->with('success', "Leave request submitted for {$leave->employee?->full_name}.");
    }

    public function approve(LeaveRequest $leaveRequest, ProcessLeaveRequestAction $action)
    {
        $action->approve($leaveRequest, auth()->id());

        return back()->with('success', "Leave request for {$leaveRequest->employee?->full_name} approved.");
    }

    public function reject(LeaveRequest $leaveRequest, Request $request, ProcessLeaveRequestAction $action)
    {
        $validated = $request->validate([
            'rejection_reason' => 'required|string|max:500',
        ]);

        $action->reject($leaveRequest, $validated['rejection_reason'], auth()->id());

        return back()->with('success', "Leave request rejected.");
    }
}
