<?php

namespace App\Http\Controllers;

use App\Models\Hotel;
use App\Models\PromoCode;
use App\Models\RoomType;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class PromoCodeController extends Controller
{
    private function resolveHotel(): Hotel
    {
        return auth()->user()?->currentHotel ?: Hotel::firstOrFail();
    }

    public function index(Request $request)
    {
        $hotel = $this->resolveHotel();

        $query = PromoCode::withoutGlobalScopes()
            ->with('roomType:id,name')
            ->where('hotel_id', $hotel->id);

        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where('code', 'like', "%{$search}%");
        }

        if ($request->filled('status')) {
            if ($request->status === 'active') {
                $query->where('is_active', true);
            } elseif ($request->status === 'inactive') {
                $query->where('is_active', false);
            }
        }

        if ($request->filled('room_type_id')) {
            if ($request->room_type_id === 'general') {
                $query->whereNull('room_type_id');
            } else {
                $query->where('room_type_id', (int) $request->room_type_id);
            }
        }

        $promoCodes = $query->latest()->paginate(10)->withQueryString();

        $baseQuery = PromoCode::withoutGlobalScopes()->where('hotel_id', $hotel->id);

        return Inertia::render('Admin/PromoCodes/Index', [
            'promoCodes' => $promoCodes,
            'roomTypes' => RoomType::withoutGlobalScopes()
                ->where('hotel_id', $hotel->id)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
            'filters' => [
                'search' => $request->search ?? '',
                'status' => $request->status ?? '',
                'room_type_id' => $request->room_type_id ?? '',
            ],
            'stats' => [
                'total' => (clone $baseQuery)->count(),
                'active' => (clone $baseQuery)->where('is_active', true)->count(),
                'total_used' => (int) (clone $baseQuery)->sum('used_count'),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $hotel = $this->resolveHotel();

        $validated = $request->validate([
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('promo_codes', 'code')->where(fn ($q) => $q->where('hotel_id', $hotel->id)),
            ],
            'room_type_id' => ['nullable', 'integer', 'exists:room_types,id'],
            'discount_type' => ['required', 'in:percent,fixed'],
            'discount_value' => ['required', 'numeric', 'min:0.01'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'expires_at' => ['nullable', 'date'],
            'is_active' => ['boolean'],
        ]);

        $code = strtoupper(trim($validated['code']));

        PromoCode::create([
            'hotel_id' => $hotel->id,
            'room_type_id' => ! empty($validated['room_type_id']) ? (int) $validated['room_type_id'] : null,
            'code' => $code,
            'discount_type' => $validated['discount_type'],
            'discount_value' => number_format((float) $validated['discount_value'], 2, '.', ''),
            'min_order_amount' => number_format((float) ($validated['min_order_amount'] ?? 0), 2, '.', ''),
            'max_uses' => ! empty($validated['max_uses']) ? (int) $validated['max_uses'] : null,
            'expires_at' => ! empty($validated['expires_at']) ? $validated['expires_at'] : null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return back()->with('success', "Promo code '{$code}' created successfully.");
    }

    public function update(Request $request, PromoCode $promoCode)
    {
        $hotel = $this->resolveHotel();

        $validated = $request->validate([
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('promo_codes', 'code')
                    ->where(fn ($q) => $q->where('hotel_id', $hotel->id))
                    ->ignore($promoCode->id),
            ],
            'room_type_id' => ['nullable', 'integer', 'exists:room_types,id'],
            'discount_type' => ['required', 'in:percent,fixed'],
            'discount_value' => ['required', 'numeric', 'min:0.01'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'expires_at' => ['nullable', 'date'],
            'is_active' => ['boolean'],
        ]);

        $code = strtoupper(trim($validated['code']));

        $promoCode->update([
            'room_type_id' => ! empty($validated['room_type_id']) ? (int) $validated['room_type_id'] : null,
            'code' => $code,
            'discount_type' => $validated['discount_type'],
            'discount_value' => number_format((float) $validated['discount_value'], 2, '.', ''),
            'min_order_amount' => number_format((float) ($validated['min_order_amount'] ?? 0), 2, '.', ''),
            'max_uses' => ! empty($validated['max_uses']) ? (int) $validated['max_uses'] : null,
            'expires_at' => ! empty($validated['expires_at']) ? $validated['expires_at'] : null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return back()->with('success', "Promo code '{$code}' updated successfully.");
    }

    public function toggleStatus(PromoCode $promoCode)
    {
        $promoCode->update(['is_active' => ! $promoCode->is_active]);

        $status = $promoCode->is_active ? 'activated' : 'deactivated';

        return back()->with('success', "Promo code '{$promoCode->code}' {$status}.");
    }

    public function destroy(PromoCode $promoCode)
    {
        $code = $promoCode->code;
        $promoCode->delete();

        return back()->with('success', "Promo code '{$code}' deleted successfully.");
    }
}
