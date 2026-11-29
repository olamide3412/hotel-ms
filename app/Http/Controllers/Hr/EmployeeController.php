<?php

namespace App\Http\Controllers\Hr;

use App\Actions\Hr\CreateEmployeeAction;
use App\Enums\BankNameEnums;
use App\Enums\EmploymentStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Hotel;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;

class EmployeeController extends Controller
{
    public function index(Request $request)
    {
        $currentHotel = auth()->user()?->currentHotel ?: Hotel::first();
        $selectedHotelId = $request->query('hotel_id', $currentHotel->id);

        $query = Employee::with(['hotel', 'department', 'user'])
            ->orderBy('first_name');

        if ($selectedHotelId && $selectedHotelId !== 'all') {
            $query->where('hotel_id', $selectedHotelId);
        }

        if ($request->filled('department_id')) {
            $query->where('department_id', $request->query('department_id'));
        }

        if ($request->filled('status')) {
            $query->where('employment_status', $request->query('status'));
        }

        if ($request->filled('search')) {
            $search = $request->query('search');
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                  ->orWhere('last_name', 'like', "%{$search}%")
                  ->orWhere('job_title', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $employees = $query->get();

        $departmentsQuery = Department::withCount('employees')->orderBy('name');
        if ($selectedHotelId && $selectedHotelId !== 'all') {
            $departmentsQuery->where('hotel_id', $selectedHotelId);
        }
        $departments = $departmentsQuery->get();

        $statsQuery = Employee::query();
        if ($selectedHotelId && $selectedHotelId !== 'all') {
            $statsQuery->where('hotel_id', $selectedHotelId);
        }
        $allEmployees = $statsQuery->get();

        $totalPayroll = number_format((float) $allEmployees->where('employment_status', EmploymentStatusEnum::Active)->sum('base_salary'), 2, '.', '');
        $stats = [
            'total' => $allEmployees->count(),
            'active' => $allEmployees->where('employment_status', EmploymentStatusEnum::Active)->count(),
            'on_leave' => $allEmployees->where('employment_status', EmploymentStatusEnum::OnLeave)->count(),
            'total_payroll' => $totalPayroll,
            'total_payroll_kobo' => (int) round(((float) $totalPayroll) * 100),
        ];

        $hotels = Hotel::where('is_active', true)->orderBy('name')->get(['id', 'name', 'slug', 'is_active']);

        return Inertia::render('Hr/Employees/Index', [
            'employees' => $employees,
            'departments' => $departments,
            'hotels' => $hotels,
            'selectedHotelId' => $selectedHotelId,
            'stats' => $stats,
            'filters' => $request->only(['department_id', 'status', 'search', 'hotel_id']),
        ]);
    }

    public function create(Request $request)
    {
        $currentHotel = auth()->user()?->currentHotel ?: Hotel::first();
        $selectedHotelId = (int) $request->input('hotel_id', $currentHotel->id);

        $hotels = Hotel::where('is_active', true)->orderBy('name')->get(['id', 'name', 'slug', 'is_active']);
        $departments = Department::orderBy('name')->get();
        $users = User::select('id', 'name', 'email', 'role', 'current_hotel_id')->get();

        return Inertia::render('Hr/Employees/Create', [
            'hotels' => $hotels,
            'selectedHotelId' => $selectedHotelId,
            'departments' => $departments,
            'banks' => BankNameEnums::getAll(),
            'users' => $users,
        ]);
    }

    public function store(Request $request, CreateEmployeeAction $action)
    {
        $salary = $request->input('base_salary');
        if ($salary === null && $request->has('base_salary_kobo')) {
            $salary = bcdiv((string) $request->input('base_salary_kobo'), '100', 2);
        }
        $request->merge(['base_salary' => $salary]);

        $validated = $request->validate([
            'hotel_id' => 'nullable|exists:hotels,id',
            'department_id' => 'required|exists:departments,id',
            'user_id' => 'nullable|exists:users,id',
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'phone' => 'required|string|max:30',
            'email' => 'nullable|email|max:150',
            'nin' => 'nullable|string|max:20',
            'bank_name' => 'required|string|max:100',
            'bank_account_number' => 'required|string|size:10',
            'employment_date' => 'required|date',
            'employment_status' => 'required|string|in:active,on_leave,suspended,terminated',
            'job_title' => 'required|string|max:150',
            'base_salary' => 'required|numeric|min:0',
        ]);

        if (empty($validated['hotel_id'])) {
            $validated['hotel_id'] = auth()->user()?->current_hotel_id ?: Hotel::first()->id;
        }

        $employee = $action->execute($validated, (int) $validated['hotel_id']);

        return redirect()->route('hr.employees.index')->with('success', "Employee '{$employee->full_name}' onboarded successfully to " . ($employee->hotel?->name ?? 'branch') . ".");
    }

    public function show(Employee $employee)
    {
        $employee->load([
            'hotel',
            'department',
            'user',
            'documents.uploadedBy',
            'shiftAssignments' => fn ($q) => $q->with('shift')->latest('date')->limit(14),
            'leaveRequests' => fn ($q) => $q->with('approvedBy')->latest()->limit(5),
            'attendanceRecords' => fn ($q) => $q->with('recordedBy')->latest('date')->limit(30),
        ]);

        $hotels = Hotel::where('is_active', true)->orderBy('name')->get(['id', 'name', 'slug', 'is_active']);
        $departments = Department::orderBy('name')->get();
        $users = User::select('id', 'name', 'email', 'role', 'current_hotel_id')->get();

        return Inertia::render('Hr/Employees/Show', [
            'employee' => $employee,
            'hotels' => $hotels,
            'departments' => $departments,
            'banks' => BankNameEnums::getAll(),
            'users' => $users,
        ]);
    }

    public function update(Employee $employee, Request $request)
    {
        $salary = $request->input('base_salary');
        if ($salary === null && $request->has('base_salary_kobo')) {
            $salary = bcdiv((string) $request->input('base_salary_kobo'), '100', 2);
        }
        if ($salary !== null) {
            $request->merge(['base_salary' => $salary]);
        }

        $validated = $request->validate([
            'hotel_id' => 'nullable|exists:hotels,id',
            'department_id' => 'required|exists:departments,id',
            'user_id' => 'nullable|exists:users,id',
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'phone' => 'required|string|max:30',
            'email' => 'nullable|email|max:150',
            'nin' => 'nullable|string|max:20',
            'bank_name' => 'required|string|max:100',
            'bank_account_number' => 'required|string|size:10',
            'employment_date' => 'required|date',
            'employment_status' => 'required|string|in:active,on_leave,suspended,terminated',
            'job_title' => 'required|string|max:150',
            'base_salary' => 'required|numeric|min:0',
        ]);

        $employee->update($validated);

        return back()->with('success', "Employee profile for '{$employee->full_name}' updated successfully.");
    }

    public function uploadDocument(Request $request, Employee $employee)
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'document_type' => ['required', 'string', 'in:contract,id_copy,certification,other'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:5120'],
        ]);

        $file = $request->file('file');
        $path = $file->store("employee-documents/{$employee->hotel_id}/{$employee->id}", 'public');

        \App\Models\EmployeeDocument::create([
            'hotel_id' => $employee->hotel_id,
            'employee_id' => $employee->id,
            'title' => $validated['title'],
            'document_type' => $validated['document_type'],
            'file_path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'uploaded_by' => auth()->id(),
        ]);

        if (function_exists('log_new')) {
            log_new("Uploaded HR document '{$validated['title']}' for employee {$employee->full_name}");
        }

        return back()->with('success', "Document '{$validated['title']}' uploaded successfully.");
    }

    public function deleteDocument(Employee $employee, \App\Models\EmployeeDocument $document)
    {
        if ($document->employee_id !== $employee->id) {
            abort(404);
        }

        if ($document->file_path && \Illuminate\Support\Facades\Storage::disk('public')->exists($document->file_path)) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($document->file_path);
        }

        $title = $document->title;
        $document->delete();

        if (function_exists('log_new')) {
            log_new("Deleted HR document '{$title}' for employee {$employee->full_name}");
        }

        return back()->with('success', "Document '{$title}' removed.");
    }
}
