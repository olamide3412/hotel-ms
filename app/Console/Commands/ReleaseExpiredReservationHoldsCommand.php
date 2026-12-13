<?php

namespace App\Console\Commands;

use App\Enums\ReservationStatusEnum;
use App\Models\Reservation;
use App\Models\ReservationStatusHistory;
use Carbon\Carbon;
use Illuminate\Console\Command;

class ReleaseExpiredReservationHoldsCommand extends Command
{
    protected $signature = 'reservations:release-expired-holds';

    protected $description = 'Cancel expired unpaid tentative online reservation holds and release room inventory.';

    public function handle(): int
    {
        $expired = Reservation::withoutGlobalScopes()
            ->where('status', ReservationStatusEnum::Tentative->value)
            ->whereNotNull('hold_expires_at')
            ->where('hold_expires_at', '<=', Carbon::now())
            ->get();

        $count = 0;

        foreach ($expired as $reservation) {
            $oldStatus = $reservation->status->value;
            $reservation->update([
                'status' => ReservationStatusEnum::Cancelled->value,
            ]);

            ReservationStatusHistory::create([
                'reservation_id' => $reservation->id,
                'from_status' => $oldStatus,
                'to_status' => ReservationStatusEnum::Cancelled->value,
                'note' => 'Auto-cancelled: unpaid online payment hold expired.',
                'changed_by' => null,
            ]);

            if (function_exists('log_new')) {
                log_new("Auto-released expired unpaid online hold {$reservation->reservation_number}");
            }

            $count++;
        }

        $this->info("Released {$count} expired unpaid reservation hold(s).");

        return self::SUCCESS;
    }
}
