<?php

namespace App\Actions\Booking;

use App\Enums\ReservationStatusEnum;
use App\Enums\RoomStatusEnum;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\ReservationStatusHistory;
use App\Models\Room;
use App\Models\RoomType;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateReservationAction
{
    public function execute(array $data, ?Hotel $hotel = null): Reservation
    {
        $hotel = $hotel ?: (auth()->user()?->currentHotel ?: Hotel::first());

        if (!$hotel) {
            throw ValidationException::withMessages(['hotel' => 'No active hotel property selected.']);
        }

        $arrivalDate = Carbon::parse($data['arrival_date'])->toDateString();
        $departureDate = Carbon::parse($data['departure_date'])->toDateString();

        if ($arrivalDate >= $departureDate) {
            throw ValidationException::withMessages([
                'departure_date' => 'Departure date must be after arrival date.'
            ]);
        }

        $roomTypeId = $data['room_type_id'];
        $roomId = $data['room_id'] ?? null;

        return DB::transaction(function () use ($data, $hotel, $arrivalDate, $departureDate, $roomTypeId, $roomId) {
            // Pessimistic row lock + Overlap Prevention check if a room is assigned
            if ($roomId) {
                Room::withoutGlobalScopes()
                    ->where('hotel_id', $hotel->id)
                    ->where('id', $roomId)
                    ->lockForUpdate()
                    ->first();

                $overlapping = Reservation::withoutGlobalScopes()
                    ->with(['guest', 'room'])
                    ->where('hotel_id', $hotel->id)
                    ->where('room_id', $roomId)
                    ->occupyingInventory()
                    ->where(function ($query) use ($arrivalDate, $departureDate) {
                        $query->where('arrival_date', '<', $departureDate)
                              ->where('departure_date', '>', $arrivalDate);
                    })
                    ->orderBy('arrival_date')
                    ->first();

                if ($overlapping) {
                    $roomNum = $overlapping->room?->room_number ?? $roomId;
                    $clashGuest = $overlapping->guest?->full_name ?: 'Another Guest';
                    $clashArr = Carbon::parse($overlapping->arrival_date)->toDateString();
                    $clashDep = Carbon::parse($overlapping->departure_date)->toDateString();

                    throw ValidationException::withMessages([
                        'room_id' => "Date clash on Room #{$roomNum}: already booked by {$clashGuest} ({$overlapping->reservation_number}: {$clashArr} → {$clashDep}), which overlaps {$arrivalDate} → {$departureDate}.",
                    ]);
                }
            }

            // Guest handling: find existing by phone or create new
            if (!empty($data['guest_id'])) {
                $guest = Guest::where('hotel_id', $hotel->id)->findOrFail($data['guest_id']);
            } else {
                $guest = Guest::firstOrCreate(
                    [
                        'hotel_id' => $hotel->id,
                        'phone' => $data['guest_phone'],
                    ],
                    [
                        'first_name' => $data['guest_first_name'],
                        'last_name' => $data['guest_last_name'],
                        'email' => $data['guest_email'] ?? null,
                        'id_type' => $data['guest_id_type'] ?? 'nin',
                        'id_number' => $data['guest_id_number'] ?? null,
                        'address' => $data['guest_address'] ?? null,
                        'nationality' => $data['guest_nationality'] ?? 'Nigerian',
                    ]
                );
            }

            // Determine rate applied
            $roomType = RoomType::withoutGlobalScopes()->where('hotel_id', $hotel->id)->findOrFail($roomTypeId);
            $rateApplied = $data['rate_applied'] ?? null;
            if ($rateApplied === null && isset($data['rate_applied_kobo'])) {
                $rateApplied = bcdiv((string) $data['rate_applied_kobo'], '100', 2);
            }
            if ($rateApplied === null) {
                $rateApplied = $roomType->base_rate;
            }
            $rateApplied = number_format((float) $rateApplied, 2, '.', '');

            $depositRequired = $data['deposit_required'] ?? null;
            if ($depositRequired === null && isset($data['deposit_required_kobo'])) {
                $depositRequired = bcdiv((string) $data['deposit_required_kobo'], '100', 2);
            }
            $depositRequired = number_format((float) ($depositRequired ?? 0), 2, '.', '');

            // Generate reservation number
            $prefix = $hotel->reservation_prefix ?: 'RES-';
            $resNumber = $prefix . strtoupper(Carbon::now()->format('ymd')) . '-' . strtoupper(Str::random(4));

            $reservation = Reservation::create([
                'hotel_id' => $hotel->id,
                'guest_id' => $guest->id,
                'room_type_id' => $roomTypeId,
                'room_id' => $roomId,
                'reservation_number' => $resNumber,
                'status' => $data['status'] ?? ReservationStatusEnum::Confirmed->value,
                'source' => $data['source'] ?? 'walk_in',
                'arrival_date' => $arrivalDate,
                'departure_date' => $departureDate,
                'hold_expires_at' => $data['hold_expires_at'] ?? null,
                'adults' => $data['adults'] ?? 1,
                'children' => $data['children'] ?? 0,
                'rate_applied' => $rateApplied,
                'deposit_required' => $depositRequired,
                'special_requests' => $data['special_requests'] ?? null,
                'created_by' => auth()->id(),
            ]);

            ReservationStatusHistory::create([
                'reservation_id' => $reservation->id,
                'from_status' => null,
                'to_status' => $reservation->status->value,
                'note' => 'Reservation created (' . ($data['source'] ?? 'walk_in') . ')',
                'changed_by' => auth()->id(),
            ]);

            // Automatically create and link Folio
            $month = Carbon::now()->format('Ym');
            $folioCount = \App\Models\Folio::withoutGlobalScopes()
                ->where('hotel_id', $hotel->id)
                ->whereYear('created_at', Carbon::now()->year)
                ->whereMonth('created_at', Carbon::now()->month)
                ->count() + 1;
            $folioNumber = sprintf("FOL-%s-%04d", $month, $folioCount);

            $folio = \App\Models\Folio::create([
                'hotel_id' => $hotel->id,
                'reservation_id' => $reservation->id,
                'guest_id' => $guest->id,
                'folio_number' => $folioNumber,
                'status' => \App\Enums\FolioStatusEnum::Open->value,
                'opened_at' => Carbon::now(),
                'notes' => "Folio automatically opened for reservation #{$resNumber}",
            ]);

            // Post initial room charges with itemized taxes
            $nights = $reservation->nights_count;
            $postChargeAction = new \App\Actions\Billing\PostFolioChargeAction();
            $postChargeAction->execute($folio, [
                'description' => "Room Charge - {$roomType->name} ({$nights} " . \Illuminate\Support\Str::plural('night', $nights) . ")",
                'source_type' => \App\Enums\FolioItemSourceEnum::RoomCharge,
                'source_reference_type' => \App\Models\Reservation::class,
                'source_reference_id' => $reservation->id,
                'quantity' => $nights,
                'unit_price' => $rateApplied,
                'posted_by' => auth()->id(),
            ], applyTaxes: true);

            // Record initial deposit payment(s) — supports split payments across Cash / POS / Bank Transfer
            $recordPaymentAction = new \App\Actions\Billing\RecordPaymentAction();
            $splitPayments = is_array($data['payments'] ?? null)
                ? array_values(array_filter($data['payments'], fn ($p) => (float) ($p['amount'] ?? 0) > 0))
                : [];

            if (! empty($splitPayments)) {
                $isSplit = count($splitPayments) > 1;
                foreach ($splitPayments as $idx => $entry) {
                    $recordPaymentAction->execute($folio, [
                        'method' => $entry['method'] ?: \App\Enums\PaymentMethodEnum::Cash->value,
                        'amount' => number_format((float) $entry['amount'], 2, '.', ''),
                        'reference' => $entry['reference'] ?? null,
                        'bank_name' => $entry['bank_name'] ?? null,
                        'notes' => $isSplit
                            ? 'Initial deposit on booking (split ' . ($idx + 1) . ' of ' . count($splitPayments) . ')'
                            : 'Initial deposit on booking',
                        'received_by' => auth()->id(),
                        'skip_duplicate_check' => $isSplit,
                    ]);
                }
            } else {
                $depositPaid = $data['deposit_paid'] ?? null;
                if ($depositPaid === null && isset($data['deposit_paid_kobo'])) {
                    $depositPaid = bcdiv((string) $data['deposit_paid_kobo'], '100', 2);
                }
                if ($depositPaid !== null && (float) $depositPaid > 0) {
                    $recordPaymentAction->execute($folio, [
                        'method' => $data['payment_method'] ?? \App\Enums\PaymentMethodEnum::Cash->value,
                        'amount' => number_format((float) $depositPaid, 2, '.', ''),
                        'reference' => $data['payment_reference'] ?? null,
                        'bank_name' => $data['bank_name'] ?? null,
                        'notes' => 'Initial deposit on booking',
                        'received_by' => auth()->id(),
                    ]);
                }
            }

            if (function_exists('log_new')) {
                log_new("Created reservation {$reservation->reservation_number} for guest {$guest->full_name} with Folio {$folioNumber}");
            }

            return $reservation;
        });
    }
}
