<?php

namespace App\Http\Controllers\FrontDesk;

use App\Enums\RoomStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Http\Request;
use Inertia\Inertia;

class RoomController extends Controller
{
    public function index()
    {
        $rooms = Room::with('roomType')
            ->orderBy('floor')
            ->orderBy('room_number')
            ->paginate(20);

        $roomTypes = RoomType::where('is_active', true)->get();

        return Inertia::render('FrontDesk/Rooms/Index', [
            'rooms' => $rooms,
            'roomTypes' => $roomTypes,
            'statuses' => array_map(fn($s) => $s->value, RoomStatusEnum::cases()),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'room_type_id' => ['required', 'exists:room_types,id'],
            'room_number' => ['required', 'string', 'max:20'],
            'floor' => ['required', 'string', 'max:20'],
            'status' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ]);

        $room = Room::create($validated);

        if (function_exists('log_new')) {
            log_new("Created Room {$room->room_number} on Floor {$room->floor}");
        }

        return back()->with('message', "Room {$room->room_number} added successfully.");
    }

    public function update(Request $request, Room $room)
    {
        $validated = $request->validate([
            'room_type_id' => ['required', 'exists:room_types,id'],
            'room_number' => ['required', 'string', 'max:20'],
            'floor' => ['required', 'string', 'max:20'],
            'status' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ]);

        $room->update($validated);

        if (function_exists('log_new')) {
            log_new("Updated Room {$room->room_number}");
        }

        return back()->with('message', "Room {$room->room_number} updated successfully.");
    }

    public function destroy(Room $room)
    {
        if ($room->status === RoomStatusEnum::Occupied) {
            return back()->withErrors(['error' => 'Cannot delete an occupied room.']);
        }

        $roomNumber = $room->room_number;
        $room->delete();

        if (function_exists('log_new')) {
            log_new("Deleted Room {$roomNumber}");
        }

        return back()->with('message', "Room {$roomNumber} deleted successfully.");
    }
}
