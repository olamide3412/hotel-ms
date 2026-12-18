<?php

namespace App\Http\Controllers\FrontDesk;

use App\Actions\Billing\RecordRefundAction;
use App\Actions\Booking\CheckInGuestAction;
use App\Actions\Booking\CheckOutGuestAction;
use App\Actions\Booking\CreateReservationAction;
use App\Actions\Booking\EarlyCheckoutAction;
use App\Actions\Booking\ExtendStayAction;
use App\Actions\Booking\MoveRoomAction;
use App\Enums\FolioStatusEnum;
use App\Enums\GuestIdTypeEnum;
use App\Enums\HotelFeatureEnum;
use App\Enums\PaymentMethodEnum;
use App\Enums\ReservationSourceEnum;
use App\Enums\ReservationStatusEnum;
use App\Enums\RoomStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\ReservationStatusHistory;
use App\Models\Room;
use App\Models\RoomType;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ReservationController extends Controller
{
    public function index(Request $request)
    {
        $query = Reservation::with(['guest', 'room', 'roomType']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('reservation_number', 'like', "%{$search}%")
                  ->orWhereHas('guest', function ($g) use ($search) {
                      $g->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                  })
                  ->orWhereHas('room', function ($r) use ($search) {
                      $r->where('room_number', 'like', "%{$search}%");
                  });
            });
        }

        $nowLagos = Carbon::now('Africa/Lagos');
        $todayLagos = $nowLagos->toDateString();

        if ($request->filled('checkout_filter')) {
            $cf = $request->checkout_filter;
            if ($cf === 'overdue') {
                $query->overdueCheckout($nowLagos);
            } elseif ($cf === 'due_today') {
                $query->where('status', ReservationStatusEnum::CheckedIn->value)
                      ->whereDate('departure_date', $todayLagos);
            } elseif ($cf === 'due_or_overdue') {
                $query->where('status', ReservationStatusEnum::CheckedIn->value)
                      ->whereDate('departure_date', '<=', $todayLagos);
            }
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('date')) {
            $date = $request->date;
            $query->where('arrival_date', '<=', $date)
                  ->where('departure_date', '>=', $date);
        }

        $reservations = $query->latest()->paginate(15)->withQueryString();
        $reservations->getCollection()->transform(function (Reservation $res) use ($nowLagos, $todayLagos) {
            $isOverdue = $res->isOverdueCheckout($nowLagos);
            $depStr = $res->departure_date ? Carbon::parse($res->departure_date)->toDateString() : null;
            $res->setAttribute('is_overdue_checkout', $isOverdue);
            $res->setAttribute(
                'is_due_out_today',
                ! $isOverdue && $res->status === ReservationStatusEnum::CheckedIn && $depStr === $todayLagos
            );

            return $res;
        });

        $stats = [
            'total' => Reservation::count(),
            'checked_in' => Reservation::where('status', ReservationStatusEnum::CheckedIn->value)->count(),
            'confirmed' => Reservation::where('status', ReservationStatusEnum::Confirmed->value)->count(),
            'today_arrivals' => Reservation::whereDate('arrival_date', $todayLagos)->count(),
            'today_departures' => Reservation::whereDate('departure_date', $todayLagos)->count(),
            'due_today' => Reservation::where('status', ReservationStatusEnum::CheckedIn->value)
                ->whereDate('departure_date', $todayLagos)
                ->count(),
            'overdue_checkouts' => Reservation::overdueCheckout($nowLagos)->count(),
            'due_or_overdue' => Reservation::where('status', ReservationStatusEnum::CheckedIn->value)
                ->whereDate('departure_date', '<=', $todayLagos)
                ->count(),
        ];

        return Inertia::render('FrontDesk/Reservations/Index', [
            'reservations' => $reservations,
            'filters' => $request->only(['search', 'status', 'date', 'checkout_filter']),
            'stats' => $stats,
            'statuses' => array_map(fn($s) => $s->value, ReservationStatusEnum::cases()),
        ]);
    }

    public function create(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $roomTypes = RoomType::where('is_active', true)->with(['rooms' => function ($q) {
            $q->where('status', RoomStatusEnum::Available->value);
        }])->get();

        $availableRooms = Room::where('status', RoomStatusEnum::Available->value)
            ->with('roomType')
            ->orderBy('room_number')
            ->get();

        $hotel = auth()->user()?->currentHotel ?: Hotel::first();
        $frontDeskPaymentMethods = [
            ['value' => PaymentMethodEnum::Cash->value, 'label' => PaymentMethodEnum::Cash->label()],
            ['value' => PaymentMethodEnum::CardTerminal->value, 'label' => PaymentMethodEnum::CardTerminal->label()],
            ['value' => PaymentMethodEnum::BankTransfer->value, 'label' => PaymentMethodEnum::BankTransfer->label()],
        ];

        $inHotelSources = array_values(array_map(
            fn (ReservationSourceEnum $s) => $s->value,
            array_filter(ReservationSourceEnum::cases(), fn (ReservationSourceEnum $s) => $s !== ReservationSourceEnum::Online)
        ));

        return Inertia::render('FrontDesk/Reservations/Create', [
            'roomTypes' => $roomTypes,
            'availableRooms' => $availableRooms,
            'sources' => $inHotelSources,
            'idTypes' => array_map(fn($t) => $t->value, GuestIdTypeEnum::cases()),
            'paymentMethods' => $frontDeskPaymentMethods,
            'requireDeposit' => (bool) ($hotel?->hasFeature(HotelFeatureEnum::RequireFrontDeskDeposit) ?? false),
            'defaultArrival' => Carbon::today()->format('Y-m-d'),
            'defaultDeparture' => Carbon::tomorrow()->format('Y-m-d'),
        ]);
    }

    public function store(Request $request, CreateReservationAction $createAction, CheckInGuestAction $checkInAction)
    {
        $rateApplied = $request->input('rate_applied');
        if ($rateApplied === null && $request->has('rate_applied_kobo')) {
            $rateApplied = bcdiv((string) $request->input('rate_applied_kobo'), '100', 2);
        }
        if ($rateApplied !== null) {
            $request->merge(['rate_applied' => $rateApplied]);
        }

        $depositRequired = $request->input('deposit_required');
        if ($depositRequired === null && $request->has('deposit_required_kobo')) {
            $depositRequired = bcdiv((string) $request->input('deposit_required_kobo'), '100', 2);
        }
        if ($depositRequired !== null) {
            $request->merge(['deposit_required' => $depositRequired]);
        }

        $validated = $request->validate([
            'guest_id' => ['nullable', 'exists:guests,id'],
            'guest_first_name' => ['required_without:guest_id', 'nullable', 'string', 'max:100'],
            'guest_last_name' => ['required_without:guest_id', 'nullable', 'string', 'max:100'],
            'guest_phone' => ['required_without:guest_id', 'nullable', 'string', 'max:30'],
            'guest_email' => ['nullable', 'email', 'max:100'],
            'guest_id_type' => ['nullable', 'string'],
            'guest_id_number' => ['nullable', 'string', 'max:50'],
            'guest_address' => ['nullable', 'string', 'max:255'],
            'room_type_id' => ['required', 'exists:room_types,id'],
            'room_id' => ['nullable', 'exists:rooms,id'],
            'arrival_date' => ['required', 'date'],
            'departure_date' => ['required', 'date', 'after:arrival_date'],
            'adults' => ['nullable', 'integer', 'min:1'],
            'children' => ['nullable', 'integer', 'min:0'],
            'rate_applied' => ['nullable', 'numeric', 'min:0'],
            'deposit_required' => ['nullable', 'numeric', 'min:0'],
            'deposit_paid' => ['nullable', 'numeric', 'min:0'],
            'payment_method' => ['nullable', 'string', 'in:cash,card_terminal,bank_transfer'],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'payments' => ['nullable', 'array', 'max:5'],
            'payments.*.method' => ['required_with:payments', 'string', 'in:cash,card_terminal,bank_transfer'],
            'payments.*.amount' => ['required_with:payments', 'numeric', 'min:0'],
            'payments.*.reference' => ['nullable', 'string', 'max:100'],
            'payments.*.bank_name' => ['nullable', 'string', 'max:100'],
            'source' => ['nullable', 'string', 'in:walk_in,phone,agent'],
            'special_requests' => ['nullable', 'string'],
            'check_in_now' => ['nullable', 'boolean'],
        ]);

        $hotel = auth()->user()?->currentHotel ?: Hotel::first();
        $requireDeposit = (bool) ($hotel?->hasFeature(HotelFeatureEnum::RequireFrontDeskDeposit) ?? false);

        // Normalize payment(s): supports split payments array OR legacy single-payment fields
        $rawPayments = is_array($validated['payments'] ?? null) ? $validated['payments'] : [];
        $normalizedPayments = array_values(array_filter(
            array_map(function ($p) {
                return [
                    'method' => $p['method'] ?? PaymentMethodEnum::Cash->value,
                    'amount' => round((float) ($p['amount'] ?? 0), 2),
                    'reference' => isset($p['reference']) ? trim((string) $p['reference']) ?: null : null,
                    'bank_name' => isset($p['bank_name']) ? trim((string) $p['bank_name']) ?: null : null,
                ];
            }, $rawPayments),
            fn ($p) => $p['amount'] > 0
        ));

        if (! empty($normalizedPayments)) {
            $depositPaid = round(array_sum(array_column($normalizedPayments, 'amount')), 2);
            $validated['payments'] = $normalizedPayments;
        } else {
            unset($validated['payments']);
            $depositPaid = (float) ($validated['deposit_paid'] ?? $validated['deposit_required'] ?? 0);
        }

        if ($requireDeposit) {
            $roomTypeModel = RoomType::find($validated['room_type_id']);
            $submittedRate = isset($validated['rate_applied']) && $validated['rate_applied'] !== ''
                ? (float) $validated['rate_applied']
                : 0.0;
            $effectiveRate = $submittedRate > 0
                ? $submittedRate
                : (float) ($roomTypeModel?->base_rate ?? 0);
            $nights = max(1, Carbon::parse($validated['arrival_date'])->diffInDays(Carbon::parse($validated['departure_date'])));
            $expectedStayCost = round($effectiveRate * $nights, 2);

            if ($depositPaid + 0.001 < $expectedStayCost) {
                return back()->withErrors([
                    'deposit_paid' => 'Deposit payment of at least ₦' . number_format($expectedStayCost, 2) . ' (calculated stay cost) is required before saving this reservation.',
                ])->withInput();
            }

            if (empty($normalizedPayments) && empty($validated['payment_method'])) {
                return back()->withErrors([
                    'payment_method' => 'Please select a payment method for the collected deposit.',
                ])->withInput();
            }
        }

        if ($depositPaid > 0) {
            $validated['deposit_paid'] = number_format($depositPaid, 2, '.', '');
            $validated['deposit_required'] = number_format($depositPaid, 2, '.', '');
            if (empty($normalizedPayments)) {
                $validated['payment_method'] = $validated['payment_method'] ?: PaymentMethodEnum::Cash->value;
            }
        }

        $checkInNow = $request->boolean('check_in_now', false);
        if ($checkInNow && empty($validated['room_id'])) {
            return back()->withErrors([
                'room_id' => 'Please assign a specific room to check in immediately.',
            ])->withInput();
        }

        unset($validated['check_in_now']);

        $reservation = DB::transaction(function () use ($createAction, $checkInAction, $validated, $checkInNow) {
            $res = $createAction->execute($validated);

            if ($checkInNow) {
                $checkInAction->execute($res, (int) $validated['room_id'], [
                    'id_type' => $validated['guest_id_type'] ?? null,
                    'id_number' => $validated['guest_id_number'] ?? null,
                ]);
                $res->refresh()->load('room');
            }

            return $res;
        });

        $msg = $checkInNow
            ? "Reservation {$reservation->reservation_number} created and guest checked in to Room #{$reservation->room?->room_number}."
            : "Reservation {$reservation->reservation_number} created successfully.";

        return redirect()->route('frontdesk.reservations.show', $reservation->id)
            ->with('message', $msg);
    }

    public function show(Reservation $reservation)
    {
        $reservation->load([
            'guest',
            'room',
            'roomType',
            'creator',
            'statusHistory.user',
            'folio.activeItems',
            'folio.payments',
        ]);

        if (!$reservation->folio) {
            $month = Carbon::now()->format('Ym');
            $folioCount = \App\Models\Folio::where('hotel_id', $reservation->hotel_id)
                ->whereYear('created_at', Carbon::now()->year)
                ->whereMonth('created_at', Carbon::now()->month)
                ->count() + 1;
            $folio = \App\Models\Folio::create([
                'hotel_id' => $reservation->hotel_id,
                'reservation_id' => $reservation->id,
                'guest_id' => $reservation->guest_id,
                'folio_number' => sprintf("FOL-%s-%04d", $month, $folioCount),
                'status' => \App\Enums\FolioStatusEnum::Open->value,
                'opened_at' => $reservation->created_at ?: Carbon::now(),
                'notes' => "Folio for reservation #{$reservation->reservation_number}",
            ]);

            $postChargeAction = new \App\Actions\Billing\PostFolioChargeAction();
            $nights = $reservation->nights_count;
            $postChargeAction->execute($folio, [
                'description' => "Room Charge - {$reservation->roomType->name} ({$nights} " . \Illuminate\Support\Str::plural('night', $nights) . ")",
                'source_type' => \App\Enums\FolioItemSourceEnum::RoomCharge,
                'source_reference_type' => \App\Models\Reservation::class,
                'source_reference_id' => $reservation->id,
                'quantity' => $nights,
                'unit_price' => $reservation->rate_applied,
            ], applyTaxes: true);

            $reservation->load(['folio.activeItems', 'folio.payments']);
        }

        // Fetch available rooms of same room type for quick room assignment
        $availableRooms = Room::where('room_type_id', $reservation->room_type_id)
            ->where(function ($q) use ($reservation) {
                $q->where('status', RoomStatusEnum::Available->value)
                  ->orWhere('id', $reservation->room_id);
            })
            ->get();

        // Build full room-move candidate list with exact date-clash diagnostics for Front Desk
        $arrivalStr = Carbon::parse($reservation->arrival_date)->toDateString();
        $departureStr = Carbon::parse($reservation->departure_date)->toDateString();
        $todayStr = Carbon::today()->toDateString();
        $windowStart = ($reservation->status === ReservationStatusEnum::CheckedIn && $todayStr > $arrivalStr && $todayStr < $departureStr)
            ? $todayStr
            : $arrivalStr;

        $overlappingByRoom = Reservation::withoutGlobalScopes()
            ->with('guest:id,first_name,last_name')
            ->where('hotel_id', $reservation->hotel_id)
            ->where('id', '!=', $reservation->id)
            ->whereNotNull('room_id')
            ->occupyingInventory()
            ->where('arrival_date', '<', $departureStr)
            ->where('departure_date', '>', $windowStart)
            ->orderBy('arrival_date')
            ->get()
            ->groupBy('room_id');

        $moveCandidates = Room::with('roomType:id,name,base_rate')
            ->where('id', '!=', $reservation->room_id)
            ->whereNotIn('status', [RoomStatusEnum::Maintenance->value, RoomStatusEnum::OutOfService->value])
            ->orderByRaw('CASE WHEN room_type_id = ? THEN 0 ELSE 1 END, room_number ASC', [$reservation->room_type_id])
            ->get()
            ->map(function (Room $room) use ($overlappingByRoom, $reservation) {
                $clashes = $overlappingByRoom->get($room->id, collect());
                $firstClash = $clashes->first();

                $conflictSummary = null;
                if ($firstClash) {
                    $gName = $firstClash->guest?->full_name ?: 'Another Guest';
                    $cArr = Carbon::parse($firstClash->arrival_date)->toDateString();
                    $cDep = Carbon::parse($firstClash->departure_date)->toDateString();
                    $conflictSummary = "Clashes with {$firstClash->reservation_number} ({$gName}: {$cArr} → {$cDep})";
                } elseif ($reservation->status === ReservationStatusEnum::CheckedIn && $room->status === RoomStatusEnum::Occupied) {
                    $conflictSummary = 'Currently occupied by an in-house guest';
                }

                return [
                    'id' => $room->id,
                    'room_number' => $room->room_number,
                    'floor' => $room->floor,
                    'status' => $room->status->value,
                    'room_type_id' => $room->room_type_id,
                    'room_type_name' => $room->roomType?->name ?? 'Room',
                    'base_rate' => (float) ($room->roomType?->base_rate ?? 0),
                    'is_same_type' => (int) $room->room_type_id === (int) $reservation->room_type_id,
                    'is_free_for_stay' => $conflictSummary === null,
                    'conflict_summary' => $conflictSummary,
                ];
            })
            ->values();

        $folioBalance = $reservation->folio ? (float) $reservation->folio->balance() : 0.0;
        $folioTotalCharges = $reservation->folio ? (float) $reservation->folio->totalCharges() : 0.0;
        $folioTotalPayments = $reservation->folio ? (float) $reservation->folio->totalPayments() : 0.0;

        $todayLagos = Carbon::today('Africa/Lagos');
        $departureDay = Carbon::parse($reservation->departure_date)->startOfDay();
        $isOverdueCheckout = $reservation->status === ReservationStatusEnum::CheckedIn && $todayLagos->gt($departureDay);
        $overdueDays = $isOverdueCheckout ? (int) $departureDay->diffInDays($todayLagos) : 0;
        $checkOutTimeRaw = substr((string) ($reservation->hotel?->check_out_time ?: '12:00'), 0, 5);
        try {
            $checkOutTimeLabel = Carbon::createFromFormat('H:i', $checkOutTimeRaw)->format('g:i A');
        } catch (\Throwable) {
            $checkOutTimeLabel = '12:00 PM';
        }
        $checkoutDueLabel = $departureDay->format('M j, Y') . " at {$checkOutTimeLabel}";

        return Inertia::render('FrontDesk/Reservations/Show', [
            'reservation' => $reservation,
            'availableRooms' => $availableRooms,
            'moveCandidates' => $moveCandidates,
            'moveWindow' => [
                'from' => $windowStart,
                'to' => $departureStr,
            ],
            'folioSummary' => $reservation->folio ? [
                'folio_id' => $reservation->folio->id,
                'folio_number' => $reservation->folio->folio_number,
                'total_charges' => $folioTotalCharges,
                'total_paid' => $folioTotalPayments,
                'balance' => $folioBalance,
                'is_paid' => $folioBalance <= 0.01,
                'caution_fee_amount' => (float) ($reservation->caution_fee_amount ?? 0),
            ] : null,
            'canCancel' => $reservation->canBeCancelled(),
            'canOverrideUnpaidCheckout' => (bool) (
                auth()->user() && (
                    auth()->user()->isSuperAdmin()
                    || strtolower((string) auth()->user()->role) === 'hotel manager'
                )
            ),
            'isOverdueCheckout' => $isOverdueCheckout,
            'overdueDays' => $overdueDays,
            'checkoutDueLabel' => $checkoutDueLabel,
            'idTypes' => array_map(fn ($e) => [
                'value' => $e->value,
                'label' => match ($e->value) {
                    'nin' => 'National ID (NIN)',
                    'drivers_license' => "Driver's License",
                    'passport' => 'International Passport',
                    'voters_card' => "Voter's Card",
                    default => 'Other Government ID',
                },
            ], \App\Enums\GuestIdTypeEnum::cases()),
        ]);
    }

    public function moveRoom(Request $request, Reservation $reservation, MoveRoomAction $moveAction)
    {
        $validated = $request->validate([
            'new_room_id' => ['required', 'integer', 'exists:rooms,id'],
            'old_room_status' => ['nullable', 'string', 'in:dirty,maintenance,available'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $updated = $moveAction->execute(
            $reservation,
            (int) $validated['new_room_id'],
            $validated['old_room_status'] ?? RoomStatusEnum::Dirty->value,
            $validated['reason']
        );

        return back()->with('message', "Guest moved successfully to Room #{$updated->room->room_number}.");
    }

    public function checkIn(Request $request, Reservation $reservation, CheckInGuestAction $checkInAction)
    {
        $validIdTypes = implode(',', array_map(fn ($e) => $e->value, \App\Enums\GuestIdTypeEnum::cases()));

        $validated = $request->validate([
            'room_id' => ['nullable', 'exists:rooms,id'],
            'id_type' => ['nullable', 'string', "in:{$validIdTypes}"],
            'id_number' => ['nullable', 'string', 'max:100'],
            'allow_unclean_room' => ['nullable', 'boolean'],
        ]);

        $checkInAction->execute($reservation, $validated['room_id'] ?? null, [
            'id_type' => $validated['id_type'] ?? null,
            'id_number' => $validated['id_number'] ?? null,
            'allow_unclean_room' => (bool) ($validated['allow_unclean_room'] ?? false),
        ]);

        return back()->with('message', "Guest checked in successfully to Room {$reservation->room->room_number}.");
    }

    public function checkOut(Request $request, Reservation $reservation, CheckOutGuestAction $checkOutAction)
    {
        $validated = $request->validate([
            'allow_unpaid' => ['nullable', 'boolean'],
            'allow_overdue' => ['nullable', 'boolean'],
            'override_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $checkOutAction->execute($reservation, [
            'allow_unpaid' => (bool) ($validated['allow_unpaid'] ?? false),
            'allow_overdue' => (bool) ($validated['allow_overdue'] ?? false),
            'override_reason' => $validated['override_reason'] ?? null,
        ]);

        return back()->with('message', "Guest checked out. Room is now marked Dirty for housekeeping.");
    }

    public function cancel(Request $request, Reservation $reservation, RecordRefundAction $refundAction)
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $reason = trim((string) ($validated['reason'] ?? ''));

        $result = DB::transaction(function () use ($reservation, $reason, $refundAction) {
            /** @var Reservation $locked */
            $locked = Reservation::with(['room', 'folio.activeItems', 'folio.payments'])
                ->lockForUpdate()
                ->findOrFail($reservation->id);

            if (in_array($locked->status, [ReservationStatusEnum::Cancelled, ReservationStatusEnum::CheckedOut], true)) {
                return [
                    'blocked' => true,
                    'message' => "Reservation {$locked->reservation_number} is already {$locked->status->value}.",
                ];
            }

            if (! $locked->canBeCancelled()) {
                return [
                    'blocked' => true,
                    'message' => 'Cannot cancel a checked-in guest after check-in day has passed. Use Early Checkout or Check Out instead so completed nights remain accounted for.',
                ];
            }

            $fromStatus = $locked->status->value;
            $locked->update([
                'status' => ReservationStatusEnum::Cancelled->value,
                'hold_expires_at' => null,
            ]);

            // Only release a physically occupied room if THIS reservation was the checked-in stay
            if (
                $fromStatus === ReservationStatusEnum::CheckedIn->value
                && $locked->room
                && $locked->room->status === RoomStatusEnum::Occupied
            ) {
                $locked->room->update(['status' => RoomStatusEnum::Available->value]);
            }

            $voidedCount = 0;
            $reversedAmount = 0.0;

            if ($locked->folio) {
                $folio = $locked->folio;
                $voidReason = 'Reservation cancelled' . ($reason !== '' ? ": {$reason}" : '');

                // 1. Void all active folio charges so Billed Revenue, Occupancy & P&L exclude this cancelled stay
                $voidedCount = $folio->activeItems()->update([
                    'is_void' => true,
                    'voided_by' => auth()->id(),
                    'void_reason' => $voidReason,
                    'voided_at' => Carbon::now(),
                ]);

                // 2. Automatically reverse any net payments made so Daily Revenue & Cashier Reports net to ₦0
                $netPaid = round((float) $folio->payments()->sum('amount'), 2);
                if ($netPaid > 0.00) {
                    $latestPositivePayment = $folio->payments()
                        ->where('amount', '>', 0)
                        ->orderByDesc('received_at')
                        ->orderByDesc('id')
                        ->first();

                    $refundMethod = $latestPositivePayment?->method?->value ?? PaymentMethodEnum::BankTransfer->value;

                    $refundAction->execute($folio, [
                        'amount' => number_format($netPaid, 2, '.', ''),
                        'method' => $refundMethod,
                        'reason' => 'Booking cancellation reversal' . ($reason !== '' ? " — {$reason}" : ''),
                        'approved_by' => auth()->id(),
                    ]);

                    $reversedAmount = $netPaid;
                }

                // 3. Close the cancelled folio
                $folio->update([
                    'status' => FolioStatusEnum::Closed->value,
                    'closed_at' => Carbon::now(),
                ]);
            }

            $historyNote = 'Reservation cancelled: ' . ($reason !== '' ? $reason : 'No reason provided');
            if ($reversedAmount > 0) {
                $historyNote .= ' (Reversed ₦' . number_format($reversedAmount, 2) . ' paid; folio charges voided & closed)';
            } elseif ($voidedCount > 0) {
                $historyNote .= ' (Folio charges voided & closed)';
            }

            ReservationStatusHistory::create([
                'reservation_id' => $locked->id,
                'from_status' => $fromStatus,
                'to_status' => ReservationStatusEnum::Cancelled->value,
                'note' => $historyNote,
                'changed_by' => auth()->id(),
            ]);

            if (function_exists('log_new')) {
                $logMsg = "Cancelled reservation {$locked->reservation_number}";
                if ($reversedAmount > 0) {
                    $logMsg .= ' (voided charges & reversed ₦' . number_format($reversedAmount, 2) . ')';
                }
                log_new($logMsg);
            }

            return [
                'blocked' => false,
                'voided_count' => $voidedCount,
                'reversed_amount' => $reversedAmount,
            ];
        });

        if ($result['blocked']) {
            return back()->with('error', $result['message']);
        }

        $msg = "Reservation {$reservation->reservation_number} has been cancelled.";
        if ($result['reversed_amount'] > 0) {
            $msg .= ' Folio charges voided and ₦' . number_format($result['reversed_amount'], 2) . ' payment reversed so it is excluded from revenue.';
        } elseif ($result['voided_count'] > 0) {
            $msg .= ' Folio charges have been voided and excluded from revenue.';
        }

        return back()->with('message', $msg);
    }

    public function extendStay(Request $request, Reservation $reservation, ExtendStayAction $action)
    {
        $validated = $request->validate([
            'new_departure_date' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $action->execute($reservation, $validated['new_departure_date'], $validated['reason'] ?? null);

        return back()->with('success', "Stay extended to {$validated['new_departure_date']} and folio updated.");
    }

    public function earlyCheckout(Request $request, Reservation $reservation, EarlyCheckoutAction $action)
    {
        $validated = $request->validate([
            'new_departure_date' => ['nullable', 'date'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $action->execute($reservation, $validated['new_departure_date'] ?? null, $validated['reason'] ?? null);

        return back()->with('success', 'Early checkout adjustment applied to folio.');
    }

    public function registrationCard(Reservation $reservation)
    {
        $reservation->load(['hotel', 'guest', 'room', 'roomType']);

        if ($reservation->hotel && $reservation->hotel->hasFeature(HotelFeatureEnum::PdfExcelExports)) {
            $pdf = Pdf::loadView('pdf.registration-card', ['reservation' => $reservation])->setPaper('a4');

            return $pdf->download("RegCard-{$reservation->reservation_number}.pdf");
        }

        return response()->view('pdf.registration-card', ['reservation' => $reservation]);
    }

    public function sendConfirmationSms(Reservation $reservation, \App\Services\Notifications\SmsService $sms)
    {
        $reservation->load(['hotel', 'guest', 'roomType']);
        if (! $reservation->guest?->phone) {
            return back()->with('error', 'Guest has no phone number on file.');
        }

        $hotel = $reservation->hotel ?: Hotel::findOrFail($reservation->hotel_id);
        $arrival = Carbon::parse($reservation->arrival_date)->format('d/m/Y');
        $departure = Carbon::parse($reservation->departure_date)->format('d/m/Y');
        $msg = "Dear {$reservation->guest->first_name}, your booking {$reservation->reservation_number} at {$hotel->name} ({$reservation->roomType?->name}, {$arrival} - {$departure}) is confirmed. We look forward to hosting you!";

        $sms->send($hotel, $reservation->guest->phone, $msg);

        return back()->with('success', "Confirmation SMS sent to {$reservation->guest->phone}.");
    }
}
