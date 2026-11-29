<?php

namespace App\Http\Controllers\FrontDesk;

use App\Actions\Booking\CheckInGuestAction;
use App\Actions\Booking\CheckOutGuestAction;
use App\Actions\Booking\CreateReservationAction;
use App\Actions\Booking\EarlyCheckoutAction;
use App\Actions\Booking\ExtendStayAction;
use App\Enums\GuestIdTypeEnum;
use App\Enums\HotelFeatureEnum;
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

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('date')) {
            $date = $request->date;
            $query->where('arrival_date', '<=', $date)
                  ->where('departure_date', '>=', $date);
        }

        $reservations = $query->latest()->paginate(15)->withQueryString();

        $stats = [
            'total' => Reservation::count(),
            'checked_in' => Reservation::where('status', ReservationStatusEnum::CheckedIn->value)->count(),
            'confirmed' => Reservation::where('status', ReservationStatusEnum::Confirmed->value)->count(),
            'today_arrivals' => Reservation::whereDate('arrival_date', Carbon::today())->count(),
            'today_departures' => Reservation::whereDate('departure_date', Carbon::today())->count(),
        ];

        return Inertia::render('FrontDesk/Reservations/Index', [
            'reservations' => $reservations,
            'filters' => $request->only(['search', 'status', 'date']),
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

        return Inertia::render('FrontDesk/Reservations/Create', [
            'roomTypes' => $roomTypes,
            'availableRooms' => $availableRooms,
            'sources' => array_map(fn($s) => $s->value, ReservationSourceEnum::cases()),
            'idTypes' => array_map(fn($t) => $t->value, GuestIdTypeEnum::cases()),
            'defaultArrival' => Carbon::today()->format('Y-m-d'),
            'defaultDeparture' => Carbon::tomorrow()->format('Y-m-d'),
        ]);
    }

    public function store(Request $request, CreateReservationAction $createAction)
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
            'source' => ['nullable', 'string'],
            'special_requests' => ['nullable', 'string'],
        ]);

        $reservation = $createAction->execute($validated);

        return redirect()->route('frontdesk.reservations.show', $reservation->id)
            ->with('message', "Reservation {$reservation->reservation_number} created successfully.");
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

        // Fetch available rooms of same room type for quick room assignment or room moves
        $availableRooms = Room::where('room_type_id', $reservation->room_type_id)
            ->where(function ($q) use ($reservation) {
                $q->where('status', RoomStatusEnum::Available->value)
                  ->orWhere('id', $reservation->room_id);
            })
            ->get();

        return Inertia::render('FrontDesk/Reservations/Show', [
            'reservation' => $reservation,
            'availableRooms' => $availableRooms,
        ]);
    }

    public function checkIn(Request $request, Reservation $reservation, CheckInGuestAction $checkInAction)
    {
        $validated = $request->validate([
            'room_id' => ['nullable', 'exists:rooms,id'],
        ]);

        $checkInAction->execute($reservation, $validated['room_id'] ?? null);

        return back()->with('message', "Guest checked in successfully to Room {$reservation->room->room_number}.");
    }

    public function checkOut(Reservation $reservation, CheckOutGuestAction $checkOutAction)
    {
        $checkOutAction->execute($reservation);

        return back()->with('message', "Guest checked out. Room is now marked Dirty for housekeeping.");
    }

    public function cancel(Request $request, Reservation $reservation)
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string'],
        ]);

        $fromStatus = $reservation->status->value;
        $reservation->update(['status' => ReservationStatusEnum::Cancelled->value]);

        // If a room was assigned and reserved, mark it available
        if ($reservation->room && $reservation->room->status === RoomStatusEnum::Occupied) {
            $reservation->room->update(['status' => RoomStatusEnum::Available->value]);
        }

        ReservationStatusHistory::create([
            'reservation_id' => $reservation->id,
            'from_status' => $fromStatus,
            'to_status' => ReservationStatusEnum::Cancelled->value,
            'note' => 'Reservation cancelled: ' . ($validated['reason'] ?? 'No reason provided'),
            'changed_by' => auth()->id(),
        ]);

        if (function_exists('log_new')) {
            log_new("Cancelled reservation {$reservation->reservation_number}");
        }

        return back()->with('message', "Reservation {$reservation->reservation_number} has been cancelled.");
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
