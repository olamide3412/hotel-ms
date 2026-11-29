<?php

namespace App\Actions\Booking;

use App\Actions\Housekeeping\CreateHousekeepingTaskAction;
use App\Enums\HousekeepingPriorityEnum;
use App\Enums\HousekeepingTaskTypeEnum;
use App\Enums\ReservationStatusEnum;
use App\Enums\RoomStatusEnum;
use App\Models\Reservation;
use App\Models\ReservationStatusHistory;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class CheckOutGuestAction
{
    public function execute(Reservation $reservation): Reservation
    {
        if ($reservation->status !== ReservationStatusEnum::CheckedIn) {
            throw ValidationException::withMessages(['status' => 'Only checked-in reservations can be checked out.']);
        }

        $fromStatus = $reservation->status->value;

        $reservation->update([
            'status' => ReservationStatusEnum::CheckedOut->value,
            'actual_check_out_at' => Carbon::now(),
        ]);

        // Flip room status to Dirty and auto-create cleaning task
        if ($reservation->room) {
            $reservation->room->update(['status' => RoomStatusEnum::Dirty->value]);

            app(CreateHousekeepingTaskAction::class)->execute(
                room: $reservation->room,
                type: HousekeepingTaskTypeEnum::Cleaning,
                priority: HousekeepingPriorityEnum::High,
                notes: "Checkout cleaning for Guest {$reservation->guest?->full_name} (Res #{$reservation->reservation_number})"
            );
        }

        ReservationStatusHistory::create([
            'reservation_id' => $reservation->id,
            'from_status' => $fromStatus,
            'to_status' => ReservationStatusEnum::CheckedOut->value,
            'note' => "Guest checked out. Room marked Dirty.",
            'changed_by' => auth()->id(),
        ]);

        if (function_exists('log_new')) {
            log_new("Checked out reservation {$reservation->reservation_number} from Room " . ($reservation->room?->room_number ?? 'N/A'));
        }

        return $reservation->fresh(['guest', 'room', 'roomType']);
    }
}
