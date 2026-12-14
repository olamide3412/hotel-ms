<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="light">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title inertia>{{ config('app.name', 'Hotel Management System') }}</title>

    <meta name="description" content="Nigerian Hotel Management System - Front Desk, Reservations, Folio Billing, and Hospitality Operations.">
    <link rel="manifest" href="/manifest.json">
    @php
        $themePrimary = \App\Models\Setting::getValue('theme_primary_color', '#7B00FF');
        $themeSecondary = \App\Models\Setting::getValue('theme_secondary_color', '#FBA43D');
        $themeDarkHeading = \App\Models\Setting::getValue('theme_dark_mode_text_color', '#FFFFFF');

        $faviconUrl = asset('favicon.ico');
        try {
            $routeHotel = request()->route('hotel');
            if ($routeHotel instanceof \App\Models\Hotel) {
                $brandHotel = $routeHotel;
            } elseif (auth()->check() && auth()->user()?->currentHotel) {
                $brandHotel = auth()->user()->currentHotel;
            } else {
                $brandHotel = \App\Models\Hotel::where('is_active', true)->orderBy('id')->first();
            }

            if ($brandHotel && ! empty($brandHotel->logo_path)) {
                $faviconUrl = asset('storage/' . ltrim($brandHotel->logo_path, '/')) . '?v=' . substr(md5($brandHotel->logo_path), 0, 8);
            }
        } catch (\Throwable $e) {
            // Keep default favicon fallback
        }
    @endphp
    <link rel="icon" href="{{ $faviconUrl }}">
    <link rel="shortcut icon" href="{{ $faviconUrl }}">
    <link rel="apple-touch-icon" href="{{ $faviconUrl }}">
    <meta name="theme-color" content="{{ $themePrimary }}">
    <style>
        :root {
            --color-primary: {{ $themePrimary }};
            --color-primary-dark: {{ $themePrimary }};
            --color-secondary-500: {{ $themeSecondary }};
            --color-secondary-600: {{ $themeSecondary }};
            --theme-primary: {{ $themePrimary }};
            --theme-secondary: {{ $themeSecondary }};
            --theme-dark-heading: {{ $themeDarkHeading }};
        }
    </style>
    <link rel="canonical" href="{{ url()->current() }}">
    <meta name="robots" content="noindex, nofollow">

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700" rel="stylesheet" />

    <!-- FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css"
        integrity="sha512-DTOQO9RWCH3ppGqcWaEA1BIZOC6xxalwEsw9c2QQeAIftl+Vegovlnee1c9QX4TctnWMn13TZye+giMm8e2LwA=="
        crossorigin="anonymous" referrerpolicy="no-referrer" />

    <!-- Scripts and Styles -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @inertiaHead
    @routes
</head>

<body class="font-sans antialiased bg-slate-50 text-slate-900 min-h-screen">
    @inertia
</body>

</html>