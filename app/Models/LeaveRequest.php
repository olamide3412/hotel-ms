<?php

namespace App\Models;

use App\Enums\LeaveStatusEnum;
use App\Enums\LeaveTypeEnum;
use App\Traits\BelongsToHotel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveRequest extends Model
{
    use HasFactory, BelongsToHotel;

    protected $fillable = [
        'hotel_id',
        'employee_id',
        'type',
        'start_date',
        'end_date',
        'status',
        'approved_by',
        'approved_at',
        'reason',
        'rejection_reason',
    ];

    protected $casts = [
        'type' => LeaveTypeEnum::class,
        'status' => LeaveStatusEnum::class,
        'start_date' => 'date',
        'end_date' => 'date',
        'approved_at' => 'datetime',
    ];

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
