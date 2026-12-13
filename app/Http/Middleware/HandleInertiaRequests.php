<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $settings = \App\Models\Setting::pluck('value', 'key')->all();

        $phone = $settings['contact_phone'] ?? '+234 1 277 8000';
        $whatsapp = $settings['contact_whatsapp'] ?? '2348030001111';
        $email = $settings['contact_email'] ?? 'reservations@ekograndhotel.com';
        $location = $settings['contact_address'] ?? 'Plot 1415, Adetokunbo Ademola Street, Victoria Island, Lagos, Nigeria';
        $hours = $settings['contact_hours'] ?? '24/7 Front Desk & Concierge Operations';
        $rcNumber = $settings['rc_number'] ?? 'RC 1049283';

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $this->getAuthUser('web'),
                'client' => $this->getAuthUser('client'),
                'check' => $this->isAuthenticated(),
                'type' => $this->getAuthType(),
                'isSuperAdmin' => fn() => Auth::guard('web')->check() && Auth::guard('web')->user()->isSuperAdmin(),
                'permissions' => fn() => Auth::guard('web')->check() ? Auth::guard('web')->user()->getPermissionsMap() : [],
            ],
            'flash' => [
                'success' => fn() => $request->session()->get('success'),
                'error' => fn() => $request->session()->get('error'),
                'message' => fn() => $request->session()->get('message')
            ],
            'support' => [
                'phone' => $phone,
                'phone_whatsapp' => preg_replace('/[^0-9]/', '', $whatsapp),
                'phone_whatsapp_formatted' => $whatsapp,
                'phone_formatted' => $phone,
                'email' => $email,
                'location' => $location,
                'hours' => $hours,
                'rc_number' => $rcNumber,
            ],
            'settings' => $settings,
            'theme_settings' => [
                'theme_preset'               => $settings['theme_preset'] ?? 'skynet',
                'theme_primary_color'        => $settings['theme_primary_color'] ?? '#7B00FF',
                'theme_secondary_color'      => $settings['theme_secondary_color'] ?? '#FBA43D',
                'theme_dark_mode_preset'     => $settings['theme_dark_mode_preset'] ?? 'white',
                'theme_dark_mode_text_color' => $settings['theme_dark_mode_text_color'] ?? '#FFFFFF',
                'theme_dark_mode_tint_color' => $settings['theme_dark_mode_tint_color'] ?? '#C084FC',
            ],
            'csrf_token' => csrf_token(),
            'turnstileSiteKey' => config('services.turnstile.site_key'),
            'brand' => function () {
                $hotel = \App\Models\Hotel::where('is_active', true)->orderBy('id')->first(['name', 'logo_path']);

                return [
                    'name' => $hotel?->name ?: config('app.name', 'Hotel Management'),
                    'logo_path' => $hotel?->logo_path,
                ];
            },
        ];
    }

    protected function getAuthUser($guard)
    {
        return fn() => Auth::guard($guard)->check() ? Auth::guard($guard)->user() : null;
    }

    protected function isAuthenticated()
    {
        return fn() => Auth::guard('web')->check() || Auth::guard('client')->check();
    }

    protected function getAuthType()
    {
        if (Auth::guard('web')->check())
            return 'staff';
        if (Auth::guard('client')->check())
            return 'client';
        return null;
    }
}
