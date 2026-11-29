<?php

namespace App\Actions\Booking;

use App\Actions\Billing\PostFolioChargeAction;
use App\Enums\FolioItemSourceEnum;
use App\Enums\ReservationStatusEnum;
use App\Models\Reservation;
use App\Models\ReservationStatusHistory;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ExtendStayAction
{
    public function execute(Reservation $reservation, string $newDepartureDate, ?string $reason = null): Reservation
    {
        $currentDeparture = Carbon::parse($reservation->departure_date)->startOfDay();
        $targetDeparture = Carbon::parse($newDepartureDate)->startOfDay();

        if ($targetDeparture->lte($currentDeparture)) {
            throw ValidationException::withMessages([
                'new_departure_date' => 'New departure date must be after the current departure date.',
            ]);
        }

        if (in_array($reservation->status, [ReservationStatusEnum::CheckedOut, ReservationStatusEnum::Cancelled], true)) {
            throw ValidationException::withMessages([
                'status' => 'Cannot extend a checked-out or cancelled reservation.',
            ]);
        }

        // Prevent room double-booking on the extended window
        if ($reservation->room_id) {
            $overlap = Reservation::where('hotel_id', $reservation->hotel_id)
                ->where('room_id', $reservation->room_id)
                ->where('id', '!=', $reservation->id)
                ->whereIn('status', [
                    ReservationStatusEnum::Tentative->value,
                    ReservationStatusEnum::Confirmed->value,
                    ReservationStatusEnum::CheckedIn->value,
                ])
                ->where('arrival_date', '<', $targetDeparture->toDateString())
                ->where('departure_date', '>', $currentDeparture->toDateString())
                ->exists();

            if ($overlap) {
                throw ValidationException::withMessages([
                    'new_departure_date' => 'Room is already booked by another guest during the extended dates.',
                ]);
            }
        }

        $extraNights = (int) $currentDeparture->diffInDays($targetDeparture);

        return DB::transaction(function () use ($reservation, $targetDeparture, $extraNights, $reason) {
            $oldDate = Carbon::parse($reservation->departure_date)->toDateString();

            $reservation->update([
                'departure_date' => $targetDeparture->toDateString(),
            ]);

            if ($reservation->folio && $extraNights > 0) {
                $postCharge = new PostFolioChargeAction();
                $postCharge->execute($reservation->folio, [
                    'description' => "Stay Extension - {$reservation->roomType?->name} (+{$extraNights} " . Str::plural('night', $extraNights) . ")",
                    'source_type' => FolioItemSourceEnum::RoomCharge,
                    'source_reference_type' => Reservation::class,
                    'source_reference_id' => $reservation->id,
                    'quantity' => $extraNights,
                    'unit_price' => $reservation->rate_applied,
                    'posted_by' => auth()->id(),
                ], applyTaxes: true);
            }

            ReservationStatusHistory::create([
                'reservation_id' => $reservation->id,
                'from_status' => $reservation->status->value,
                'to_status' => $reservation->status->value,
                'note' => "Extended stay from {$oldDate} to {$targetDeparture->toDateString()} (+{$extraNights} nights)" . ($reason ? ": {$reason}" : ''),
                'changed_by' => auth()->id(),
            ]);

            if (function_exists('log_new')) {
                log_new("Extended reservation {$reservation->reservation_number} by {$extraNights} night(s) to {$targetDeparture->toDateString()}");
            }

            return $reservation->fresh(['guest', 'room', 'roomType', 'folio']);
        });
    }
}

