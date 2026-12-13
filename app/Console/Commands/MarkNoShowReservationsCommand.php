<?php

namespace App\Console\Commands;

use App\Enums\ReservationStatusEnum;
use App\Models\Reservation;
use App\Models\ReservationStatusHistory;
use Carbon\Carbon;
use Illuminate\Console\Command;

class MarkNoShowReservationsCommand extends Command
{
    protected $signature = 'reservations:mark-no-shows';

    protected $description = 'Automatically mark past-due unarrived reservations as No-Show to free room inventory.';

    public function handle(): int
    {
        $today = Carbon::today('Africa/Lagos')->toDateString();

        $candidates = Reservation::withoutGlobalScopes()
            ->with(['folio.payments'])
            ->whereIn('status', [
                ReservationStatusEnum::Tentative->value,
                ReservationStatusEnum::Confirmed->value,
            ])
            ->whereDate('arrival_date', '<', $today)
            ->get();

        $count = 0;

        foreach ($candidates as $reservation) {
            $departureStr = Carbon::parse($reservation->departure_date)->toDateString();

            // Protect paid multi-night confirmed stays until their departure date has also elapsed
            if ($reservation->status === ReservationStatusEnum::Confirmed && $departureStr > $today) {
                $hasPaid = $reservation->folio
                    && $reservation->folio->payments
                    && (float) $reservation->folio->payments->sum('amount') > 0;

                if ($hasPaid) {
                    continue;
                }
            }

            $oldStatus = $reservation->status->value;
            $arrivalStr = Carbon::parse($reservation->arrival_date)->toDateString();

            $reservation->update([
                'status' => ReservationStatusEnum::NoShow->value,
            ]);

            ReservationStatusHistory::create([
                'reservation_id' => $reservation->id,
                'from_status' => $oldStatus,
                'to_status' => ReservationStatusEnum::NoShow->value,
                'note' => "Auto-marked No-Show: arrival date ({$arrivalStr}) passed without check-in.",
                'changed_by' => null,
            ]);

            if (function_exists('log_new')) {
                log_new("Auto-marked reservation {$reservation->reservation_number} as No-Show (arrival {$arrivalStr} passed)");
            }

            $count++;
        }

        $this->info("Marked {$count} unarrived reservation(s) as No-Show.");

        return self::SUCCESS;
    }
}
