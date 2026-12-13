<?php

namespace App\Http\Controllers;

use App\Enums\ReservationStatusEnum;
use App\Enums\RoomStatusEnum;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Log;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\StockItem;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index()
    {
        $today = Carbon::today()->toDateString();

        $totalRooms = Room::count();
        $occupiedRooms = Room::where('status', RoomStatusEnum::Occupied->value)->count();
        $availableRooms = Room::where('status', RoomStatusEnum::Available->value)->count();
        $dirtyRooms = Room::where('status', RoomStatusEnum::Dirty->value)->count();
        $maintenanceRooms = Room::where('status', RoomStatusEnum::Maintenance->value)->count();

        $occupancyRate = $totalRooms > 0 ? round(($occupiedRooms / $totalRooms) * 100, 1) : 0;

        $activeReservations = Reservation::where('status', ReservationStatusEnum::CheckedIn->value)->count();
        $confirmedBookings = Reservation::where('status', ReservationStatusEnum::Confirmed->value)->count();
        $todayArrivals = Reservation::whereDate('arrival_date', $today)->count();
        $todayDepartures = Reservation::whereDate('departure_date', $today)->count();

        $totalGuests = Guest::count();
        $activeHotelId = auth()->user()?->current_hotel_id;
        $totalStaff = $activeHotelId
            ? User::where('current_hotel_id', $activeHotelId)->count()
            : User::count();

        $lowStockCount = StockItem::whereColumn('current_quantity', '<=', 'reorder_level')->count();
        $lowStockItems = StockItem::whereColumn('current_quantity', '<=', 'reorder_level')
            ->with('category')
            ->limit(5)
            ->get();

        $recentLogs = Log::with('user')->latest()->limit(6)->get();
        $recentReservations = Reservation::with(['guest', 'room', 'roomType'])->latest()->limit(5)->get();

        $todayCarbon = Carbon::today('Africa/Lagos');
        $overdueCheckouts = Reservation::overdueCheckout()
            ->with(['guest', 'room', 'roomType'])
            ->orderBy('departure_date')
            ->get()
            ->map(function (Reservation $res) use ($todayCarbon) {
                $depDate = Carbon::parse($res->departure_date)->startOfDay();
                $daysOverdue = max(0, (int) $depDate->diffInDays($todayCarbon, false));

                return [
                    'id' => $res->id,
                    'reservation_number' => $res->reservation_number,
                    'guest_name' => $res->guest?->full_name ?? 'Guest',
                    'room_number' => $res->room?->room_number ?? 'Unassigned',
                    'room_type' => $res->roomType?->name ?? '',
                    'departure_date' => $depDate->toDateString(),
                    'days_overdue' => $daysOverdue,
                ];
            })
            ->values();

        $todayArrivalsList = Reservation::with(['guest', 'room', 'roomType', 'folio.activeItems', 'folio.payments'])
            ->whereIn('status', [
                ReservationStatusEnum::Tentative->value,
                ReservationStatusEnum::Confirmed->value,
            ])
            ->whereDate('arrival_date', '<=', $today)
            ->whereDate('departure_date', '>', $today)
            ->orderBy('arrival_date')
            ->limit(12)
            ->get()
            ->map(function (Reservation $res) {
                $balance = $res->folio ? (float) $res->folio->balance() : 0.0;

                return [
                    'id' => $res->id,
                    'reservation_number' => $res->reservation_number,
                    'guest_name' => $res->guest?->full_name ?? 'Guest',
                    'guest_phone' => $res->guest?->phone ?? '',
                    'room_number' => $res->room?->room_number ?? 'Unassigned',
                    'room_status' => $res->room?->status?->value ?? null,
                    'room_type' => $res->roomType?->name ?? '',
                    'source' => $res->source?->value ?? 'walk_in',
                    'status' => $res->status->value,
                    'balance' => $balance,
                    'is_paid' => $res->folio ? $balance <= 0.01 : false,
                    'has_id' => ! empty($res->guest?->id_number),
                ];
            })
            ->values();

        $nowLagos = Carbon::now('Africa/Lagos');
        $todayLagosStr = $nowLagos->toDateString();
        $dueOutList = Reservation::with(['guest', 'room', 'roomType', 'folio.activeItems', 'folio.payments'])
            ->where('status', ReservationStatusEnum::CheckedIn->value)
            ->whereDate('departure_date', '<=', $todayLagosStr)
            ->orderBy('departure_date')
            ->limit(12)
            ->get()
            ->map(function (Reservation $res) use ($nowLagos, $todayCarbon) {
                $depDate = Carbon::parse($res->departure_date)->startOfDay();
                $balance = $res->folio ? (float) $res->folio->balance() : 0.0;
                $isOverdue = $res->isOverdueCheckout($nowLagos);

                return [
                    'id' => $res->id,
                    'reservation_number' => $res->reservation_number,
                    'guest_name' => $res->guest?->full_name ?? 'Guest',
                    'guest_phone' => $res->guest?->phone ?? '',
                    'room_number' => $res->room?->room_number ?? 'Unassigned',
                    'room_type' => $res->roomType?->name ?? '',
                    'departure_date' => $depDate->toDateString(),
                    'is_overdue' => $isOverdue,
                    'days_overdue' => max(0, (int) $depDate->diffInDays($todayCarbon, false)),
                    'balance' => $balance,
                    'is_paid' => $res->folio ? $balance <= 0.01 : false,
                ];
            })
            ->values();

        return inertia('Auth/Dashboard', [
            'metrics' => [
                'totalRooms' => $totalRooms,
                'occupiedRooms' => $occupiedRooms,
                'availableRooms' => $availableRooms,
                'dirtyRooms' => $dirtyRooms,
                'maintenanceRooms' => $maintenanceRooms,
                'occupancyRate' => $occupancyRate,
                'activeReservations' => $activeReservations,
                'confirmedBookings' => $confirmedBookings,
                'todayArrivals' => $todayArrivals,
                'todayDepartures' => $todayDepartures,
                'totalGuests' => $totalGuests,
                'totalStaff' => $totalStaff,
                'lowStockCount' => $lowStockCount,
                'overdueCheckoutsCount' => $overdueCheckouts->count(),
                'dueOutCount' => $dueOutList->count(),
            ],
            'lowStockItems' => $lowStockItems,
            'overdueCheckouts' => $overdueCheckouts,
            'todayArrivalsList' => $todayArrivalsList,
            'dueOutList' => $dueOutList,
            'recentLogs' => $recentLogs,
            'recentReservations' => $recentReservations,
        ]);
    }
}
