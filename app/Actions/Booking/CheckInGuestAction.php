<?php

namespace App\Actions\Booking;

use App\Enums\ReservationStatusEnum;
use App\Enums\RoomStatusEnum;
use App\Models\Reservation;
use App\Models\ReservationStatusHistory;
use App\Models\Room;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class CheckInGuestAction
{
    public function execute(Reservation $reservation, ?int $roomId = null): Reservation
    {
        if ($reservation->status === ReservationStatusEnum::CheckedIn) {
            throw ValidationException::withMessages(['status' => 'Guest is already checked in.']);
        }

        if ($reservation->status === ReservationStatusEnum::CheckedOut || $reservation->status === ReservationStatusEnum::Cancelled) {
            throw ValidationException::withMessages(['status' => "Cannot check in a {$reservation->status->value} reservation."]);
        }

        // Room assignment
        $assignedRoomId = $roomId ?: $reservation->room_id;

        if (!$assignedRoomId) {
            throw ValidationException::withMessages(['room_id' => 'Please assign a room before checking in.']);
        }

        $room = Room::where('hotel_id', $reservation->hotel_id)->findOrFail($assignedRoomId);

        // Check if room is already occupied by another active check-in
        $isOccupied = Reservation::where('hotel_id', $reservation->hotel_id)
            ->where('room_id', $room->id)
            ->where('status', ReservationStatusEnum::CheckedIn->value)
            ->where('id', '!=', $reservation->id)
            ->exists();

        if ($isOccupied) {
            throw ValidationException::withMessages(['room_id' => "Room {$room->room_number} is currently occupied by another guest."]);
        }

        $fromStatus = $reservation->status->value;

        $reservation->update([
            'room_id' => $room->id,
            'status' => ReservationStatusEnum::CheckedIn->value,
            'actual_check_in_at' => Carbon::now(),
        ]);

        // Flip room status to occupied
        $room->update(['status' => RoomStatusEnum::Occupied->value]);

        ReservationStatusHistory::create([
            'reservation_id' => $reservation->id,
            'from_status' => $fromStatus,
            'to_status' => ReservationStatusEnum::CheckedIn->value,
            'note' => "Guest checked in to Room {$room->room_number}",
            'changed_by' => auth()->id(),
        ]);

        if (function_exists('log_new')) {
            log_new("Checked in reservation {$reservation->reservation_number} into Room {$room->room_number}");
        }

        return $reservation->fresh(['guest', 'room', 'roomType']);
    }
}
