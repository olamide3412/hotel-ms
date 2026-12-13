<?php

namespace App\Actions\Booking;

use App\Enums\HousekeepingPriorityEnum;
use App\Enums\HousekeepingTaskStatusEnum;
use App\Enums\HousekeepingTaskTypeEnum;
use App\Enums\ReservationStatusEnum;
use App\Enums\RoomStatusEnum;
use App\Models\HousekeepingTask;
use App\Models\Reservation;
use App\Models\ReservationStatusHistory;
use App\Models\Room;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MoveRoomAction
{
    public function execute(
        Reservation $reservation,
        int $newRoomId,
        string $oldRoomStatus = 'dirty',
        ?string $reason = null
    ): Reservation {
        if (! in_array($reservation->status, [
            ReservationStatusEnum::Tentative,
            ReservationStatusEnum::Confirmed,
            ReservationStatusEnum::CheckedIn,
        ], true)) {
            throw ValidationException::withMessages([
                'new_room_id' => 'Only tentative, confirmed, or checked-in reservations can be moved to another room.',
            ]);
        }

        if ((int) $reservation->room_id === $newRoomId) {
            throw ValidationException::withMessages([
                'new_room_id' => 'Guest is already assigned to this room.',
            ]);
        }

        $allowedOldStatuses = [
            RoomStatusEnum::Dirty->value,
            RoomStatusEnum::Maintenance->value,
            RoomStatusEnum::Available->value,
        ];
        if (! in_array($oldRoomStatus, $allowedOldStatuses, true)) {
            $oldRoomStatus = RoomStatusEnum::Dirty->value;
        }

        return DB::transaction(function () use ($reservation, $newRoomId, $oldRoomStatus, $reason) {
            $reservation->loadMissing(['room.roomType', 'roomType', 'guest']);

            $roomIdsToLock = array_values(array_filter([$reservation->room_id, $newRoomId]));
            sort($roomIdsToLock);

            Room::withoutGlobalScopes()
                ->where('hotel_id', $reservation->hotel_id)
                ->whereIn('id', $roomIdsToLock)
                ->lockForUpdate()
                ->get();

            $newRoom = Room::withoutGlobalScopes()
                ->with('roomType')
                ->where('hotel_id', $reservation->hotel_id)
                ->findOrFail($newRoomId);

            if (in_array($newRoom->status, [RoomStatusEnum::Maintenance, RoomStatusEnum::OutOfService], true)) {
                throw ValidationException::withMessages([
                    'new_room_id' => "Room #{$newRoom->room_number} is currently marked {$newRoom->status->value} and cannot accept a guest.",
                ]);
            }

            if ($reservation->status === ReservationStatusEnum::CheckedIn && $newRoom->status === RoomStatusEnum::Occupied) {
                throw ValidationException::withMessages([
                    'new_room_id' => "Room #{$newRoom->room_number} is currently occupied by another in-house guest.",
                ]);
            }

            // Compute exact date window that must be free on the target room
            $arrivalStr = Carbon::parse($reservation->arrival_date)->toDateString();
            $departureStr = Carbon::parse($reservation->departure_date)->toDateString();
            $todayStr = Carbon::today()->toDateString();

            $windowStart = ($reservation->status === ReservationStatusEnum::CheckedIn && $todayStr > $arrivalStr && $todayStr < $departureStr)
                ? $todayStr
                : $arrivalStr;

            // Check for ANY overlapping reservation on the target room during [windowStart, departureStr)
            $clash = Reservation::withoutGlobalScopes()
                ->with('guest')
                ->where('hotel_id', $reservation->hotel_id)
                ->where('room_id', $newRoom->id)
                ->where('id', '!=', $reservation->id)
                ->occupyingInventory()
                ->where('arrival_date', '<', $departureStr)
                ->where('departure_date', '>', $windowStart)
                ->orderBy('arrival_date')
                ->first();

            if ($clash) {
                $clashGuest = $clash->guest?->full_name ?: 'Another Guest';
                $clashArr = Carbon::parse($clash->arrival_date)->toDateString();
                $clashDep = Carbon::parse($clash->departure_date)->toDateString();

                throw ValidationException::withMessages([
                    'new_room_id' => "Date clash detected on Room #{$newRoom->room_number}: already booked by {$clashGuest} ({$clash->reservation_number}: {$clashArr} → {$clashDep}), which overlaps this stay ({$windowStart} → {$departureStr}).",
                ]);
            }

            $oldRoom = $reservation->room;
            $oldRoomLabel = $oldRoom ? "Room #{$oldRoom->room_number}" : 'Unassigned';
            $oldTypeName = $reservation->roomType?->name ?? '—';

            // Update reservation to new room (and room type if changed)
            $reservation->update([
                'room_id' => $newRoom->id,
                'room_type_id' => $newRoom->room_type_id,
            ]);

            // If guest is already in-house, flip room statuses & alert housekeeping/maintenance
            if ($reservation->status === ReservationStatusEnum::CheckedIn) {
                $newRoom->update(['status' => RoomStatusEnum::Occupied->value]);

                if ($oldRoom) {
                    $oldRoom->update([
                        'status' => $oldRoomStatus,
                        'notes' => $reason ? "Moved guest out: {$reason}" : $oldRoom->notes,
                    ]);

                    if (in_array($oldRoomStatus, [RoomStatusEnum::Dirty->value, RoomStatusEnum::Maintenance->value], true)) {
                        $taskType = $oldRoomStatus === RoomStatusEnum::Maintenance->value
                            ? HousekeepingTaskTypeEnum::Maintenance->value
                            : HousekeepingTaskTypeEnum::Cleaning->value;

                        HousekeepingTask::create([
                            'hotel_id' => $reservation->hotel_id,
                            'room_id' => $oldRoom->id,
                            'type' => $taskType,
                            'priority' => HousekeepingPriorityEnum::High->value,
                            'status' => HousekeepingTaskStatusEnum::Pending->value,
                            'notes' => "Guest moved from Room #{$oldRoom->room_number} to #{$newRoom->room_number}" . ($reason ? " — Reason: {$reason}" : ''),
                        ]);
                    }
                }
            }

            $historyNote = "Moved from {$oldRoomLabel} to Room #{$newRoom->room_number}"
                . ($oldRoom && $reservation->status === ReservationStatusEnum::CheckedIn ? " (old room marked {$oldRoomStatus})" : '')
                . ($reason ? " — Reason: {$reason}" : '');

            ReservationStatusHistory::create([
                'reservation_id' => $reservation->id,
                'from_status' => $reservation->status->value,
                'to_status' => $reservation->status->value,
                'note' => $historyNote,
                'changed_by' => auth()->id(),
            ]);

            if (function_exists('log_new') && function_exists('build_change_diff')) {
                $changes = build_change_diff(
                    [
                        'Assigned Room' => $oldRoomLabel,
                        'Room Type' => $oldTypeName,
                    ],
                    [
                        'Assigned Room' => "Room #{$newRoom->room_number}",
                        'Room Type' => $newRoom->roomType?->name ?? $oldTypeName,
                        'Old Room Status' => $reservation->status === ReservationStatusEnum::CheckedIn ? strtoupper($oldRoomStatus) : 'Unchanged',
                        'Move Reason' => $reason ?: 'Room transfer',
                    ]
                );
                log_new("Moved reservation {$reservation->reservation_number} from {$oldRoomLabel} to Room #{$newRoom->room_number}", $changes);
            }

            return $reservation->fresh(['room', 'roomType', 'guest']);
        });
    }
}
