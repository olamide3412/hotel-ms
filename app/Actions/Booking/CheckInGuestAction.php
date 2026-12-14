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
    public function execute(Reservation $reservation, ?int $roomId = null, array $options = []): Reservation
    {
        if ($reservation->status === ReservationStatusEnum::CheckedIn) {
            throw ValidationException::withMessages(['status' => 'Guest is already checked in.']);
        }

        if ($reservation->status === ReservationStatusEnum::CheckedOut || $reservation->status === ReservationStatusEnum::Cancelled) {
            throw ValidationException::withMessages(['status' => "Cannot check in a {$reservation->status->value} reservation."]);
        }

        // Prevent checking in before the scheduled arrival date or after the stay has already ended (Africa/Lagos)
        if ($reservation->arrival_date) {
            $todayLagos = Carbon::now('Africa/Lagos')->toDateString();
            $arrivalDate = Carbon::parse($reservation->arrival_date)->toDateString();
            if ($todayLagos < $arrivalDate) {
                $prettyDate = Carbon::parse($arrivalDate)->format('j M Y');
                throw ValidationException::withMessages([
                    'arrival_date' => "Cannot check in early: this reservation is scheduled for {$prettyDate}. Check-in is only allowed on or after the arrival date.",
                ]);
            }

            if ($reservation->departure_date) {
                $departureDate = Carbon::parse($reservation->departure_date)->toDateString();
                if ($todayLagos >= $departureDate) {
                    $prettyDep = Carbon::parse($departureDate)->format('j M Y');
                    throw ValidationException::withMessages([
                        'arrival_date' => "Cannot check in: this reservation's scheduled check-out date ({$prettyDep}) has already been reached or passed.",
                    ]);
                }
            }
        }

        // Room assignment
        $assignedRoomId = $roomId ?: $reservation->room_id;

        if (!$assignedRoomId) {
            throw ValidationException::withMessages(['room_id' => 'Please assign a room before checking in.']);
        }

        $room = Room::where('hotel_id', $reservation->hotel_id)->findOrFail($assignedRoomId);

        // Never check in to an out-of-service room
        if ($room->status === RoomStatusEnum::OutOfService) {
            throw ValidationException::withMessages(['room_id' => "Room #{$room->room_number} is Out of Service and cannot be checked in."]);
        }

        // Optional room readiness guard: warn/block dirty, cleaning, or maintenance unless staff explicitly confirms override
        $allowUnclean = (bool) ($options['allow_unclean_room'] ?? false);
        if (! $allowUnclean && in_array($room->status, [RoomStatusEnum::Dirty, RoomStatusEnum::Cleaning, RoomStatusEnum::Maintenance], true)) {
            $statusLabel = ucfirst($room->status->value);
            throw ValidationException::withMessages([
                'room_id' => "Room #{$room->room_number} is currently marked {$statusLabel}. Pick a clean available room or tick 'Proceed anyway' to override.",
            ]);
        }

        // Check if room is already occupied by another active check-in
        $isOccupied = Reservation::where('hotel_id', $reservation->hotel_id)
            ->where('room_id', $room->id)
            ->where('status', ReservationStatusEnum::CheckedIn->value)
            ->where('id', '!=', $reservation->id)
            ->exists();

        if ($isOccupied) {
            throw ValidationException::withMessages(['room_id' => "Room {$room->room_number} is currently occupied by another guest."]);
        }

        // Optional Guest ID verification capture at reception
        $idNote = '';
        $idType = $options['id_type'] ?? null;
        $idNumber = isset($options['id_number']) ? trim((string) $options['id_number']) : '';
        if ($reservation->guest && ($idType || $idNumber !== '')) {
            $guestUpdates = [];
            if ($idType) {
                $guestUpdates['id_type'] = $idType;
            }
            if ($idNumber !== '') {
                $guestUpdates['id_number'] = $idNumber;
            }
            if (! empty($guestUpdates)) {
                $reservation->guest->update($guestUpdates);
                $idNote = ' (ID verified)';
            }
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
            'note' => "Guest checked in to Room {$room->room_number}{$idNote}",
            'changed_by' => auth()->id(),
        ]);

        if (function_exists('log_new')) {
            log_new("Checked in reservation {$reservation->reservation_number} into Room {$room->room_number}{$idNote}");
        }

        return $reservation->fresh(['guest', 'room', 'roomType']);
    }
}
