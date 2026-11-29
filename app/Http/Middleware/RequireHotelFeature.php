<?php

namespace App\Http\Middleware;

use App\Enums\HotelFeatureEnum;
use App\Models\Hotel;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireHotelFeature
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $user = auth()->user();
        $hotel = $user && $user->current_hotel_id
            ? Hotel::find($user->current_hotel_id)
            : Hotel::first();

        if (! $hotel || ! $hotel->hasFeature($feature)) {
            $enum = HotelFeatureEnum::tryFrom($feature);
            $label = $enum ? $enum->label() : $feature;
            $message = "The '{$label}' feature is currently disabled for this property. Enable it in System Settings.";

            if ($request->expectsJson()) {
                return response()->json(['error' => $message, 'feature' => $feature], 403);
            }

            return redirect()->back()->with('error', $message);
        }

        return $next($request);
    }
}
