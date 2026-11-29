<?php

namespace App\Actions\Housekeeping;

use App\Enums\HousekeepingTaskStatusEnum;
use App\Enums\RoomStatusEnum;
use App\Models\HousekeepingTask;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class UpdateHousekeepingStatusAction
{
    public function execute(HousekeepingTask $task, HousekeepingTaskStatusEnum|string $status): HousekeepingTask
    {
        return DB::transaction(function () use ($task, $status) {
            $statusEnum = is_string($status) ? HousekeepingTaskStatusEnum::from($status) : $status;

            $updates = [
                'status' => $statusEnum->value,
            ];

            if ($statusEnum === HousekeepingTaskStatusEnum::InProgress) {
                // If room is dirty, mark as cleaning
                if ($task->room && $task->room->status === RoomStatusEnum::Dirty) {
                    $task->room->update(['status' => RoomStatusEnum::Cleaning->value]);
                }
            } elseif ($statusEnum === HousekeepingTaskStatusEnum::Done) {
                $updates['completed_at'] = Carbon::now();
            }

            $task->update($updates);

            if (function_exists('log_new')) {
                log_new("Housekeeping task #{$task->id} status updated to: {$statusEnum->label()}");
            }

            return $task->fresh(['room.roomType', 'assignedTo', 'verifiedBy']);
        });
    }
}
