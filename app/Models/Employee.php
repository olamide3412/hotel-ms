<?php

namespace App\Models;

use App\Enums\EmploymentStatusEnum;
use App\Traits\BelongsToHotel;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Employee extends Model
{
    use HasFactory, BelongsToHotel;

    protected $fillable = [
        'hotel_id',
        'user_id',
        'department_id',
        'first_name',
        'last_name',
        'phone',
        'email',
        'nin',
        'bank_name',
        'bank_account_number',
        'employment_date',
        'employment_status',
        'job_title',
        'base_salary',
    ];

    protected $casts = [
        'employment_status' => EmploymentStatusEnum::class,
        'employment_date' => 'date',
        'base_salary' => 'decimal:2',
    ];

    protected $appends = [
        'full_name',
        'employee_code',
    ];

    protected function employeeCode(): Attribute
    {
        return Attribute::make(
            get: fn () => 'EMP-' . str_pad($this->id, 4, '0', STR_PAD_LEFT)
        );
    }

    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        return $query->withoutGlobalScope('hotel')->where($field ?? $this->getRouteKeyName(), $value);
    }

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function shiftAssignments(): HasMany
    {
        return $this->hasMany(ShiftAssignment::class);
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class)->latest();
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class)->latest('date');
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class)->latest();
    }

    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class)->latest();
    }

    protected function fullName(): Attribute
    {
        return Attribute::make(
            get: fn () => "{$this->first_name} {$this->last_name}"
        );
    }

    public function getBaseSalaryKoboAttribute(): int
    {
        return (int) round(((float) ($this->base_salary ?? 0)) * 100);
    }
}
