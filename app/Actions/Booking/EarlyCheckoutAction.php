<?php

namespace App\Actions\Booking;

use App\Enums\FolioItemSourceEnum;
use App\Enums\ReservationStatusEnum;
use App\Models\FolioItem;
use App\Models\Reservation;
use App\Models\ReservationStatusHistory;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EarlyCheckoutAction
{
    public function execute(Reservation $reservation, ?string $newDepartureDate = null, ?string $reason = null): Reservation
    {
        $targetDeparture = Carbon::parse($newDepartureDate ?: Carbon::today()->toDateString())->startOfDay();
        $currentDeparture = Carbon::parse($reservation->departure_date)->startOfDay();
        $arrival = Carbon::parse($reservation->arrival_date)->startOfDay();

        if ($targetDeparture->gte($currentDeparture)) {
            throw ValidationException::withMessages([
                'new_departure_date' => 'Early checkout date must be earlier than the current departure date.',
            ]);
        }

        if ($targetDeparture->lte($arrival)) {
            $targetDeparture = $arrival->copy()->addDay();
        }

        $unusedNights = max(0, (int) $targetDeparture->diffInDays($currentDeparture));

        return DB::transaction(function () use ($reservation, $targetDeparture, $unusedNights, $reason) {
            $oldDate = Carbon::parse($reservation->departure_date)->toDateString();

            $reservation->update([
                'departure_date' => $targetDeparture->toDateString(),
            ]);

            if ($reservation->folio && $unusedNights > 0) {
                $creditBase = bcmul((string) $reservation->rate_applied, (string) $unusedNights, 2);
                FolioItem::create([
                    'folio_id' => $reservation->folio->id,
                    'description' => "Early Checkout Credit ({$unusedNights} unused night(s))" . ($reason ? " - {$reason}" : ''),
                    'source_type' => FolioItemSourceEnum::Discount->value,
                    'source_reference_type' => Reservation::class,
                    'source_reference_id' => $reservation->id,
                    'quantity' => $unusedNights,
                    'unit_price' => '-' . number_format((float) $reservation->rate_applied, 2, '.', ''),
                    'amount' => '-' . $creditBase,
                    'posted_by' => auth()->id(),
                ]);
            }

            ReservationStatusHistory::create([
                'reservation_id' => $reservation->id,
                'from_status' => $reservation->status->value,
                'to_status' => $reservation->status->value,
                'note' => "Early checkout adjusted from {$oldDate} to {$targetDeparture->toDateString()} ({$unusedNights} unused night(s) credited)",
                'changed_by' => auth()->id(),
            ]);

            if (function_exists('log_new')) {
                log_new("Early checkout adjustment on {$reservation->reservation_number}: {$unusedNights} unused night(s) credited");
            }

            return $reservation->fresh(['guest', 'room', 'roomType', 'folio']);
        });
    }
}

