<?php

namespace App\Http\Controllers;

use App\Models\Hotel;
use Illuminate\Http\Request;

class HotelSwitchController extends Controller
{
    public function switch(Request $request)
    {
        $validated = $request->validate([
            'hotel_id' => ['required', 'exists:hotels,id'],
        ]);

        $hotel = Hotel::findOrFail($validated['hotel_id']);
        $user = auth()->user();

        if (!$user->isSuperAdmin() && $user->current_hotel_id !== $hotel->id) {
            abort(403, 'Unauthorized to switch to this property.');
        }

        $user->update(['current_hotel_id' => $hotel->id]);

        if (function_exists('log_new')) {
            log_new("Switched active property to {$hotel->name}");
        }

        return back()->with('message', "Active property switched to {$hotel->name}.");
    }
}
