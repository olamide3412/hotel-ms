<?php

namespace App\Models;

use App\Enums\HousekeepingPriorityEnum;
use App\Enums\HousekeepingTaskStatusEnum;
use App\Enums\HousekeepingTaskTypeEnum;
use App\Traits\BelongsToHotel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HousekeepingTask extends Model
{
    use HasFactory, BelongsToHotel;

    protected $fillable = [
        'hotel_id',
        'room_id',
        'type',
        'status',
        'assigned_to',
        'priority',
        'notes',
        'completed_at',
        'verified_by',
        'verified_at',
    ];

    protected $casts = [
        'type' => HousekeepingTaskTypeEnum::class,
        'status' => HousekeepingTaskStatusEnum::class,
        'priority' => HousekeepingPriorityEnum::class,
        'completed_at' => 'datetime',
        'verified_at' => 'datetime',
    ];

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', HousekeepingTaskStatusEnum::Pending);
    }

    public function scopeInProgress(Builder $query): Builder
    {
        return $query->where('status', HousekeepingTaskStatusEnum::InProgress);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', [
            HousekeepingTaskStatusEnum::Pending,
            HousekeepingTaskStatusEnum::InProgress,
            HousekeepingTaskStatusEnum::Done,
        ]);
    }

    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('assigned_to', $userId);
    }
}
