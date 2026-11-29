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
        $totalStaff = User::count();

        $lowStockCount = StockItem::whereColumn('current_quantity', '<=', 'reorder_level')->count();
        $lowStockItems = StockItem::whereColumn('current_quantity', '<=', 'reorder_level')
            ->with('category')
            ->limit(5)
            ->get();

        $recentLogs = Log::with('user')->latest()->limit(6)->get();
        $recentReservations = Reservation::with(['guest', 'room', 'roomType'])->latest()->limit(5)->get();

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
            ],
            'lowStockItems' => $lowStockItems,
            'recentLogs' => $recentLogs,
            'recentReservations' => $recentReservations,
        ]);
    }
}
