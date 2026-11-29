<?php

namespace App\Http\Middleware;

use App\Models\Hotel;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveHotelSelected
{
    public function handle(Request $request, Closure $next): Response
    {
        if (auth()->check()) {
            $user = auth()->user();

            if (!$user->current_hotel_id) {
                $hotel = Hotel::where('is_active', true)->first();
                if ($hotel) {
                    $user->update(['current_hotel_id' => $hotel->id]);
                    $user->setRelation('currentHotel', $hotel);
                }
            }

            $currentHotel = $user->currentHotel ?: Hotel::first();
            $availableHotels = $user->isSuperAdmin()
                ? Hotel::where('is_active', true)->select('id', 'name', 'slug')->get()
                : ($currentHotel ? collect([$currentHotel]) : collect([]));

            $resolvedFeatures = $currentHotel ? $currentHotel->resolvedFeatures() : \App\Enums\HotelFeatureEnum::defaults();

            Inertia::share([
                'activeHotel' => $currentHotel ? [
                    'id' => $currentHotel->id,
                    'name' => $currentHotel->name,
                    'currency_code' => $currentHotel->currency_code,
                    'vat_rate_bps' => $currentHotel->vat_rate_bps,
                    'service_charge_rate_bps' => $currentHotel->service_charge_rate_bps,
                    'consumption_tax_rate_bps' => $currentHotel->consumption_tax_rate_bps,
                    'logo_path' => $currentHotel->logo_path,
                    'features' => $resolvedFeatures,
                ] : null,
                'activeHotelFeatures' => $resolvedFeatures,
                'availableHotels' => $availableHotels,
            ]);
        }

        return $next($request);
    }
}
