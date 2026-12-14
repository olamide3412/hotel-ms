<?php

namespace App\Http\Controllers\Public;

use App\Actions\Booking\CreateReservationAction;
use App\Enums\FolioItemSourceEnum;
use App\Enums\HotelFeatureEnum;
use App\Enums\ReservationSourceEnum;
use App\Enums\ReservationStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\FolioItem;
use App\Models\Hotel;
use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Services\Notifications\SmsService;
use App\Services\Payments\FlutterwaveService;
use App\Services\Payments\PaystackService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Throwable;

class PublicBookingController extends Controller
{
    public function checkAvailability(Request $request, Hotel $hotel)
    {
        if (! $hotel->is_active || ! $hotel->hasFeature(HotelFeatureEnum::OnlineBooking)) {
            return response()->json(['error' => 'Online booking is disabled for this property.'], 403);
        }

        $monthStr = $request->query('month', Carbon::today()->format('Y-m'));
        $roomTypeId = $request->query('room_type_id');
        $arrival = $request->query('arrival_date');
        $departure = $request->query('departure_date');

        $startOfMonth = Carbon::createFromFormat('Y-m', $monthStr)->startOfMonth();
        $endOfMonth = $startOfMonth->copy()->endOfMonth();

        $activeStatuses = [
            ReservationStatusEnum::Tentative->value,
            ReservationStatusEnum::Confirmed->value,
            ReservationStatusEnum::CheckedIn->value,
        ];

        $bookedDates = [];
        if ($roomTypeId) {
            $totalRooms = Room::withoutGlobalScopes()
                ->where('hotel_id', $hotel->id)
                ->where('room_type_id', $roomTypeId)
                ->whereNotIn('status', ['out_of_service', 'maintenance'])
                ->count();

            $reservations = Reservation::withoutGlobalScopes()
                ->where('hotel_id', $hotel->id)
                ->where('room_type_id', $roomTypeId)
                ->occupyingInventory()
                ->where('arrival_date', '<=', $endOfMonth->toDateString())
                ->where('departure_date', '>', $startOfMonth->toDateString())
                ->get(['arrival_date', 'departure_date']);

            foreach (CarbonPeriod::create($startOfMonth, $endOfMonth) as $day) {
                $dayStr = $day->toDateString();
                if ($totalRooms === 0) {
                    $bookedDates[] = $dayStr;
                    continue;
                }
                $used = $reservations->filter(function ($r) use ($dayStr) {
                    return Carbon::parse($r->arrival_date)->toDateString() <= $dayStr
                        && Carbon::parse($r->departure_date)->toDateString() > $dayStr;
                })->count();

                if ($used >= $totalRooms) {
                    $bookedDates[] = $dayStr;
                }
            }
        }

        $roomTypeAvailability = [];
        $activeTypes = collect();
        if ($arrival && $departure && $arrival < $departure) {
            $activeTypes = RoomType::withoutGlobalScopes()
                ->where('hotel_id', $hotel->id)
                ->where('is_active', true)
                ->get();

            $allRoomsByType = Room::withoutGlobalScopes()
                ->where('hotel_id', $hotel->id)
                ->whereNotIn('status', ['out_of_service', 'maintenance'])
                ->get(['id', 'room_type_id'])
                ->groupBy('room_type_id');

            $windowReservationsByType = Reservation::withoutGlobalScopes()
                ->where('hotel_id', $hotel->id)
                ->occupyingInventory()
                ->where('arrival_date', '<', $departure)
                ->where('departure_date', '>', $arrival)
                ->get(['id', 'room_type_id', 'room_id', 'arrival_date', 'departure_date'])
                ->groupBy('room_type_id');

            foreach ($activeTypes as $rt) {
                $typeRooms = $allRoomsByType->get($rt->id, collect());
                $typeRes = $windowReservationsByType->get($rt->id, collect());
                $roomTypeAvailability[$rt->id] = $this->countFreePhysicalRooms(
                    $typeRooms,
                    $typeRes,
                    $arrival,
                    $departure
                );
            }
        }

        $availableCount = $roomTypeId && isset($roomTypeAvailability[$roomTypeId])
            ? (int) $roomTypeAvailability[$roomTypeId]
            : null;

        $stayBreakdown = [];
        $blockedNights = [];
        $nextAvailableDate = null;
        $suggestions = null;

        if ($roomTypeId && $arrival && $departure && $arrival < $departure) {
            $arrivalCarbon = Carbon::parse($arrival);
            $departureCarbon = Carbon::parse($departure);
            $requestedNights = max(1, (int) $arrivalCarbon->diffInDays($departureCarbon));

            $selectedRooms = Room::withoutGlobalScopes()
                ->where('hotel_id', $hotel->id)
                ->where('room_type_id', $roomTypeId)
                ->whereNotIn('status', ['out_of_service', 'maintenance'])
                ->get(['id']);

            $scanEnd = $departureCarbon->copy()->addDays(60);
            $futureRes = Reservation::withoutGlobalScopes()
                ->where('hotel_id', $hotel->id)
                ->where('room_type_id', $roomTypeId)
                ->occupyingInventory()
                ->where('arrival_date', '<=', $scanEnd->toDateString())
                ->where('departure_date', '>', $arrivalCarbon->toDateString())
                ->get(['id', 'room_id', 'arrival_date', 'departure_date']);

            // Build night-by-night availability breakdown for the requested stay
            $nightIdx = 0;
            $cursor = $arrivalCarbon->copy();
            while ($cursor->lt($departureCarbon) && $nightIdx < 60) {
                $nightIdx++;
                $nightStart = $cursor->toDateString();
                $nightEnd = $cursor->copy()->addDay()->toDateString();
                $freeOnNight = $this->countFreePhysicalRooms($selectedRooms, $futureRes, $nightStart, $nightEnd);

                $stayBreakdown[] = [
                    'date' => $nightStart,
                    'night_number' => $nightIdx,
                    'available_rooms' => $freeOnNight,
                    'is_available' => $freeOnNight > 0,
                ];

                if ($freeOnNight === 0) {
                    $blockedNights[] = $nightStart;
                }

                $cursor->addDay();
            }

            if ($availableCount === 0) {
                // 1. Shorten stay: max consecutive nights starting from arrival with at least 1 free physical room
                $shortenStay = null;
                if ($selectedRooms->isNotEmpty() && $requestedNights > 1) {
                    $maxOpenNights = 0;
                    $maxOpenFreeRooms = 0;
                    for ($n = 1; $n < $requestedNights; $n++) {
                        $candDep = $arrivalCarbon->copy()->addDays($n)->toDateString();
                        $freeForN = $this->countFreePhysicalRooms($selectedRooms, $futureRes, $arrival, $candDep);
                        if ($freeForN > 0) {
                            $maxOpenNights = $n;
                            $maxOpenFreeRooms = $freeForN;
                        } else {
                            break;
                        }
                    }

                    if ($maxOpenNights > 0) {
                        $shortenStay = [
                            'nights' => $maxOpenNights,
                            'arrival_date' => $arrival,
                            'departure_date' => $arrivalCarbon->copy()->addDays($maxOpenNights)->toDateString(),
                            'available_rooms' => $maxOpenFreeRooms,
                        ];
                    }
                }

                // 2. Next available consecutive window for the full requested nights (respecting hotel advance booking window)
                $nextConsecutiveWindow = null;
                if ($selectedRooms->isNotEmpty()) {
                    $scanCursor = $arrivalCarbon->copy()->addDay();
                    $maxScanStart = $arrivalCarbon->copy()->addDays(60);
                    $maxAdvanceDays = (int) ($hotel->max_advance_booking_days ?? 0);
                    if ($maxAdvanceDays > 0) {
                        $hardCap = Carbon::today('Africa/Lagos')->addDays($maxAdvanceDays);
                        if ($hardCap->lt($maxScanStart)) {
                            $maxScanStart = $hardCap;
                        }
                    }

                    while ($scanCursor->lte($maxScanStart)) {
                        $candStart = $scanCursor->toDateString();
                        $candEnd = $scanCursor->copy()->addDays($requestedNights)->toDateString();

                        // Also capture earliest single open night for backward compatibility
                        if ($nextAvailableDate === null) {
                            $oneNightFree = $this->countFreePhysicalRooms(
                                $selectedRooms,
                                $futureRes,
                                $candStart,
                                $scanCursor->copy()->addDay()->toDateString()
                            );
                            if ($oneNightFree > 0) {
                                $nextAvailableDate = $candStart;
                            }
                        }

                        $freeFullWindow = $this->countFreePhysicalRooms($selectedRooms, $futureRes, $candStart, $candEnd);
                        if ($freeFullWindow > 0) {
                            $nextConsecutiveWindow = [
                                'nights' => $requestedNights,
                                'arrival_date' => $candStart,
                                'departure_date' => $candEnd,
                                'available_rooms' => $freeFullWindow,
                            ];
                            if ($nextAvailableDate === null) {
                                $nextAvailableDate = $candStart;
                            }
                            break;
                        }

                        $scanCursor->addDay();
                    }
                }

                // 3. Alternative room types available for the exact selected dates
                $selectedTypeObj = $activeTypes->firstWhere('id', (int) $roomTypeId);
                $selectedRate = (float) ($selectedTypeObj->base_rate ?? 0);

                $alternativeRoomTypes = $activeTypes
                    ->filter(fn ($rt) => (int) $rt->id !== (int) $roomTypeId && ($roomTypeAvailability[$rt->id] ?? 0) > 0)
                    ->sortBy(fn ($rt) => abs((float) $rt->base_rate - $selectedRate))
                    ->values()
                    ->map(fn ($rt) => [
                        'id' => $rt->id,
                        'name' => $rt->name,
                        'base_rate' => (float) $rt->base_rate,
                        'max_occupancy' => $rt->max_occupancy,
                        'available_count' => (int) ($roomTypeAvailability[$rt->id] ?? 0),
                        'image' => is_array($rt->images) && count($rt->images) > 0 ? $rt->images[0] : null,
                    ])
                    ->all();

                // Build a clear explanation of WHY the selected stay is unavailable
                if ($selectedRooms->isEmpty()) {
                    $reason = 'This room type currently has no active rooms available for booking.';
                } elseif (count($blockedNights) > 0) {
                    $firstBlocked = $blockedNights[0];
                    $firstBlockedEntry = collect($stayBreakdown)->firstWhere('date', $firstBlocked);
                    $nightNum = $firstBlockedEntry['night_number'] ?? 1;
                    $formattedBlocked = Carbon::parse($firstBlocked)->format('M j');

                    if ($nightNum > 1) {
                        $openBefore = $nightNum - 1;
                        $reason = "Another guest has already booked starting on {$formattedBlocked} (Night {$nightNum} of {$requestedNights}), so only the first {$openBefore} " . ($openBefore === 1 ? 'night is' : 'nights are') . ' open.';
                    } else {
                        $blockedCount = count($blockedNights);
                        $reason = "No room of this type is free on {$formattedBlocked} (Night 1)" . ($blockedCount > 1 ? " and {$blockedCount} of your {$requestedNights} selected nights are already booked." : '.');
                    }
                } else {
                    $reason = "No single room is continuously free for all {$requestedNights} consecutive nights because existing bookings overlap mid-stay.";
                }

                $suggestions = [
                    'reason' => $reason,
                    'requested_nights' => $requestedNights,
                    'blocked_nights' => $blockedNights,
                    'shorten_stay' => $shortenStay,
                    'next_consecutive_window' => $nextConsecutiveWindow,
                    'alternative_room_types' => $alternativeRoomTypes,
                ];
            }
        }

        return response()->json([
            'month' => $monthStr,
            'booked_dates' => $bookedDates,
            'room_type_availability' => $roomTypeAvailability,
            'available_count' => $availableCount,
            'next_available_date' => $nextAvailableDate,
            'stay_breakdown' => $stayBreakdown,
            'blocked_nights' => $blockedNights,
            'suggestions' => $suggestions,
        ]);
    }

