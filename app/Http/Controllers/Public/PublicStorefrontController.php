<?php

namespace App\Http\Controllers\Public;

use App\Enums\BankNameEnums;
use App\Enums\HotelFeatureEnum;
use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\MenuItem;
use App\Models\PosOutlet;
use App\Models\RoomType;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PublicStorefrontController extends Controller
{
    private function resolveHotel(?Hotel $hotel = null): ?Hotel
    {
        if ($hotel && $hotel->exists) {
            return $hotel->is_active ? $hotel : null;
        }

        return Hotel::where('is_active', true)->orderBy('id')->first();
    }

    private function formatPublicHotel(Hotel $hotel): array
    {
        return [
            'id' => $hotel->id,
            'name' => $hotel->name,
            'slug' => $hotel->slug,
            'tagline' => $hotel->tagline ?: "Experience timeless hospitality & refined comfort at {$hotel->name}",
            'address' => $hotel->address ?: 'Victoria Island, Lagos, Nigeria',
            'phone' => $hotel->phone ?: '+234 800 000 0000',
            'email' => $hotel->email ?: 'reservations@hotelms.ng',
            'logo_path' => $hotel->logo_path,
            'cover_images' => $hotel->cover_images ?? [],
            'currency_code' => $hotel->currency_code ?: 'NGN',
            'vat_rate_bps' => $hotel->vat_rate_bps,
            'service_charge_rate_bps' => $hotel->service_charge_rate_bps,
            'consumption_tax_rate_bps' => $hotel->consumption_tax_rate_bps,
            'caution_fee_amount' => (float) ($hotel->caution_fee_amount ?? 0),
            'max_advance_booking_days' => (int) ($hotel->max_advance_booking_days ?? 30),
            'max_online_stay_nights' => (int) ($hotel->max_online_stay_nights ?? 30),
            'check_in_time' => $hotel->check_in_time ?: '14:00',
            'check_out_time' => $hotel->check_out_time ?: '12:00',
            'booking_policy' => $hotel->booking_policy ?: 'Free cancellation up to 24 hours before arrival. Valid government ID may be requested at reception. Refundable caution fees are returned upon room inspection at checkout.',
            'social_links' => $hotel->social_links ?? [],
            'features' => $hotel->resolvedFeatures(),
        ];
    }

    private function activeBranches(): array
    {
        return Hotel::where('is_active', true)
            ->orderBy('id')
            ->get()
            ->filter(fn (Hotel $h) => $h->hasFeature(HotelFeatureEnum::OnlineBooking))
            ->map(fn (Hotel $h) => [
                'id' => $h->id,
                'name' => $h->name,
                'slug' => $h->slug,
                'address' => $h->address,
            ])
            ->values()
            ->all();
    }

    public function home(Request $request, ?Hotel $hotel = null)
    {
        $resolved = $this->resolveHotel($hotel);

        if (! $resolved || ! $resolved->hasFeature(HotelFeatureEnum::OnlineBooking)) {
            return auth()->check() ? redirect()->route('dashboard') : redirect()->route('login');
        }

        $roomTypes = RoomType::withoutGlobalScopes()
            ->where('hotel_id', $resolved->id)
            ->where('is_active', true)
            ->withCount(['rooms' => fn ($q) => $q->withoutGlobalScopes()->where('status', '!=', 'out_of_service')])
            ->orderBy('base_rate')
            ->get();

        $outlets = PosOutlet::withoutGlobalScopes()
            ->where('hotel_id', $resolved->id)
            ->where('is_active', true)
            ->withCount('categories')
            ->get();

        $featuredItems = MenuItem::whereHas('category.outlet', function ($q) use ($resolved) {
            $q->withoutGlobalScopes()->where('hotel_id', $resolved->id)->where('is_active', true);
        })
            ->where('is_available', true)
            ->with(['category:id,name,pos_outlet_id', 'category.outlet:id,name,type'])
            ->limit(12)
            ->get();

        return Inertia::render('Public/Home', [
            'hotel' => $this->formatPublicHotel($resolved),
            'branches' => $this->activeBranches(),
            'roomTypes' => $roomTypes,
            'outlets' => $outlets,
            'featuredItems' => $featuredItems,
            'banks' => BankNameEnums::getAll(),
        ]);
    }

    public function menu(Request $request, ?Hotel $hotel = null)
    {
        $resolved = $this->resolveHotel($hotel);

        if (! $resolved || ! $resolved->hasFeature(HotelFeatureEnum::OnlineMenuOrdering)) {
            return redirect()->route('home')->with('error', 'Online menu ordering is currently disabled for this property.');
        }

        $outlets = PosOutlet::withoutGlobalScopes()
            ->where('hotel_id', $resolved->id)
            ->where('is_active', true)
            ->with([
                'categories' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order'),
                'categories.items' => fn ($q) => $q->orderBy('name'),
            ])
            ->get();

        $roomTypes = RoomType::withoutGlobalScopes()
            ->where('hotel_id', $resolved->id)
            ->where('is_active', true)
            ->withCount(['rooms' => fn ($q) => $q->withoutGlobalScopes()->where('status', '!=', 'out_of_service')])
            ->orderBy('base_rate')
            ->get();

        return Inertia::render('Public/Menu', [
            'hotel' => $this->formatPublicHotel($resolved),
            'branches' => $this->activeBranches(),
            'outlets' => $outlets,
            'roomTypes' => $roomTypes,
            'banks' => BankNameEnums::getAll(),
            'initialOutlet' => $request->query('outlet'),
            'initialQuery' => $request->query('q', ''),
            'initialItem' => $request->query('item'),
        ]);
    }
}

