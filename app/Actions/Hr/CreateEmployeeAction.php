<?php

namespace App\Actions\Hr;

use App\Enums\EmploymentStatusEnum;
use App\Models\Employee;
use App\Models\Hotel;
use Illuminate\Support\Facades\DB;

class CreateEmployeeAction
{
    public function execute(array $data, ?int $hotelId = null): Employee
    {
        return DB::transaction(function () use ($data, $hotelId) {
            $effectiveHotelId = $hotelId ?? ($data['hotel_id'] ?? auth()->user()?->current_hotel_id ?? Hotel::first()->id);

            $salary = $data['base_salary'] ?? null;
            if ($salary === null && isset($data['base_salary_kobo'])) {
                $salary = bcdiv((string) $data['base_salary_kobo'], '100', 2);
            }
            $salary = number_format((float) ($salary ?? 0), 2, '.', '');

            $employee = Employee::create([
                'hotel_id' => $effectiveHotelId,
                'user_id' => $data['user_id'] ?? null,
                'department_id' => $data['department_id'],
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'phone' => $data['phone'],
                'email' => $data['email'] ?? null,
                'nin' => $data['nin'] ?? null,
                'bank_name' => $data['bank_name'],
                'bank_account_number' => $data['bank_account_number'],
                'employment_date' => $data['employment_date'],
                'employment_status' => $data['employment_status'] ?? EmploymentStatusEnum::Active->value,
                'job_title' => $data['job_title'],
                'base_salary' => $salary,
            ]);

            if (function_exists('log_new')) {
                log_new("Onboarded employee {$employee->full_name} ({$employee->job_title})");
            }

            return $employee->fresh(['department', 'user']);
        });
    }
}
