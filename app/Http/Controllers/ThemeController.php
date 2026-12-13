<?php

namespace App\Http\Controllers;

use App\Models\Hotel;
use App\Models\Setting;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ThemeController extends Controller
{
    private function authorizeThemeAccess(Request $request): void
    {
        $user = $request->user();
        if (! $user || ! $user->hasPermission('admin.themes')) {
            abort(403, 'You do not have permission to customize color themes.');
        }
    }

    /**
     * Display the Dual-Color Palette & Dark Mode Theme Configuration.
     */
    public function index(Request $request)
    {
        $this->authorizeThemeAccess($request);

        $hotel = $request->user()?->current_hotel_id
            ? Hotel::find($request->user()->current_hotel_id)
            : Hotel::where('is_active', true)->first();

        return Inertia::render('Admin/Themes/Index', [
            'theme_settings' => [
                'theme_preset'               => Setting::getValue('theme_preset', 'skynet'),
                'theme_primary_color'        => Setting::getValue('theme_primary_color', '#7B00FF'),
                'theme_secondary_color'      => Setting::getValue('theme_secondary_color', '#FBA43D'),
                'theme_dark_mode_preset'     => Setting::getValue('theme_dark_mode_preset', 'white'),
                'theme_dark_mode_text_color' => Setting::getValue('theme_dark_mode_text_color', '#FFFFFF'),
                'theme_dark_mode_tint_color' => Setting::getValue('theme_dark_mode_tint_color', '#C084FC'),
            ],
            'hotel_name'    => $hotel?->name ?? config('app.name', 'Hotel Management System'),
            'hotel_tagline' => $hotel?->tagline ?? 'Hospitality Operations & Online Booking Portal',
        ]);
    }

    /**
     * Update the color palette and dark mode legibility theme.
     */
    public function update(Request $request)
    {
        $this->authorizeThemeAccess($request);

        $validated = $request->validate([
            'theme_preset'               => 'required|string|max:50',
            'theme_primary_color'        => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'theme_secondary_color'      => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'theme_dark_mode_preset'     => 'required|string|max:50',
            'theme_dark_mode_text_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'theme_dark_mode_tint_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);

        foreach ($validated as $key => $value) {
            Setting::setValue($key, $value ?? '', 'theme');
        }

        return back()->with('success', 'Dual-Color palette and Dark Mode theme updated successfully!');
    }
}
