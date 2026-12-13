<?php

namespace App\Http\Controllers;

use App\Enums\HotelFeatureEnum;
use App\Enums\RoleEnums;
use App\Models\Hotel;
use App\Models\Log;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class SettingController extends Controller
{
    private function authorizeSuperAdmin(): void
    {
        $user = auth()->user();
        if (! $user || ! $user->hasPermission('admin.settings')) {
            abort(403, 'Unauthorized access. You do not have permission to modify global system settings.');
        }
    }

    private function authorizeHotelSettings(): void
    {
        $user = auth()->user();
        if (! $user || ! $user->hasPermission('admin.settings')) {
            abort(403, 'Unauthorized access. You do not have permission to modify property settings.');
        }
    }

    public function index()
    {
        $user = auth()->user();
        if (! $user || ! $user->hasPermission('admin.settings')) {
            abort(403, 'Unauthorized access.');
        }

        $hotel = $user->currentHotel ?: Hotel::first();
        $settings = Setting::pluck('value', 'key')->all();
        $isSuperAdmin = $user->isSuperAdmin();
        $canManageHotel = $user->hasPermission('admin.settings');

        $gwConfig = $hotel?->payment_gateway_config ?? [];
        $smsConfig = $hotel?->sms_config ?? [];

        return Inertia::render('Admin/Settings/Index', [
            'settings' => $settings,
            'isSuperAdmin' => $isSuperAdmin,
            'canManageHotel' => $canManageHotel,
            'hotel' => $hotel ? [
                'id' => $hotel->id,
                'name' => $hotel->name,
                'slug' => $hotel->slug,
                'tagline' => $hotel->tagline ?? '',
                'logo_path' => $hotel->logo_path,
                'cover_images' => $hotel->cover_images ?? [],
                'caution_fee_amount' => (float) ($hotel->caution_fee_amount ?? 0),
                'max_advance_booking_days' => (int) ($hotel->max_advance_booking_days ?? 30),
                'max_online_stay_nights' => (int) ($hotel->max_online_stay_nights ?? 30),
                'check_in_time' => $hotel->check_in_time ?: '14:00',
                'check_out_time' => $hotel->check_out_time ?: '12:00',
                'booking_policy' => $hotel->booking_policy ?? '',
                'social_links' => [
                    'maps_url' => $hotel->social_links['maps_url'] ?? '',
                    'whatsapp' => $hotel->social_links['whatsapp'] ?? '',
                    'instagram' => $hotel->social_links['instagram'] ?? '',
                    'tiktok' => $hotel->social_links['tiktok'] ?? '',
                ],
                'invoice_prefix' => $hotel->invoice_prefix ?: 'INV-',
                'reservation_prefix' => $hotel->reservation_prefix ?: 'RES-',
                'features' => $hotel->resolvedFeatures(),
                'payment_gateway_config' => [
                    'paystack_public_key' => $gwConfig['paystack_public_key'] ?? '',
                    'paystack_secret_key' => $gwConfig['paystack_secret_key'] ?? '',
                    'flutterwave_public_key' => $gwConfig['flutterwave_public_key'] ?? '',
                    'flutterwave_secret_key' => $gwConfig['flutterwave_secret_key'] ?? '',
                    'flutterwave_webhook_hash' => $gwConfig['flutterwave_webhook_hash'] ?? '',
                ],
                'sms_config' => [
                    'provider' => $smsConfig['provider'] ?? 'log',
                    'api_key' => $smsConfig['api_key'] ?? '',
                    'sender_id' => $smsConfig['sender_id'] ?? 'HotelMS',
                    'username' => $smsConfig['username'] ?? '',
                ],
            ] : null,
            'featureCatalog' => HotelFeatureEnum::catalog(),
            'roomTypes' => $hotel
                ? \App\Models\RoomType::withoutGlobalScopes()
                    ->where('hotel_id', $hotel->id)
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'name'])
                : [],
            'promoCodes' => $hotel
                ? \App\Models\PromoCode::withoutGlobalScopes()
                    ->with('roomType:id,name')
                    ->where('hotel_id', $hotel->id)
                    ->latest()
                    ->get()
                : [],
        ]);
    }

    public function update(Request $request)
    {
        $this->authorizeSuperAdmin();
        $validated = $request->validate([
            'contact_email' => 'nullable|email|max:255',
            'contact_phone' => 'nullable|string|max:255',
            'contact_whatsapp' => 'nullable|string|max:255',
            'contact_address' => 'nullable|string|max:500',
            'contact_hours' => 'nullable|string|max:255',
            'rc_number' => 'nullable|string|max:255',
        ]);

        foreach ($validated as $key => $value) {
            Setting::setValue($key, $value, 'contact');
        }

        Log::create([
            'user_id' => auth()->id(),
            'log' => 'Updated system contact & general settings',
        ]);

        return back()->with('success', 'Contact & system settings updated successfully.');
    }

    public function updateFeatures(Request $request)
    {
        $this->authorizeHotelSettings();

        $hotel = auth()->user()?->currentHotel ?: Hotel::firstOrFail();

        $validated = $request->validate([
            'features' => ['required', 'array'],
        ]);

        $allowedKeys = array_map(fn (HotelFeatureEnum $e) => $e->value, HotelFeatureEnum::cases());
        $current = $hotel->resolvedFeatures();
        $changes = [];

        foreach ($validated['features'] as $key => $value) {
            if (in_array($key, $allowedKeys, true)) {
                $boolVal = filter_var($value, FILTER_VALIDATE_BOOLEAN);
                if (($current[$key] ?? true) !== $boolVal) {
                    $changes[] = "{$key}=" . ($boolVal ? 'ON' : 'OFF');
                }
                $current[$key] = $boolVal;
            }
        }

        $hotel->update(['feature_flags' => $current]);

        if (! empty($changes)) {
            Log::create([
                'user_id' => auth()->id(),
                'log' => "Updated feature toggles for {$hotel->name}: " . implode(', ', $changes),
            ]);
        }

        return back()->with('success', "Feature settings updated for {$hotel->name}.");
    }

    public function updateIntegrations(Request $request)
    {
        $this->authorizeHotelSettings();

        $hotel = auth()->user()?->currentHotel ?: Hotel::firstOrFail();

        $validated = $request->validate([
            'tagline' => ['nullable', 'string', 'max:255'],
            'caution_fee_amount' => ['nullable', 'numeric', 'min:0'],
            'max_advance_booking_days' => ['nullable', 'integer', 'min:0', 'max:730'],
            'max_online_stay_nights' => ['nullable', 'integer', 'min:0', 'max:365'],
            'check_in_time' => ['nullable', 'string', 'max:20'],
            'check_out_time' => ['nullable', 'string', 'max:20'],
            'booking_policy' => ['nullable', 'string', 'max:1000'],
            'maps_url' => ['nullable', 'string', 'max:500'],
            'whatsapp' => ['nullable', 'string', 'max:50'],
            'instagram' => ['nullable', 'string', 'max:255'],
            'tiktok' => ['nullable', 'string', 'max:255'],
            'cover_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'cover_photos' => ['nullable', 'array', 'max:6'],
            'cover_photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'cover_video' => ['nullable', 'file', 'mimetypes:video/mp4,video/webm', 'max:15360'],
            'removed_covers' => ['nullable', 'array'],
            'removed_covers.*' => ['string'],
            'invoice_prefix' => ['nullable', 'string', 'max:20'],
            'reservation_prefix' => ['nullable', 'string', 'max:20'],
            'logo' => ['nullable', 'image', 'max:2048'],
            'paystack_public_key' => ['nullable', 'string', 'max:255'],
            'paystack_secret_key' => ['nullable', 'string', 'max:255'],
            'flutterwave_public_key' => ['nullable', 'string', 'max:255'],
            'flutterwave_secret_key' => ['nullable', 'string', 'max:255'],
            'flutterwave_webhook_hash' => ['nullable', 'string', 'max:255'],
            'sms_provider' => ['nullable', 'string', 'in:log,termii,africastalking'],
            'sms_api_key' => ['nullable', 'string', 'max:255'],
            'sms_sender_id' => ['nullable', 'string', 'max:50'],
            'sms_username' => ['nullable', 'string', 'max:100'],
        ]);

        $updateData = [
            'tagline' => $validated['tagline'] ?? $hotel->tagline,
            'caution_fee_amount' => number_format((float) ($validated['caution_fee_amount'] ?? $hotel->caution_fee_amount ?? 0), 2, '.', ''),
            'max_advance_booking_days' => array_key_exists('max_advance_booking_days', $validated) && $validated['max_advance_booking_days'] !== null
                ? (int) $validated['max_advance_booking_days']
                : (int) ($hotel->max_advance_booking_days ?? 30),
            'max_online_stay_nights' => array_key_exists('max_online_stay_nights', $validated) && $validated['max_online_stay_nights'] !== null
                ? (int) $validated['max_online_stay_nights']
                : (int) ($hotel->max_online_stay_nights ?? 30),
            'check_in_time' => ! empty($validated['check_in_time']) ? trim($validated['check_in_time']) : ($hotel->check_in_time ?: '14:00'),
            'check_out_time' => ! empty($validated['check_out_time']) ? trim($validated['check_out_time']) : ($hotel->check_out_time ?: '12:00'),
            'booking_policy' => array_key_exists('booking_policy', $validated) ? ($validated['booking_policy'] ?? '') : $hotel->booking_policy,
            'social_links' => [
                'maps_url' => $validated['maps_url'] ?? '',
                'whatsapp' => $validated['whatsapp'] ?? '',
                'instagram' => $validated['instagram'] ?? '',
                'tiktok' => $validated['tiktok'] ?? '',
            ],
            'invoice_prefix' => $validated['invoice_prefix'] ?: 'INV-',
            'reservation_prefix' => $validated['reservation_prefix'] ?: 'RES-',
            'payment_gateway_config' => [
                'paystack_public_key' => $validated['paystack_public_key'] ?? '',
                'paystack_secret_key' => $validated['paystack_secret_key'] ?? '',
                'flutterwave_public_key' => $validated['flutterwave_public_key'] ?? '',
                'flutterwave_secret_key' => $validated['flutterwave_secret_key'] ?? '',
                'flutterwave_webhook_hash' => $validated['flutterwave_webhook_hash'] ?? '',
            ],
            'sms_config' => [
                'provider' => $validated['sms_provider'] ?? 'log',
                'api_key' => $validated['sms_api_key'] ?? '',
                'sender_id' => $validated['sms_sender_id'] ?? 'HotelMS',
                'username' => $validated['sms_username'] ?? '',
            ],
        ];

        if ($request->hasFile('logo')) {
            if ($hotel->logo_path && Storage::disk('public')->exists($hotel->logo_path)) {
                Storage::disk('public')->delete($hotel->logo_path);
            }
            $updateData['logo_path'] = $request->file('logo')->store('hotel-logos', 'public');
        }

        $covers = is_array($hotel->cover_images) ? $hotel->cover_images : [];
        $coversChanged = false;

        if (! empty($validated['removed_covers'])) {
            foreach ($validated['removed_covers'] as $removedPath) {
                $covers = array_values(array_filter($covers, fn ($p) => $p !== $removedPath));
                if (str_starts_with($removedPath, 'hotel-covers/') && Storage::disk('public')->exists($removedPath)) {
                    Storage::disk('public')->delete($removedPath);
                }
            }
            $coversChanged = true;
        }

        if ($request->hasFile('cover_photo')) {
            $covers[] = $request->file('cover_photo')->store('hotel-covers', 'public');
            $coversChanged = true;
        }

        if ($request->hasFile('cover_photos')) {
            foreach ($request->file('cover_photos') as $photo) {
                $covers[] = $photo->store('hotel-covers', 'public');
            }
            $coversChanged = true;
        }

        if ($request->hasFile('cover_video')) {
            $covers[] = $request->file('cover_video')->store('hotel-covers', 'public');
            $coversChanged = true;
        }

        if ($coversChanged) {
            $updateData['cover_images'] = array_slice(array_values($covers), -6);
        }

        $hotel->update($updateData);

        Log::create([
            'user_id' => auth()->id(),
            'log' => "Updated branding, payment gateway, and SMS integration settings for {$hotel->name}",
        ]);

        return back()->with('success', "Property branding & integration settings updated for {$hotel->name}.");
    }

    public function storePromoCode(Request $request)
    {
        $this->authorizeHotelSettings();
        $hotel = auth()->user()?->currentHotel ?: Hotel::firstOrFail();

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'room_type_id' => ['nullable', 'integer', 'exists:room_types,id'],
            'discount_type' => ['required', 'in:percent,fixed'],
            'discount_value' => ['required', 'numeric', 'min:0.01'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'expires_at' => ['nullable', 'date'],
        ]);

        $code = strtoupper(trim($validated['code']));
        $roomTypeId = ! empty($validated['room_type_id']) ? (int) $validated['room_type_id'] : null;

        \App\Models\PromoCode::updateOrCreate(
            ['hotel_id' => $hotel->id, 'code' => $code],
            [
                'room_type_id' => $roomTypeId,
                'discount_type' => $validated['discount_type'],
                'discount_value' => number_format((float) $validated['discount_value'], 2, '.', ''),
                'min_order_amount' => number_format((float) ($validated['min_order_amount'] ?? 0), 2, '.', ''),
                'max_uses' => $validated['max_uses'] ?? null,
                'expires_at' => $validated['expires_at'] ?? null,
                'is_active' => true,
            ]
        );

        return back()->with('success', "Promo code '{$code}' saved.");
    }

    public function destroyPromoCode(\App\Models\PromoCode $promoCode)
    {
        $this->authorizeHotelSettings();
        $code = $promoCode->code;
        $promoCode->delete();

        return back()->with('success', "Promo code '{$code}' deleted.");
    }
}
