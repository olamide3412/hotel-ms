<?php

namespace Database\Seeders;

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
use Illuminate\Database\Seeder;

class HrSeeder extends Seeder
{
    public function run(): void
    {
        $hotel = Hotel::first();
        if (!$hotel) {
            return;
        }

        $superAdmin = User::where('is_super_admin', true)->first();

        // 1. Departments
        $deptFrontOffice = Department::firstOrCreate(
            ['hotel_id' => $hotel->id, 'name' => 'Front Office'],
            ['description' => 'Guest check-in, reception, concierge, room reservations and guest experience desk.']
        );

        $deptFB = Department::firstOrCreate(
            ['hotel_id' => $hotel->id, 'name' => 'Food & Beverage'],
            ['description' => 'Restaurant dining, cocktail bar, poolside lounge, banquet catering, and room service.']
        );

        $deptHousekeeping = Department::firstOrCreate(
            ['hotel_id' => $hotel->id, 'name' => 'Housekeeping & Laundry'],
            ['description' => 'Guest room sanitation, linen change, public area hygiene, and guest laundry services.']
        );

        $deptMaintenance = Department::firstOrCreate(
            ['hotel_id' => $hotel->id, 'name' => 'Maintenance & Engineering'],
            ['description' => 'Diesel generator management, HVAC air conditioning, plumbing, and electrical installations.']
        );

        $deptSecurity = Department::firstOrCreate(
            ['hotel_id' => $hotel->id, 'name' => 'Security & Safety'],
            ['description' => 'CCTV monitoring, access control, perimeter patrols, vehicle screening, and fire safety.']
        );

        $deptFinance = Department::firstOrCreate(
            ['hotel_id' => $hotel->id, 'name' => 'Finance & Procurement'],
            ['description' => 'Night audit, cash reconciliations, inventory stores control, and vendor payments.']
        );

        // 2. Shifts
        $shiftMorning = Shift::firstOrCreate(
            ['hotel_id' => $hotel->id, 'name' => 'Morning Shift'],
            ['start_time' => '07:00:00', 'end_time' => '15:00:00']
        );

        $shiftAfternoon = Shift::firstOrCreate(
            ['hotel_id' => $hotel->id, 'name' => 'Afternoon Shift'],
            ['start_time' => '15:00:00', 'end_time' => '23:00:00']
        );

        $shiftNight = Shift::firstOrCreate(
            ['hotel_id' => $hotel->id, 'name' => 'Night Shift'],
            ['start_time' => '23:00:00', 'end_time' => '07:00:00']
        );

        $shiftAdmin = Shift::firstOrCreate(
            ['hotel_id' => $hotel->id, 'name' => 'General Day Shift'],
            ['start_time' => '08:30:00', 'end_time' => '17:00:00']
        );

        // 3. Employees
        $staffData = [
            [
                'first_name' => 'Babatunde',
                'last_name' => 'Adeyemi',
                'phone' => '08031234567',
                'email' => 'b.adeyemi@lagoscontinental.ng',
                'nin' => '12345678901',
                'department_id' => $deptFrontOffice->id,
                'job_title' => 'Front Desk Supervisor',
                'bank_name' => BankNameEnums::ZENITH_BANK->value,
                'bank_account_number' => '2081948123',
                'base_salary' => 180000.00, // ₦180,000
                'employment_date' => '2023-02-15',
                'employment_status' => EmploymentStatusEnum::Active->value,
            ],
            [
                'first_name' => 'Ngozi',
                'last_name' => 'Eze',
                'phone' => '08029876543',
                'email' => 'n.eze@lagoscontinental.ng',
                'nin' => '23456789012',
                'department_id' => $deptHousekeeping->id,
                'job_title' => 'Floor Housekeeping Lead',
                'bank_name' => BankNameEnums::GTB->value,
                'bank_account_number' => '0148293751',
                'base_salary' => 155000.00, // ₦155,000
                'employment_date' => '2023-05-10',
                'employment_status' => EmploymentStatusEnum::Active->value,
            ],
            [
                'first_name' => 'Chukwudi',
                'last_name' => 'Okafor',
                'phone' => '08055551234',
                'email' => 'c.okafor@lagoscontinental.ng',
                'nin' => '34567890123',
                'department_id' => $deptFB->id,
                'job_title' => 'Head Bartender & Mixologist',
                'bank_name' => BankNameEnums::ACCESS_BANK->value,
                'bank_account_number' => '0691234567',
                'base_salary' => 145000.00, // ₦145,000
                'employment_date' => '2023-08-01',
                'employment_status' => EmploymentStatusEnum::Active->value,
            ],
            [
                'first_name' => 'Amina',
                'last_name' => 'Bello',
                'phone' => '08134449876',
                'email' => 'a.bello@lagoscontinental.ng',
                'nin' => '45678901234',
                'department_id' => $deptSecurity->id,
                'job_title' => 'Security Patrol Supervisor',
                'bank_name' => BankNameEnums::FIRST_BANK->value,
                'bank_account_number' => '3098172635',
                'base_salary' => 170000.00, // ₦170,000
                'employment_date' => '2022-11-20',
                'employment_status' => EmploymentStatusEnum::Active->value,
            ],
            [
                'first_name' => 'Oluwaseun',
                'last_name' => 'Davies',
                'phone' => '08076662345',
                'email' => 's.davies@lagoscontinental.ng',
                'nin' => '56789012345',
                'department_id' => $deptMaintenance->id,
                'job_title' => 'Chief Power & Generator Technician',
                'bank_name' => BankNameEnums::STANBIC_IBTC->value,
                'bank_account_number' => '0023456789',
                'base_salary' => 210000.00, // ₦210,000
                'employment_date' => '2022-06-15',
                'employment_status' => EmploymentStatusEnum::Active->value,
            ],
            [
                'first_name' => 'Fatima',
                'last_name' => 'Dangote',
                'phone' => '08129998877',
                'email' => 'f.dangote@lagoscontinental.ng',
                'nin' => '67890123456',
                'department_id' => $deptFB->id,
                'job_title' => 'Restaurant Cashier',
                'bank_name' => BankNameEnums::UBA->value,
                'bank_account_number' => '1029384756',
                'base_salary' => 120000.00, // ₦120,000
                'employment_date' => '2024-01-10',
                'employment_status' => EmploymentStatusEnum::OnLeave->value,
            ],
            [
                'first_name' => 'Emeka',
                'last_name' => 'Nwosu',
                'phone' => '08081112233',
                'email' => 'e.nwosu@lagoscontinental.ng',
                'nin' => '78901234567',
                'department_id' => $deptHousekeeping->id,
                'job_title' => 'Laundry & Press Specialist',
                'bank_name' => BankNameEnums::FIDELITY_BANK->value,
                'bank_account_number' => '5012345678',
                'base_salary' => 105000.00, // ₦105,000
                'employment_date' => '2024-03-01',
                'employment_status' => EmploymentStatusEnum::Active->value,
            ],
        ];

        $employees = [];
        foreach ($staffData as $data) {
            $employees[$data['first_name']] = Employee::firstOrCreate(
                ['hotel_id' => $hotel->id, 'phone' => $data['phone']],
                array_merge($data, [
                    'hotel_id' => $hotel->id,
                ])
            );
        }

        // 4. Shift Assignments (Today and next 3 days)
        $today = Carbon::today();
        foreach (range(-2, 3) as $dayOffset) {
            $date = $today->copy()->addDays($dayOffset)->toDateString();

            // Babatunde -> Morning
            ShiftAssignment::firstOrCreate(
                ['hotel_id' => $hotel->id, 'employee_id' => $employees['Babatunde']->id, 'date' => $date],
                ['shift_id' => $shiftMorning->id, 'notes' => 'Lobby reception desk lead']
            );

            // Ngozi -> Morning
            ShiftAssignment::firstOrCreate(
                ['hotel_id' => $hotel->id, 'employee_id' => $employees['Ngozi']->id, 'date' => $date],
                ['shift_id' => $shiftMorning->id, 'notes' => 'Floor 2 & 3 inspections']
            );

            // Chukwudi -> Afternoon
            ShiftAssignment::firstOrCreate(
                ['hotel_id' => $hotel->id, 'employee_id' => $employees['Chukwudi']->id, 'date' => $date],
                ['shift_id' => $shiftAfternoon->id, 'notes' => 'Lagoon Bar service']
            );

            // Amina -> Night
            ShiftAssignment::firstOrCreate(
                ['hotel_id' => $hotel->id, 'employee_id' => $employees['Amina']->id, 'date' => $date],
                ['shift_id' => $shiftNight->id, 'notes' => 'Main gate & perimeter patrol']
            );

            // Oluwaseun -> Admin
            ShiftAssignment::firstOrCreate(
                ['hotel_id' => $hotel->id, 'employee_id' => $employees['Oluwaseun']->id, 'date' => $date],
                ['shift_id' => $shiftAdmin->id, 'notes' => 'Generator power & chiller routine']
            );
        }

        // 5. Leave Requests
        LeaveRequest::firstOrCreate(
            ['hotel_id' => $hotel->id, 'employee_id' => $employees['Fatima']->id, 'start_date' => $today->copy()->subDays(2)->toDateString()],
            [
                'type' => LeaveTypeEnum::Annual->value,
                'end_date' => $today->copy()->addDays(5)->toDateString(),
                'status' => LeaveStatusEnum::Approved->value,
                'reason' => 'Annual family vacation to Kano State.',
                'approved_by' => $superAdmin?->id,
                'approved_at' => $today->copy()->subDays(3),
            ]
        );

        LeaveRequest::firstOrCreate(
            ['hotel_id' => $hotel->id, 'employee_id' => $employees['Babatunde']->id, 'start_date' => $today->copy()->addDays(7)->toDateString()],
            [
                'type' => LeaveTypeEnum::Casual->value,
                'end_date' => $today->copy()->addDays(8)->toDateString(),
                'status' => LeaveStatusEnum::Pending->value,
                'reason' => 'Personal family commitment in Abeokuta.',
            ]
        );

        // 6. Attendance Records (Past 3 days + Today)
        foreach (range(-3, 0) as $offset) {
            $date = $today->copy()->addDays($offset)->toDateString();

            // Fatima is on approved leave
            AttendanceRecord::firstOrCreate(
                ['hotel_id' => $hotel->id, 'employee_id' => $employees['Fatima']->id, 'date' => $date],
                [
                    'status' => AttendanceStatusEnum::OnLeave->value,
                    'notes' => 'Approved Annual Leave',
                    'recorded_by' => $superAdmin?->id,
                ]
            );

            // Babatunde: Present on time
            AttendanceRecord::firstOrCreate(
                ['hotel_id' => $hotel->id, 'employee_id' => $employees['Babatunde']->id, 'date' => $date],
                [
                    'status' => AttendanceStatusEnum::Present->value,
                    'clock_in_at' => "{$date} 06:54:00",
                    'clock_out_at' => $offset < 0 ? "{$date} 15:10:00" : null,
                    'notes' => 'Prompt morning resumption',
                    'recorded_by' => $superAdmin?->id,
                ]
            );

            // Ngozi: Late due to Lagos traffic delay on day 0, present earlier days
            $isToday = $offset === 0;
            AttendanceRecord::firstOrCreate(
                ['hotel_id' => $hotel->id, 'employee_id' => $employees['Ngozi']->id, 'date' => $date],
                [
                    'status' => $isToday ? AttendanceStatusEnum::Late->value : AttendanceStatusEnum::Present->value,
                    'clock_in_at' => $isToday ? "{$date} 07:28:00" : "{$date} 06:58:00",
                    'clock_out_at' => $offset < 0 ? "{$date} 15:05:00" : null,
                    'notes' => $isToday ? 'Traffic bottleneck at Ojota / Ikorodu corridor' : 'Normal shift',
                    'recorded_by' => $superAdmin?->id,
                ]
            );

            // Oluwaseun: Present
            AttendanceRecord::firstOrCreate(
                ['hotel_id' => $hotel->id, 'employee_id' => $employees['Oluwaseun']->id, 'date' => $date],
                [
                    'status' => AttendanceStatusEnum::Present->value,
                    'clock_in_at' => "{$date} 08:25:00",
                    'clock_out_at' => $offset < 0 ? "{$date} 17:05:00" : null,
                    'notes' => 'Engineering facility inspection',
                    'recorded_by' => $superAdmin?->id,
                ]
            );

            // Emeka: Past days present, today not marked yet
            if ($offset < 0) {
                AttendanceRecord::firstOrCreate(
                    ['hotel_id' => $hotel->id, 'employee_id' => $employees['Emeka']->id, 'date' => $date],
                    [
                        'status' => AttendanceStatusEnum::Present->value,
                        'clock_in_at' => "{$date} 07:05:00",
                        'clock_out_at' => "{$date} 15:00:00",
                        'recorded_by' => $superAdmin?->id,
                    ]
                );
            }
        }
    }
}
