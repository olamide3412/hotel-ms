<?php

namespace App\Http\Controllers\FrontDesk;

use App\Http\Controllers\Controller;
use App\Models\Floor;
use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FloorController extends Controller
{
    public function store(Request $request)
    {
        $hotelId = auth()->user()?->current_hotel_id;

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:50',
                Rule::unique('floors', 'name')->where(fn ($q) => $q->where('hotel_id', $hotelId)),
            ],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], [
            'name.unique' => 'A floor with this name already exists in this hotel branch.',
        ]);

        $floor = Floor::create([
            'name' => trim($validated['name']),
            'sort_order' => (int) ($validated['sort_order'] ?? (Floor::max('sort_order') + 1)),
            'is_active' => true,
        ]);

        if (function_exists('log_new')) {
            log_new("Created floor '{$floor->name}'");
        }

        return back()->with('message', "Floor '{$floor->name}' created successfully.");
    }

    public function update(Request $request, Floor $floor)
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:50',
                Rule::unique('floors', 'name')
                    ->where(fn ($q) => $q->where('hotel_id', $floor->hotel_id))
                    ->ignore($floor->id),
            ],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], [
            'name.unique' => 'A floor with this name already exists in this hotel branch.',
        ]);

        $newName = trim($validated['name']);
        $oldName = $floor->name;

        DB::transaction(function () use ($floor, $newName, $validated) {
            $floor->update([
                'name' => $newName,
                'sort_order' => isset($validated['sort_order']) ? (int) $validated['sort_order'] : $floor->sort_order,
            ]);

            // Keep rooms.floor string synced for all rooms on this floor
            Room::where('floor_id', $floor->id)->update(['floor' => $newName]);
        });

        if (function_exists('log_new')) {
            log_new("Updated floor '{$oldName}' to '{$newName}'");
        }

        return back()->with('message', "Floor '{$newName}' updated successfully.");
    }

    public function destroy(Floor $floor)
    {
        $roomsCount = $floor->rooms()->count();
        if ($roomsCount > 0) {
            return back()->with('error', "Cannot delete floor '{$floor->name}' because {$roomsCount} room(s) are currently assigned to it.");
        }

        $name = $floor->name;
        $floor->delete();

        if (function_exists('log_new')) {
            log_new("Deleted floor '{$name}'");
        }

        return back()->with('message', "Floor '{$name}' deleted successfully.");
    }
}