    /**
     * Count how many distinct physical rooms have zero overlapping reservations across [start, end).
     */
    private function countFreePhysicalRooms($rooms, $reservations, string $start, string $end): int
    {
        $totalRooms = $rooms->count();
        if ($totalRooms === 0) {
            return 0;
        }

        $overlapping = $reservations->filter(function ($r) use ($start, $end) {
            $rArr = Carbon::parse($r->arrival_date)->toDateString();
            $rDep = Carbon::parse($r->departure_date)->toDateString();

            return $rArr < $end && $rDep > $start;
        });

        $occupiedRoomIds = $overlapping->pluck('room_id')->filter()->unique()->all();
        $unassignedCount = $overlapping->whereNull('room_id')->count();

        $freeNamedRooms = $rooms->reject(fn ($room) => in_array($room->id, $occupiedRoomIds, true))->count();

        return max(0, $freeNamedRooms - $unassignedCount);
    }

    public function store(
        Request $request,
        Hotel $hotel,
        CreateReservationAction $createReservation,
        PaystackService $paystack,
        FlutterwaveService $flutterwave,
        SmsService $sms
    ) {
        if (! $hotel->is_active || ! $hotel->hasFeature(HotelFeatureEnum::OnlineBooking)) {
            return response()->json(['error' => 'Online booking is currently disabled for this property.'], 403);
        }

        $validated = $request->validate([
            'room_type_id' => ['required', 'integer', 'exists:room_types,id'],
            'room_count' => ['nullable', 'integer', 'min:1', 'max:20'],
            'arrival_date' => ['required', 'date', 'after_or_equal:today'],
            'departure_date' => ['required', 'date', 'after:arrival_date'],
            'adults' => ['nullable', 'integer', 'min:1', 'max:20'],
            'children' => ['nullable', 'integer', 'min:0', 'max:20'],
            'guest_first_name' => ['required', 'string', 'max:100'],
            'guest_last_name' => ['required', 'string', 'max:100'],
            'guest_phone' => ['required', 'string', 'max:30'],
            'guest_email' => ['required', 'email', 'max:150'],
            'special_requests' => ['nullable', 'string', 'max:500'],
            'include_caution_fee' => ['nullable', 'boolean'],
            'refund_bank_name' => ['nullable', 'string', 'max:100'],
            'refund_account_number' => ['nullable', 'string', 'max:20'],
            'refund_account_name' => ['nullable', 'string', 'max:150'],
            'promo_code' => ['nullable', 'string', 'max:50'],
            'payment_option' => ['required', 'string', 'in:pay_at_hotel,paystack,flutterwave'],
        ]);

        $roomCount = max(1, (int) ($validated['room_count'] ?? 1));

        // Enforce hotel's online advance booking window & max stay length (Front Desk staff are unaffected)
        $todayLagos = Carbon::today('Africa/Lagos');
        $arrivalCarbon = Carbon::parse($validated['arrival_date'])->startOfDay();
        $departureCarbon = Carbon::parse($validated['departure_date'])->startOfDay();

        $maxAdvanceDays = (int) ($hotel->max_advance_booking_days ?? 0);
        if ($maxAdvanceDays > 0) {
            $maxAllowedArrival = $todayLagos->copy()->addDays($maxAdvanceDays);
            if ($arrivalCarbon->gt($maxAllowedArrival)) {
                return response()->json([
                    'message' => "Online bookings are only open up to {$maxAdvanceDays} days in advance (check-in on or before {$maxAllowedArrival->format('M j, Y')}). Please contact reception for long-range bookings.",
                ], 422);
            }
        }

        $maxStayNights = (int) ($hotel->max_online_stay_nights ?? 0);
        $requestedNights = max(1, (int) $arrivalCarbon->diffInDays($departureCarbon));
        if ($maxStayNights > 0 && $requestedNights > $maxStayNights) {
            return response()->json([
                'message' => "Online bookings are limited to a maximum of {$maxStayNights} nights per stay. Please contact reception for extended stays.",
            ], 422);
        }

        // Verify enough free rooms exist for this room type and date window (with DB row locking & clean-room priority)
        $roomType = RoomType::withoutGlobalScopes()
            ->where('hotel_id', $hotel->id)
            ->where('is_active', true)
            ->findOrFail($validated['room_type_id']);

        $paymentOption = $validated['payment_option'];
        $guestDisplayName = trim("{$validated['guest_first_name']} {$validated['guest_last_name']}");

        $logFailedOnlinePayment = function (string $gatewayLabel, string $reason, ?float $amount = null) use ($hotel, $roomType, $validated, $guestDisplayName, $roomCount) {
            try {
                $amountPart = $amount !== null ? ' | Amount: ₦' . number_format($amount, 2) : '';
                \App\Models\Log::withoutGlobalScopes()->create([
                    'hotel_id' => $hotel->id,
                    'user_id' => auth()->id(),
                    'log' => "Online booking payment failed ({$gatewayLabel}) for {$guestDisplayName} ({$validated['guest_phone']}) — {$roomCount}x {$roomType->name} ({$validated['arrival_date']} to {$validated['departure_date']}){$amountPart}. Reservation NOT placed. Reason: {$reason}",
                ]);
            } catch (Throwable $logEx) {
                Log::warning('Failed to write activity log for failed online booking: ' . $logEx->getMessage());
            }
        };

        // Fail fast BEFORE creating any reservation if the selected payment option is disabled or unconfigured
        if ($paymentOption === 'pay_at_hotel' && ! $hotel->hasFeature(HotelFeatureEnum::PayAtReception)) {
            $logFailedOnlinePayment('Pay at Reception', 'Pay at Reception is disabled for this hotel.');

            return response()->json([
                'status' => 'booking_failed',
                'message' => 'Booking failed: Pay at Reception is disabled for online bookings at this hotel. Please pay online instead.',
            ], 422);
        }

        if ($paymentOption === 'paystack') {
            if (! $hotel->hasFeature(HotelFeatureEnum::Paystack)) {
                $logFailedOnlinePayment('Paystack', 'Paystack is not enabled for this hotel.');

                return response()->json([
                    'status' => 'booking_failed',
                    'message' => 'Booking failed: Paystack online payment is not enabled for this hotel. Your reservation was not placed.',
                ], 422);
            }
            if ($paystack->secretKey($hotel) === '') {
                $logFailedOnlinePayment('Paystack', 'Paystack secret key is not configured.');

                return response()->json([
                    'status' => 'booking_failed',
                    'message' => 'Booking failed: Paystack payment gateway is not configured yet. Your reservation was not placed. Please choose another payment method.',
                ], 422);
            }
        }

        if ($paymentOption === 'flutterwave') {
            if (! $hotel->hasFeature(HotelFeatureEnum::Flutterwave)) {
                $logFailedOnlinePayment('Flutterwave', 'Flutterwave is not enabled for this hotel.');

                return response()->json([
                    'status' => 'booking_failed',
                    'message' => 'Booking failed: Flutterwave online payment is not enabled for this hotel. Your reservation was not placed.',
                ], 422);
            }
            if ($flutterwave->secretKey($hotel) === '') {
                $logFailedOnlinePayment('Flutterwave', 'Flutterwave secret key is not configured.');

                return response()->json([
                    'status' => 'booking_failed',
                    'message' => 'Booking failed: Flutterwave payment gateway is not configured yet. Your reservation was not placed. Please choose another payment method.',
                ], 422);
            }
        }

        $isOnlineGateway = in_array($paymentOption, ['paystack', 'flutterwave'], true);
        $holdExpiresAt = $isOnlineGateway ? Carbon::now()->addMinutes(20) : null;

        $txResult = DB::transaction(function () use ($hotel, $roomType, $validated, $roomCount, $createReservation, $holdExpiresAt) {
            // Lock all candidate physical rooms of this type so concurrent Online & Front Desk requests serialize cleanly
            $candidateRooms = Room::withoutGlobalScopes()
                ->where('hotel_id', $hotel->id)
                ->where('room_type_id', $roomType->id)
                ->whereNotIn('status', ['out_of_service', 'maintenance'])
                ->orderByRaw("CASE status WHEN 'available' THEN 0 WHEN 'cleaning' THEN 1 WHEN 'dirty' THEN 2 ELSE 3 END, room_number ASC")
                ->lockForUpdate()
                ->get();

            $bookedRoomIds = Reservation::withoutGlobalScopes()
                ->where('hotel_id', $hotel->id)
                ->where('room_type_id', $roomType->id)
                ->occupyingInventory()
                ->where('arrival_date', '<', $validated['departure_date'])
                ->where('departure_date', '>', $validated['arrival_date'])
                ->whereNotNull('room_id')
                ->pluck('room_id')
                ->all();

            $freeRooms = $candidateRooms
                ->reject(fn ($r) => in_array($r->id, $bookedRoomIds, true))
                ->take($roomCount)
                ->values();

            if ($freeRooms->count() < $roomCount) {
                return ['error_avail' => $freeRooms->count()];
            }

            $freeRoom = $freeRooms->first();

            // Create primary reservation + folio
            $reservation = $createReservation->execute([
                'room_type_id' => $roomType->id,
                'room_id' => $freeRoom->id,
                'arrival_date' => $validated['arrival_date'],
                'departure_date' => $validated['departure_date'],
                'hold_expires_at' => $holdExpiresAt,
                'adults' => $validated['adults'] ?? 1,
                'children' => $validated['children'] ?? 0,
                'guest_first_name' => $validated['guest_first_name'],
                'guest_last_name' => $validated['guest_last_name'],
                'guest_phone' => $validated['guest_phone'],
                'guest_email' => $validated['guest_email'],
                'special_requests' => $validated['special_requests'] ?? null,
                'source' => ReservationSourceEnum::Online->value,
                'status' => ReservationStatusEnum::Tentative->value,
            ], $hotel);

            // Reserve any additional requested rooms of the same type and consolidate charges onto the primary folio
            $extraReservationIds = [];
            if ($roomCount > 1 && $reservation->folio) {
                $nights = max(1, Carbon::parse($validated['arrival_date'])->diffInDays(Carbon::parse($validated['departure_date'])));
                $extraRoomTotal = round((float) $roomType->base_rate * $nights, 2);
                $vatBps = (int) ($hotel->vat_rate_bps ?? 0);
                $serviceBps = (int) ($hotel->service_charge_rate_bps ?? 0);
                $consumptionBps = (int) ($hotel->consumption_tax_rate_bps ?? 0);

                foreach ($freeRooms->slice(1) as $idx => $extraRoom) {
                    $extraRes = Reservation::create([
                        'hotel_id' => $hotel->id,
                        'guest_id' => $reservation->guest_id,
                        'room_type_id' => $roomType->id,
                        'room_id' => $extraRoom->id,
                        'reservation_number' => $reservation->reservation_number . '-R' . ($idx + 2),
                        'arrival_date' => $validated['arrival_date'],
                        'departure_date' => $validated['departure_date'],
                        'hold_expires_at' => $holdExpiresAt,
                        'adults' => 1,
                        'children' => 0,
                        'status' => ReservationStatusEnum::Tentative->value,
                        'source' => ReservationSourceEnum::Online->value,
                        'rate_applied' => $roomType->base_rate,
                        'special_requests' => "Group room under {$reservation->reservation_number}",
                    ]);
                    $extraReservationIds[] = $extraRes->id;

                    $roomChargeFormatted = number_format($extraRoomTotal, 2, '.', '');
                    FolioItem::create([
                        'folio_id' => $reservation->folio->id,
                        'description' => "Additional Room #{$extraRoom->room_number} ({$roomType->name} × {$nights} night(s))",
                        'source_type' => FolioItemSourceEnum::RoomCharge->value,
                        'source_reference_type' => Reservation::class,
                        'source_reference_id' => $extraRes->id,
                        'quantity' => $nights,
                        'unit_price' => number_format((float) $roomType->base_rate, 2, '.', ''),
                        'amount' => $roomChargeFormatted,
                    ]);

                    foreach ([
                        ['VAT', $vatBps],
                        ['Service Charge', $serviceBps],
                        ['Consumption Tax', $consumptionBps],
                    ] as [$taxLabel, $bps]) {
                        if ($bps > 0) {
                            $taxAmt = round($extraRoomTotal * $bps / 10000, 2);
                            if ($taxAmt > 0) {
                                FolioItem::create([
                                    'folio_id' => $reservation->folio->id,
                                    'description' => "{$taxLabel} (Room #{$extraRoom->room_number})",
                                    'source_type' => FolioItemSourceEnum::Tax->value,
                                    'source_reference_type' => Reservation::class,
                                    'source_reference_id' => $extraRes->id,
                                    'quantity' => 1,
                                    'unit_price' => number_format($taxAmt, 2, '.', ''),
                                    'amount' => number_format($taxAmt, 2, '.', ''),
                                ]);
                            }
                        }
                    }
                }
            }

            return [
                'reservation' => $reservation,
                'extra_reservation_ids' => $extraReservationIds,
            ];
        });

        if (isset($txResult['error_avail'])) {
            $avail = $txResult['error_avail'];
            $msg = $avail === 0
                ? "No available {$roomType->name} room for the selected dates ({$validated['arrival_date']} to {$validated['departure_date']}). See suggested options below."
                : "Only {$avail} {$roomType->name} room(s) available for the selected dates.";

            return response()->json(['message' => $msg], 422);
        }

        $reservation = $txResult['reservation'];
        $extraReservationIds = $txResult['extra_reservation_ids'] ?? [];

        // Optional refundable caution fee
        $cautionFee = (float) ($hotel->caution_fee_amount ?? 0);
        if ($cautionFee > 0 && $request->boolean('include_caution_fee', true)) {
            $cautionFormatted = number_format($cautionFee, 2, '.', '');
            $reservation->update([
                'caution_fee_amount' => $cautionFormatted,
                'refund_bank_name' => $validated['refund_bank_name'] ?? null,
                'refund_account_number' => $validated['refund_account_number'] ?? null,
                'refund_account_name' => $validated['refund_account_name'] ?? null,
            ]);

            if ($reservation->folio) {
                FolioItem::create([
                    'folio_id' => $reservation->folio->id,
                    'description' => 'Refundable Caution Fee',
                    'source_type' => FolioItemSourceEnum::Misc->value,
                    'source_reference_type' => Reservation::class,
                    'source_reference_id' => $reservation->id,
                    'quantity' => 1,
                    'unit_price' => $cautionFormatted,
                    'amount' => $cautionFormatted,
                ]);
            }
        }

        $folio = $reservation->folio->fresh();

        // Optional Promo Code discount
        $appliedPromoModel = null;
        if (! empty($validated['promo_code'])) {
            $promo = \App\Models\PromoCode::withoutGlobalScopes()
                ->where('hotel_id', $hotel->id)
                ->whereRaw('UPPER(code) = ?', [strtoupper(trim($validated['promo_code']))])
                ->first();

            if ($promo && $promo->isValidForAmount((float) $folio->balance(), $roomType->id)) {
                $discountAmt = $promo->calculateDiscount((float) $folio->balance(), $roomType->id);
                if ($discountAmt > 0) {
                    (new \App\Actions\Billing\ApplyFolioDiscountAction())->execute(
                        $folio,
                        (string) $discountAmt,
                        "Promo Code {$promo->code}"
                    );
                    $promo->increment('used_count');
                    $appliedPromoModel = $promo;
                    $folio = $folio->fresh();
                }
            }
        }

        $totalDue = (float) $folio->balance();
        $slipUrl = URL::temporarySignedRoute(
            'public.bookings.slip',
            now()->addDays(30),
            ['reservation' => $reservation->id]
        );

        // Helper to roll back primary + any multi-room child reservations if payment gateway initialization fails
        $rollbackFailedOnlineBooking = function () use ($reservation, $extraReservationIds, $folio, $appliedPromoModel) {
            DB::transaction(function () use ($reservation, $extraReservationIds, $folio, $appliedPromoModel) {
                $allReservationIds = array_values(array_unique(array_merge([$reservation->id], $extraReservationIds)));

                if ($appliedPromoModel && $appliedPromoModel->used_count > 0) {
                    $appliedPromoModel->decrement('used_count');
                }
                if ($folio) {
                    FolioItem::where('folio_id', $folio->id)->delete();
                    $folio->forceDelete();
                }
                \App\Models\ReservationStatusHistory::whereIn('reservation_id', $allReservationIds)->delete();
                Reservation::withoutGlobalScopes()->whereIn('id', $allReservationIds)->forceDelete();
            });
        };

        // Helper to queue booking confirmation email only once booking is validly placed / initialized
        $queueConfirmationEmail = function () use ($validated, $hotel, $reservation, $totalDue, $roomCount, $slipUrl): bool {
            if (empty($validated['guest_email'])) {
                return false;
            }

            try {
                $mailerName = \App\Support\HotelMailer::resolveMailer('reservations');
                $pendingMail = Mail::mailer($mailerName)->to($validated['guest_email']);

                $branchBcc = \App\Support\HotelMailer::branchBcc('reservations', $hotel, $validated['guest_email']);
                if ($branchBcc) {
                    $pendingMail->bcc($branchBcc);
                }

                $pendingMail->queue(
                    new \App\Mail\BookingConfirmationMail(
                        $hotel,
                        $reservation->fresh(['guest', 'roomType', 'folio']),
                        $totalDue,
                        $roomCount,
                        $slipUrl
                    )
                );

                return true;
            } catch (Throwable $e) {
                Log::warning('Booking confirmation email failed: ' . $e->getMessage());

                return false;
            }
        };

        // Online Gateway Checkout (Paystack / Flutterwave) — if gateway init fails, do NOT place the reservation!
        if ($paymentOption === 'paystack') {
            try {
                $ref = sprintf('PSK-%d-FOL%d-%s', $hotel->id, $folio->id, strtoupper(Str::random(8)));
                $init = $paystack->initialize($hotel, [
                    'email' => $validated['guest_email'],
                    'amount' => number_format($totalDue, 2, '.', ''),
                    'reference' => $ref,
                    'folio_id' => $folio->id,
                    'folio_number' => $folio->folio_number,
                    'callback_url' => route('storefront.branch', $hotel->slug) . '?booked=' . $reservation->reservation_number,
                ]);

                if (empty($init['authorization_url'])) {
                    throw new \RuntimeException('Paystack did not return a valid checkout URL.');
                }

                // Do NOT send confirmation email yet — PaymentGatewayController queues it once payment is verified & settled.
                return response()->json([
                    'status' => 'payment_required',
                    'reservation_number' => $reservation->reservation_number,
                    'folio_number' => $folio->folio_number,
                    'total_due' => $totalDue,
                    'authorization_url' => $init['authorization_url'],
                    'reference' => $init['reference'],
                ]);
            } catch (Throwable $e) {
                Log::error('Online booking Paystack initialization failed; rolling back reservation.', [
                    'hotel_id' => $hotel->id,
                    'reservation_number' => $reservation->reservation_number,
                    'error' => $e->getMessage(),
                ]);

                $rollbackFailedOnlineBooking();
                $logFailedOnlinePayment('Paystack', $e->getMessage(), $totalDue);

                return response()->json([
                    'status' => 'booking_failed',
                    'message' => 'Booking failed: Could not initialize Paystack payment (' . $e->getMessage() . '). Your reservation was not placed. Please try again or choose another payment method.',
                ], 422);
            }
        }

        if ($paymentOption === 'flutterwave') {
            try {
                $ref = sprintf('FLW-%d-FOL%d-%s', $hotel->id, $folio->id, strtoupper(Str::random(8)));
                $init = $flutterwave->initialize($hotel, [
                    'email' => $validated['guest_email'],
                    'amount' => number_format($totalDue, 2, '.', ''),
                    'reference' => $ref,
                    'folio_id' => $folio->id,
                    'folio_number' => $folio->folio_number,
                    'customer_name' => "{$validated['guest_first_name']} {$validated['guest_last_name']}",
                    'callback_url' => route('storefront.branch', $hotel->slug) . '?booked=' . $reservation->reservation_number,
                ]);

                if (empty($init['authorization_url'])) {
                    throw new \RuntimeException('Flutterwave did not return a valid checkout URL.');
                }

                // Do NOT send confirmation email yet — PaymentGatewayController queues it once payment is verified & settled.
                return response()->json([
                    'status' => 'payment_required',
                    'reservation_number' => $reservation->reservation_number,
                    'folio_number' => $folio->folio_number,
                    'total_due' => $totalDue,
                    'authorization_url' => $init['authorization_url'],
                    'reference' => $init['reference'],
                ]);
            } catch (Throwable $e) {
                Log::error('Online booking Flutterwave initialization failed; rolling back reservation.', [
                    'hotel_id' => $hotel->id,
                    'reservation_number' => $reservation->reservation_number,
                    'error' => $e->getMessage(),
                ]);

                $rollbackFailedOnlineBooking();
                $logFailedOnlinePayment('Flutterwave', $e->getMessage(), $totalDue);

                return response()->json([
                    'status' => 'booking_failed',
                    'message' => 'Booking failed: Could not initialize Flutterwave payment (' . $e->getMessage() . '). Your reservation was not placed. Please try again or choose another payment method.',
                ], 422);
            }
        }

        // Pay at Hotel — queue confirmation email & dispatch confirmation SMS if enabled
        $emailSent = $queueConfirmationEmail();

        if ($hotel->hasFeature(HotelFeatureEnum::SmsNotifications)) {
            $sms->send(
                $hotel,
                $validated['guest_phone'],
                "Dear {$validated['guest_first_name']}, your booking {$reservation->reservation_number} at {$hotel->name} ({$roomType->name}, {$validated['arrival_date']} to {$validated['departure_date']}) is received! Total due: NGN " . number_format($totalDue, 2) . "."
            );
        }

        return response()->json([
            'status' => 'confirmed_pay_at_hotel',
            'reservation_number' => $reservation->reservation_number,
            'folio_number' => $folio->folio_number,
            'total_due' => $totalDue,
            'slip_url' => $slipUrl,
            'email_sent' => $emailSent,
            'guest_email' => $validated['guest_email'],
            'message' => "Reservation {$reservation->reservation_number} created! Please present this reference at reception.",
        ]);
    }

