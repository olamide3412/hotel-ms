<?php

namespace App\Http\Controllers\FrontDesk;

use App\Http\Controllers\Controller;
use App\Models\RoomType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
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
            'photos' => ['nullable', 'array', 'max:6'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $images = [];
        if ($request->hasFile('photos')) {
            foreach ($request->file('photos') as $photo) {
                $images[] = $photo->store('room-types', 'public');
            }
        }
        unset($validated['photos']);
        $validated['images'] = $images;
        $validated['slug'] = Str::slug($validated['name']) . '-' . Str::random(4);

        $roomType = RoomType::create($validated);

        if (function_exists('log_new')) {
            $changes = build_change_diff([], [
                'Name' => $roomType->name,
                'Base Rate' => '₦' . number_format((float) $roomType->base_rate, 2),
                'Max Occupancy' => $roomType->max_occupancy . ' guest(s)',
                'Description' => $roomType->description,
                'Amenities' => is_array($roomType->amenities) ? $roomType->amenities : [],
                'Photos' => count($roomType->images ?? []) . ' photo(s)',
            ]);
            log_new("Created room type {$roomType->name}", $changes);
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
            'photos' => ['nullable', 'array', 'max:6'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'removed_images' => ['nullable', 'array'],
            'removed_images.*' => ['string'],
        ]);

        $images = is_array($roomType->images) ? $roomType->images : [];

        if (! empty($validated['removed_images'])) {
            foreach ($validated['removed_images'] as $removedPath) {
                $images = array_values(array_filter($images, fn ($img) => $img !== $removedPath));
                if (str_starts_with($removedPath, 'room-types/')) {
                    Storage::disk('public')->delete($removedPath);
                }
            }
            $validated['images'] = $images;
        }

        if ($request->hasFile('photos')) {
            foreach ($request->file('photos') as $photo) {
                $images[] = $photo->store('room-types', 'public');
            }
            $validated['images'] = array_slice($images, -6);
        }
        unset($validated['photos'], $validated['removed_images']);

        $before = [
            'Name' => $roomType->name,
            'Base Rate' => '₦' . number_format((float) $roomType->base_rate, 2),
            'Max Occupancy' => $roomType->max_occupancy . ' guest(s)',
            'Description' => $roomType->description,
            'Active' => (bool) $roomType->is_active,
            'Amenities' => is_array($roomType->amenities) ? $roomType->amenities : [],
            'Photos' => count(is_array($roomType->images) ? $roomType->images : []) . ' photo(s)',
        ];

        $roomType->update($validated);
        $roomType->refresh();

        if (function_exists('log_new')) {
            $after = [
                'Name' => $roomType->name,
                'Base Rate' => '₦' . number_format((float) $roomType->base_rate, 2),
                'Max Occupancy' => $roomType->max_occupancy . ' guest(s)',
                'Description' => $roomType->description,
                'Active' => (bool) $roomType->is_active,
                'Amenities' => is_array($roomType->amenities) ? $roomType->amenities : [],
                'Photos' => count(is_array($roomType->images) ? $roomType->images : []) . ' photo(s)',
            ];
            $changes = build_change_diff($before, $after);
            log_new("Updated room type {$roomType->name}", $changes);
        }

        return back()->with('message', "Room type {$roomType->name} updated successfully.");
    }
}
