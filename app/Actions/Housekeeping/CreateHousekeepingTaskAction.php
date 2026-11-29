<?php

namespace App\Actions\Housekeeping;

use App\Enums\HousekeepingPriorityEnum;
use App\Enums\HousekeepingTaskStatusEnum;
use App\Enums\HousekeepingTaskTypeEnum;
use App\Enums\RoomStatusEnum;
use App\Models\HousekeepingTask;
use App\Models\Room;
use Illuminate\Support\Facades\DB;

class CreateHousekeepingTaskAction
{
    public function execute(
        Room $room,
        HousekeepingTaskTypeEnum|string $type = HousekeepingTaskTypeEnum::Cleaning,
        HousekeepingPriorityEnum|string $priority = HousekeepingPriorityEnum::Normal,
        ?string $notes = null,
        ?int $assignedTo = null
    ): HousekeepingTask {
        return DB::transaction(function () use ($room, $type, $priority, $notes, $assignedTo) {
            $typeEnum = is_string($type) ? HousekeepingTaskTypeEnum::from($type) : $type;
            $priorityEnum = is_string($priority) ? HousekeepingPriorityEnum::from($priority) : $priority;

            $task = HousekeepingTask::create([
                'hotel_id' => $room->hotel_id,
                'room_id' => $room->id,
                'type' => $typeEnum->value,
                'status' => HousekeepingTaskStatusEnum::Pending->value,
                'assigned_to' => $assignedTo,
                'priority' => $priorityEnum->value,
                'notes' => $notes,
            ]);

            // Update room status based on task type
            if ($typeEnum === HousekeepingTaskTypeEnum::Cleaning) {
                if ($room->status !== RoomStatusEnum::Occupied) {
                    $room->update(['status' => RoomStatusEnum::Dirty->value]);
                }
            } elseif ($typeEnum === HousekeepingTaskTypeEnum::Maintenance) {
                $room->update(['status' => RoomStatusEnum::Maintenance->value]);
            }

            if (function_exists('log_new')) {
                log_new("Housekeeping task #{$task->id} ({$typeEnum->label()}) created for Room {$room->room_number}");
            }

            return $task->fresh(['room.roomType', 'assignedTo']);
        });
    }
}
