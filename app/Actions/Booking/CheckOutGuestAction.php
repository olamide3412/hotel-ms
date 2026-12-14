<?php

namespace App\Actions\Booking;

use App\Actions\Housekeeping\CreateHousekeepingTaskAction;
use App\Enums\FolioStatusEnum;
use App\Enums\HousekeepingPriorityEnum;
use App\Enums\HousekeepingTaskTypeEnum;
use App\Enums\ReservationStatusEnum;
use App\Enums\RoomStatusEnum;
use App\Models\Reservation;
use App\Models\ReservationStatusHistory;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CheckOutGuestAction
{
    public function execute(Reservation $reservation, array $options = []): Reservation
    {
        if ($reservation->status !== ReservationStatusEnum::CheckedIn) {
            throw ValidationException::withMessages(['status' => 'Only checked-in reservations can be checked out.']);
        }

        $reservation->loadMissing(['folio', 'room', 'guest']);
        $folio = $reservation->folio;
        $balance = $folio ? round((float) $folio->balance(), 2) : 0.0;

        $allowUnpaid = (bool) ($options['allow_unpaid'] ?? false);
        $overrideReason = trim((string) ($options['override_reason'] ?? ''));

        $user = auth()->user();
        $isManagerOrSuperAdmin = $user && (
            $user->isSuperAdmin()
            || strtolower((string) $user->role) === 'hotel manager'
        );

        $unpaidOverrideNote = '';

        if ($balance > 0.01) {
            if (! $allowUnpaid || ! $isManagerOrSuperAdmin) {
                $formatted = number_format($balance, 2);
                $msg = $isManagerOrSuperAdmin
                    ? "Outstanding folio balance of ₦{$formatted}. Settle payment in Folio & Billing or confirm Manager Override with a reason."
                    : "Cannot check out guest: outstanding folio balance of ₦{$formatted} must be settled first. Open Folio & Billing to collect payment (only a Manager or Super Admin can override unpaid checkouts).";

                throw ValidationException::withMessages(['folio' => $msg]);
            }

            if ($overrideReason === '') {
                throw ValidationException::withMessages([
                    'override_reason' => 'A reason is required when checking out a guest with an unpaid balance.',
                ]);
            }

            $unpaidOverrideNote = ' [MANAGER OVERRIDE — Unpaid balance ₦' . number_format($balance, 2) . ": {$overrideReason}]";
        }

        return DB::transaction(function () use ($reservation, $folio, $balance, $unpaidOverrideNote) {
            $fromStatus = $reservation->status->value;

            $reservation->update([
                'status' => ReservationStatusEnum::CheckedOut->value,
                'actual_check_out_at' => Carbon::now(),
            ]);

            // Auto-close settled folio on checkout
            $folioClosedNote = '';
            if ($folio && $balance <= 0.01 && $folio->status !== FolioStatusEnum::Closed) {
                $folio->update([
                    'status' => FolioStatusEnum::Closed->value,
                    'closed_at' => Carbon::now(),
                ]);
                $folioClosedNote = ' Folio settled and closed.';
            }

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
                'note' => "Guest checked out. Room marked Dirty.{$folioClosedNote}{$unpaidOverrideNote}",
                'changed_by' => auth()->id(),
            ]);

            if (function_exists('log_new')) {
                log_new("Checked out reservation {$reservation->reservation_number} from Room " . ($reservation->room?->room_number ?? 'N/A') . $unpaidOverrideNote);
            }

            return $reservation->fresh(['guest', 'room', 'roomType', 'folio']);
        });
    }
}
