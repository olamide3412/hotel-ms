<?php

namespace App\Http\Controllers\FrontDesk;

use App\Http\Controllers\Controller;
use App\Models\RoomType;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

class RoomTypeController extends Controller
{
    public function index()
    {
        $roomTypes = RoomType::withCount('rooms')->latest()->get();

        return Inertia::render('FrontDesk/RoomTypes/Index', [
            'roomTypes' => $roomTypes,
        ]);
    }

    public function store(Request $request)
    {
        $baseRate = $request->input('base_rate');
        if ($baseRate === null && $request->has('base_rate_kobo')) {
            $baseRate = bcdiv((string) $request->input('base_rate_kobo'), '100', 2);
        }
        $request->merge(['base_rate' => $baseRate]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'base_rate' => ['required', 'numeric', 'min:0'],
            'max_occupancy' => ['required', 'integer', 'min:1'],
            'amenities' => ['nullable', 'array'],
        ]);

        $validated['slug'] = Str::slug($validated['name']) . '-' . Str::random(4);

        $roomType = RoomType::create($validated);

        if (function_exists('log_new')) {
            log_new("Created room type {$roomType->name}");
        }

        return back()->with('message', "Room type {$roomType->name} created successfully.");
    }

    public function update(Request $request, RoomType $roomType)
    {
        $baseRate = $request->input('base_rate');
        if ($baseRate === null && $request->has('base_rate_kobo')) {
            $baseRate = bcdiv((string) $request->input('base_rate_kobo'), '100', 2);
        }
        if ($baseRate !== null) {
            $request->merge(['base_rate' => $baseRate]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'base_rate' => ['required', 'numeric', 'min:0'],
            'max_occupancy' => ['required', 'integer', 'min:1'],
            'amenities' => ['nullable', 'array'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $roomType->update($validated);

        if (function_exists('log_new')) {
            log_new("Updated room type {$roomType->name}");
        }

        return back()->with('message', "Room type {$roomType->name} updated successfully.");
    }
}