    public function downloadBookingSlip(Request $request, int $reservation)
    {
        $res = Reservation::withoutGlobalScopes()
            ->with(['hotel', 'guest', 'roomType', 'folio.activeItems', 'folio.payments'])
            ->findOrFail($reservation);

        $pdf = Pdf::loadView('pdf.booking-slip', [
            'hotel' => $res->hotel,
            'reservation' => $res,
            'folio' => $res->folio,
        ]);

        return $pdf->download("Booking-Slip-{$res->reservation_number}.pdf");
    }

    public function lookupReservation(Request $request, Hotel $hotel)
    {
        $validated = $request->validate([
            'reservation_number' => ['required', 'string'],
            'contact' => ['required', 'string'],
        ]);

        $contact = strtolower(trim($validated['contact']));

        $reservation = Reservation::withoutGlobalScopes()
            ->where('hotel_id', $hotel->id)
            ->where('reservation_number', trim($validated['reservation_number']))
            ->with(['guest', 'room', 'roomType', 'folio.activeItems', 'folio.payments', 'folio.invoices'])
            ->first();

        if (! $reservation || ! $reservation->guest) {
            return response()->json(['message' => 'No matching reservation found.'], 404);
        }

        $guestEmail = strtolower((string) $reservation->guest->email);
        $guestPhone = preg_replace('/[^0-9]/', '', (string) $reservation->guest->phone);
        $contactDigits = preg_replace('/[^0-9]/', '', $contact);

        $matches = ($guestEmail !== '' && $guestEmail === $contact)
            || ($contactDigits !== '' && str_ends_with($guestPhone, substr($contactDigits, -10)));

        if (! $matches) {
            return response()->json(['message' => 'Contact email or phone does not match this reservation.'], 404);
        }

        $folio = $reservation->folio;
        $latestInvoice = $folio?->invoices?->sortByDesc('id')->first();

        return response()->json([
            'reservation' => [
                'reservation_number' => $reservation->reservation_number,
                'status' => $reservation->status->value,
                'room_type' => $reservation->roomType?->name,
                'room_number' => $reservation->room?->room_number,
                'arrival_date' => Carbon::parse($reservation->arrival_date)->format('d/m/Y'),
                'departure_date' => Carbon::parse($reservation->departure_date)->format('d/m/Y'),
                'guest_name' => $reservation->guest->full_name,
                'caution_fee_amount' => (float) ($reservation->caution_fee_amount ?? 0),
                'folio' => $folio ? [
                    'folio_number' => $folio->folio_number,
                    'total_charges' => (float) $folio->totalCharges(),
                    'total_payments' => (float) $folio->totalPayments(),
                    'balance' => (float) $folio->balance(),
                    'items' => $folio->activeItems->map(fn ($i) => [
                        'description' => $i->description,
                        'quantity' => $i->quantity,
                        'amount' => (float) $i->amount,
                    ]),
                ] : null,
                'invoice_pdf_url' => $latestInvoice
                    ? URL::temporarySignedRoute('public.invoices.pdf', now()->addHours(2), ['invoice' => $latestInvoice->id])
                    : null,
            ],
        ]);
    }

