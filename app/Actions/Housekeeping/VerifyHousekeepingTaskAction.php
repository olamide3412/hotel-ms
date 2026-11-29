<?php

namespace App\Actions\Housekeeping;

use App\Enums\HousekeepingTaskStatusEnum;
use App\Enums\RoomStatusEnum;
use App\Models\HousekeepingTask;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class VerifyHousekeepingTaskAction
{
    public function execute(HousekeepingTask $task, ?int $verifiedBy = null, ?string $notes = null): HousekeepingTask
    {
        return DB::transaction(function () use ($task, $verifiedBy, $notes) {
            $verifierId = $verifiedBy ?? auth()->id();

            $updates = [
                'status' => HousekeepingTaskStatusEnum::Verified->value,
                'verified_by' => $verifierId,
                'verified_at' => Carbon::now(),
            ];

            if ($notes) {
                $updates['notes'] = $task->notes ? ($task->notes . "\n[Verification Note]: " . $notes) : "[Verification Note]: " . $notes;
            }

            if (!$task->completed_at) {
                $updates['completed_at'] = Carbon::now();
            }

            $task->update($updates);

            // Flip room status back to Available!
            if ($task->room) {
                $task->room->update(['status' => RoomStatusEnum::Available->value]);
            }

            if (function_exists('log_new')) {
                log_new("Supervisor verified Housekeeping task #{$task->id}. Room {$task->room?->room_number} is now Available.");
            }

            return $task->fresh(['room.roomType', 'assignedTo', 'verifiedBy']);
        });
    }
}
