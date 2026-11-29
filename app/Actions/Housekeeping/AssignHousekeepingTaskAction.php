<?php

namespace App\Actions\Housekeeping;

use App\Enums\HousekeepingTaskStatusEnum;
use App\Enums\RoomStatusEnum;
use App\Models\HousekeepingTask;

class AssignHousekeepingTaskAction
{
    public function execute(HousekeepingTask $task, ?int $userId, bool $startImmediately = false): HousekeepingTask
    {
        $updates = [
            'assigned_to' => $userId,
        ];

        if ($startImmediately && $task->status === HousekeepingTaskStatusEnum::Pending) {
            $updates['status'] = HousekeepingTaskStatusEnum::InProgress->value;
            if ($task->room && $task->room->status === RoomStatusEnum::Dirty) {
                $task->room->update(['status' => RoomStatusEnum::Cleaning->value]);
            }
        }

        $task->update($updates);

        if (function_exists('log_new')) {
            $assignedName = $task->assignedTo?->name ?? 'Unassigned';
            log_new("Housekeeping task #{$task->id} assigned to {$assignedName}");
        }

        return $task->fresh(['room.roomType', 'assignedTo']);
    }
}