    public function lookupReceipts(Request $request, Hotel $hotel)
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $email = strtolower(trim($validated['email']));

        $invoices = Invoice::withoutGlobalScopes()
            ->where('hotel_id', $hotel->id)
            ->whereHas('folio.guest', fn ($q) => $q->withoutGlobalScopes()->whereRaw('LOWER(email) = ?', [$email]))
            ->with(['folio.reservation.roomType'])
            ->latest('issued_at')
            ->limit(20)
            ->get()
            ->map(fn (Invoice $inv) => [
                'invoice_number' => $inv->invoice_number,
                'issued_at' => optional($inv->issued_at)->format('d/m/Y H:i'),
                'room_type' => $inv->folio?->reservation?->roomType?->name ?? 'Hotel Stay',
                'total' => (float) $inv->total,
                'balance' => (float) $inv->balance,
                'pdf_url' => URL::temporarySignedRoute('public.invoices.pdf', now()->addHours(2), ['invoice' => $inv->id]),
            ]);

        return response()->json(['receipts' => $invoices]);
    }

    public function downloadPublicInvoice(Request $request, Invoice $invoice)
    {
        $invoice->load([
            'hotel',
            'folio' => fn ($q) => $q->withoutGlobalScopes()->with(['guest', 'reservation.room', 'reservation.roomType', 'activeItems', 'payments']),
        ]);

        $pdf = Pdf::loadView('pdf.invoice', ['invoice' => $invoice])->setPaper('a4');

        return $pdf->download("Receipt-{$invoice->invoice_number}.pdf");
    }

    public function validatePromo(Request $request, Hotel $hotel)
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'amount' => ['required', 'numeric', 'min:0'],
            'room_type_id' => ['nullable', 'integer'],
        ]);

        $roomTypeId = isset($validated['room_type_id']) ? (int) $validated['room_type_id'] : null;

        $promo = \App\Models\PromoCode::withoutGlobalScopes()
            ->with('roomType:id,name')
            ->where('hotel_id', $hotel->id)
            ->whereRaw('UPPER(code) = ?', [strtoupper(trim($validated['code']))])
            ->first();

        if (! $promo) {
            return response()->json([
                'valid' => false,
                'message' => 'Invalid, expired, or ineligible promo code.',
            ], 422);
        }

        if (! $promo->isValidForRoomType($roomTypeId)) {
            $targetRoomName = $promo->roomType?->name ?? 'a specific room type';
            return response()->json([
                'valid' => false,
                'message' => "Promo code '{$promo->code}' is only valid for {$targetRoomName}.",
            ], 422);
        }

        if (! $promo->isValidForAmount((float) $validated['amount'], $roomTypeId)) {
            return response()->json([
                'valid' => false,
                'message' => 'Invalid, expired, or ineligible promo code.',
            ], 422);
        }

        $discount = $promo->calculateDiscount((float) $validated['amount'], $roomTypeId);

        return response()->json([
            'valid' => true,
            'code' => $promo->code,
            'room_type_id' => $promo->room_type_id,
            'room_type_name' => $promo->roomType?->name,
            'discount_type' => $promo->discount_type,
            'discount_value' => (float) $promo->discount_value,
            'discount_amount' => $discount,
        ]);
    }
}

