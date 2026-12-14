<?php

namespace App\Models;

use App\Enums\RoomStatusEnum;
use App\Traits\BelongsToHotel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Room extends Model
{
    use HasFactory, BelongsToHotel;

    protected $guarded = [];

    protected $casts = [
        'status' => RoomStatusEnum::class,
        'images' => 'array',
    ];

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    public function floorRecord(): BelongsTo
    {
        return $this->belongsTo(Floor::class, 'floor_id');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function currentReservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class, 'current_reservation_id');
    }

    public function isAvailable(): bool
    {
        return $this->status === RoomStatusEnum::Available;
    }

    public function isOccupied(): bool
    {
        return $this->status === RoomStatusEnum::Occupied;
    }

    public function isStatusDirty(): bool
    {
        return $this->status === RoomStatusEnum::Dirty;
    }

    public function housekeepingTasks(): HasMany
    {
        return $this->hasMany(HousekeepingTask::class);
    }

    public function latestHousekeepingTask(): HasOne
    {
        return $this->hasOne(HousekeepingTask::class)->latestOfMany();
    }
}
