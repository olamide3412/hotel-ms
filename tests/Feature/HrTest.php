<?php

use App\Actions\Hr\AssignShiftAction;
use App\Actions\Hr\CreateEmployeeAction;
use App\Actions\Hr\ProcessLeaveRequestAction;
use App\Actions\Hr\RecordAttendanceAction;
use App\Enums\AttendanceStatusEnum;
use App\Enums\BankNameEnums;
use App\Enums\EmploymentStatusEnum;
use App\Enums\LeaveStatusEnum;
use App\Enums\LeaveTypeEnum;
use App\Models\AttendanceRecord;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Hotel;
use App\Models\LeaveRequest;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\HotelSeeder;
use Database\Seeders\HrSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(HotelSeeder::class);
    $this->seed(HrSeeder::class);
});

test('onboards employee with Nigerian banking and kobo base salary', function () {
    $admin = User::where('email', 'admin@hotelms.com')->first();
    $this->actingAs($admin);

    $dept = Department::first();

    $response = $this->post(route('hr.employees.store'), [
        'department_id' => $dept->id,
        'first_name' => 'Tunde',
        'last_name' => 'Bakare',
        'phone' => '08099887766',
        'email' => 'tunde.bakare@hotelms.ng',
        'nin' => '98765432109',
        'bank_name' => BankNameEnums::ZENITH_BANK->value,
        'bank_account_number' => '1029384756',
        'employment_date' => '2025-01-01',
        'employment_status' => 'active',
        'job_title' => 'Concierge Specialist',
        'base_salary_kobo' => 15000000, // ₦150,000
    ]);

    $response->assertRedirect(route('hr.employees.index'));

    $employee = Employee::where('phone', '08099887766')->first();
    expect($employee)->not->toBeNull();
    expect($employee->full_name)->toEqual('Tunde Bakare');
    expect($employee->base_salary_kobo)->toBe(15000000);
    expect($employee->bank_name)->toBe(BankNameEnums::ZENITH_BANK->value);
    expect($employee->employee_code)->toContain('EMP-');
});

test('assigns rotational shifts across multi-day range', function () {
    $admin = User::where('email', 'admin@hotelms.com')->first();
    $this->actingAs($admin);

    $employee = Employee::first();
    $shift = Shift::first();

    $startDate = Carbon::today()->addDays(10)->toDateString();
    $endDate = Carbon::today()->addDays(12)->toDateString();

    $action = app(AssignShiftAction::class);
    $count = $action->execute(
        employee: $employee,
        shift: $shift,
        startDate: $startDate,
        endDate: $endDate,
        notes: 'VIP Event coverage'
    );

    expect($count)->toBe(3);

    $assigned = ShiftAssignment::where('employee_id', $employee->id)
        ->whereDate('date', '>=', $startDate)
        ->whereDate('date', '<=', $endDate)
        ->get();

    expect($assigned)->toHaveCount(3);
    expect($assigned->first()->shift_id)->toBe($shift->id);
    expect($assigned->first()->notes)->toBe('VIP Event coverage');
});

test('processes leave request and auto-generates on-leave attendance records', function () {
    $admin = User::where('email', 'admin@hotelms.com')->first();
    $this->actingAs($admin);

    $employee = Employee::first();

    // Create a leave request
    $startDate = Carbon::today()->addDays(20)->toDateString();
    $endDate = Carbon::today()->addDays(21)->toDateString();

    $leave = LeaveRequest::create([
        'hotel_id' => $employee->hotel_id,
        'employee_id' => $employee->id,
        'type' => LeaveTypeEnum::Annual,
        'start_date' => $startDate,
        'end_date' => $endDate,
        'status' => LeaveStatusEnum::Pending,
        'reason' => 'Annual medical checkup',
    ]);

    // Approve leave
    $action = app(ProcessLeaveRequestAction::class);
    $action->approve($leave, $admin->id);

    expect($leave->fresh()->status)->toBe(LeaveStatusEnum::Approved);
    expect($leave->fresh()->approved_by)->toBe($admin->id);

    // Verify auto-generated attendance records
    $records = AttendanceRecord::where('employee_id', $employee->id)
        ->whereDate('date', '>=', $startDate)
        ->whereDate('date', '<=', $endDate)
        ->get();

    expect($records)->toHaveCount(2);
    expect($records->first()->status)->toBe(AttendanceStatusEnum::OnLeave);
});

test('records supervisor attendance clock-in, late grace calculation, and clock-out', function () {
    $admin = User::where('email', 'admin@hotelms.com')->first();
    $this->actingAs($admin);

    $employee = Employee::where('employment_status', EmploymentStatusEnum::Active)->first();
    $shift = Shift::firstOrCreate(
        ['hotel_id' => $employee->hotel_id, 'name' => 'Morning Test Shift'],
        ['start_time' => '08:00:00', 'end_time' => '16:00:00']
    );

    $testDate = Carbon::today()->addDays(30)->toDateString();

    // Schedule shift
    ShiftAssignment::create([
        'hotel_id' => $employee->hotel_id,
        'employee_id' => $employee->id,
        'shift_id' => $shift->id,
        'date' => $testDate,
    ]);

    $action = app(RecordAttendanceAction::class);

    // Case 1: Arrived at 08:12 (within 15-minute Lagos transit grace period -> present)
    $record = $action->clockIn(
        employee: $employee,
        date: $testDate,
        time: '08:12',
        supervisorId: $admin->id
    );

    expect($record->status)->toBe(AttendanceStatusEnum::Present);
    expect($record->clock_in_at)->not->toBeNull();

    // Clock out at 16:05
    $action->clockOut($record, '16:05');
    expect($record->fresh()->clock_out_at)->not->toBeNull();

    // Case 2: Mark absent for another test day
    $absentDate = Carbon::today()->addDays(31)->toDateString();
    $absentRecord = $action->markAbsent(
        employee: $employee,
        date: $absentDate,
        notes: 'Unexcused absence',
        supervisorId: $admin->id
    );

    expect($absentRecord->status)->toBe(AttendanceStatusEnum::Absent);
    expect($absentRecord->notes)->toBe('Unexcused absence');
});

test('renders HR and Attendance web routes successfully', function () {
    $admin = User::where('email', 'admin@hotelms.com')->first();
    $this->actingAs($admin);

    $employee = Employee::first();

    $this->get(route('hr.employees.index'))->assertOk();
    $this->get(route('hr.employees.create'))->assertOk();
    $this->get(route('hr.employees.show', $employee->id))->assertOk();
    $this->get(route('hr.departments.index'))->assertOk();
    $this->get(route('hr.shifts.index'))->assertOk();
    $this->get(route('hr.leave.index'))->assertOk();
    $this->get(route('attendance.index'))->assertOk();
    $this->get(route('attendance.report'))->assertOk();
});
