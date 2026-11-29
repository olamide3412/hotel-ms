<?php

namespace App\Http\Controllers\FrontDesk;

use App\Enums\GuestIdTypeEnum;
use App\Http\Controllers\Controller;
use App\Models\Guest;
use Illuminate\Http\Request;
use Inertia\Inertia;

class GuestController extends Controller
{
    public function index(Request $request)
    {
        $query = Guest::withCount('reservations');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                  ->orWhere('last_name', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%")
                  ->orWhere('id_number', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $guests = $query->latest()->paginate(15)->withQueryString();

        return Inertia::render('FrontDesk/Guests/Index', [
            'guests' => $guests,
            'filters' => $request->only(['search']),
            'idTypes' => array_map(fn($t) => $t->value, GuestIdTypeEnum::cases()),
        ]);
    }

    public function search(Request $request)
    {
        $term = $request->get('q', '');
        if (strlen($term) < 2) {
            return response()->json([]);
        }

        $guests = Guest::where('phone', 'like', "%{$term}%")
            ->orWhere('first_name', 'like', "%{$term}%")
            ->orWhere('last_name', 'like', "%{$term}%")
            ->limit(10)
            ->get();

        return response()->json($guests);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:100'],
            'id_type' => ['nullable', 'string'],
            'id_number' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:255'],
            'nationality' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string'],
        ]);

        $guest = Guest::create($validated);

        if (function_exists('log_new')) {
            log_new("Registered new guest {$guest->full_name} ({$guest->phone})");
        }

        return back()->with('message', "Guest {$guest->full_name} registered successfully.");
    }

    public function update(Request $request, Guest $guest)
    {
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:100'],
            'id_type' => ['nullable', 'string'],
            'id_number' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:255'],
            'nationality' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string'],
        ]);

        $guest->update($validated);

        if (function_exists('log_new')) {
            log_new("Updated guest profile {$guest->full_name}");
        }

        return back()->with('message', "Guest {$guest->full_name} updated successfully.");
    }
}
