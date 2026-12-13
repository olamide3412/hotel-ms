<?php

namespace App\Http\Controllers\FrontDesk;

use App\Enums\RoomStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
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
            'photos' => ['nullable', 'array', 'max:6'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $images = [];
        if ($request->hasFile('photos')) {
            foreach ($request->file('photos') as $photo) {
                $images[] = $photo->store('rooms', 'public');
            }
        }
        unset($validated['photos']);
        $validated['images'] = $images;

        $room = Room::create($validated);
        $room->load('roomType:id,name');

        if (function_exists('log_new')) {
            $changes = build_change_diff([], [
                'Room #' => $room->room_number,
                'Floor' => 'Floor ' . $room->floor,
                'Room Type' => $room->roomType?->name ?? ('#' . $room->room_type_id),
                'Status' => strtoupper(str_replace('_', ' ', (string) ($room->status?->value ?? $room->status))),
                'Notes' => $room->notes,
                'Photos' => count($room->images ?? []) . ' photo(s)',
            ]);
            log_new("Created Room {$room->room_number} on Floor {$room->floor}", $changes);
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
            'photos' => ['nullable', 'array', 'max:6'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'removed_images' => ['nullable', 'array'],
            'removed_images.*' => ['string'],
        ]);

        $images = is_array($room->images) ? $room->images : [];

        if (! empty($validated['removed_images'])) {
            foreach ($validated['removed_images'] as $removedPath) {
                $images = array_values(array_filter($images, fn ($img) => $img !== $removedPath));
                if (str_starts_with($removedPath, 'rooms/')) {
                    Storage::disk('public')->delete($removedPath);
                }
            }
            $validated['images'] = $images;
        }

        if ($request->hasFile('photos')) {
            foreach ($request->file('photos') as $photo) {
                $images[] = $photo->store('rooms', 'public');
            }
            $validated['images'] = array_slice($images, -6);
        }
        unset($validated['photos'], $validated['removed_images']);

        $room->loadMissing('roomType:id,name');
        $before = [
            'Room #' => $room->room_number,
            'Floor' => 'Floor ' . $room->floor,
            'Room Type' => $room->roomType?->name ?? ('#' . $room->room_type_id),
            'Status' => strtoupper(str_replace('_', ' ', (string) ($room->status?->value ?? $room->status))),
            'Notes' => $room->notes,
            'Photos' => count(is_array($room->images) ? $room->images : []) . ' photo(s)',
        ];

        $room->update($validated);
        $room->refresh()->load('roomType:id,name');

        if (function_exists('log_new')) {
            $after = [
                'Room #' => $room->room_number,
                'Floor' => 'Floor ' . $room->floor,
                'Room Type' => $room->roomType?->name ?? ('#' . $room->room_type_id),
                'Status' => strtoupper(str_replace('_', ' ', (string) ($room->status?->value ?? $room->status))),
                'Notes' => $room->notes,
                'Photos' => count(is_array($room->images) ? $room->images : []) . ' photo(s)',
            ];
            $changes = build_change_diff($before, $after);
            log_new("Updated Room {$room->room_number}", $changes);
        }

        return back()->with('message', "Room {$room->room_number} updated successfully.");
    }

    public function destroy(Room $room)
    {
        if ($room->status === RoomStatusEnum::Occupied) {
            return back()->withErrors(['error' => 'Cannot delete an occupied room.']);
        }

        if (is_array($room->images)) {
            foreach ($room->images as $imgPath) {
                if (str_starts_with($imgPath, 'rooms/')) {
                    Storage::disk('public')->delete($imgPath);
                }
            }
        }

        $room->loadMissing('roomType:id,name');
        $beforeDelete = [
            'Room #' => $room->room_number,
            'Floor' => 'Floor ' . $room->floor,
            'Room Type' => $room->roomType?->name ?? ('#' . $room->room_type_id),
            'Status' => strtoupper(str_replace('_', ' ', (string) ($room->status?->value ?? $room->status))),
        ];

        $roomNumber = $room->room_number;
        $room->delete();

        if (function_exists('log_new')) {
            $changes = build_change_diff($beforeDelete, []);
            log_new("Deleted Room {$roomNumber}", $changes);
        }

        return back()->with('message', "Room {$roomNumber} deleted successfully.");
    }
}
