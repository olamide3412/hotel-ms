<?php

namespace App\Http\Controllers\FrontDesk;

use App\Enums\RoomStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Http\Request;
use Inertia\Inertia;

class RoomBoardController extends Controller
{
    public function index(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $rooms = Room::with([
            'roomType',
            'reservations' => function ($query) {
                $query->whereIn('status', ['checked_in', 'confirmed'])
                      ->latest()
                      ->with('guest');
            }
        ])
        ->orderBy('floor')
        ->orderBy('room_number')
        ->get();

        // Calculate counts
        $stats = [
            'total' => $rooms->count(),
            'available' => $rooms->where('status', RoomStatusEnum::Available)->count(),
            'occupied' => $rooms->where('status', RoomStatusEnum::Occupied)->count(),
            'dirty' => $rooms->where('status', RoomStatusEnum::Dirty)->count(),
            'cleaning' => $rooms->where('status', RoomStatusEnum::Cleaning)->count(),
            'maintenance' => $rooms->where('status', RoomStatusEnum::Maintenance)->count(),
            'out_of_service' => $rooms->where('status', RoomStatusEnum::OutOfService)->count(),
        ];

        $floors = $rooms->pluck('floor')->unique()->values()->all();
        $roomTypes = RoomType::where('is_active', true)->get();

        return Inertia::render('FrontDesk/RoomBoard', [
            'rooms' => $rooms,
            'stats' => $stats,
            'floors' => $floors,
            'roomTypes' => $roomTypes,
            'statuses' => array_map(fn($s) => $s->value, RoomStatusEnum::cases()),
        ]);
    }

    public function updateStatus(Request $request, Room $room)
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:' . implode(',', array_map(fn($s) => $s->value, RoomStatusEnum::cases()))],
            'notes' => ['nullable', 'string'],
        ]);

        $oldStatus = $room->status->value;
        $room->update($validated);

        if (function_exists('log_new')) {
            log_new("Updated Room {$room->room_number} status from {$oldStatus} to {$room->status->value}");
        }

        return back()->with('message', "Room {$room->room_number} status changed to {$room->status->value}.");
    }
}
