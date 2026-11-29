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
        if (auth()->user()?->role !== RoleEnums::SuperAdministrator->value) {
            abort(403, 'Unauthorized access. Only Super Administrators can modify global system settings.');
        }
    }

    private function authorizeHotelSettings(): void
    {
        $role = auth()->user()?->role;
        if (! in_array($role, [RoleEnums::SuperAdministrator->value, RoleEnums::HotelManager->value], true)) {
            abort(403, 'Unauthorized access. Only Super Administrators or Hotel Managers can modify property settings.');
        }
    }

    public function index()
    {
        $user = auth()->user();
        if (! $user || ! in_array($user->role, [
            RoleEnums::Administrator->value,
            RoleEnums::SuperAdministrator->value,
            RoleEnums::HotelManager->value,
            RoleEnums::Staff->value,
        ], true)) {
            abort(403, 'Unauthorized access.');
        }

        $hotel = $user->currentHotel ?: Hotel::first();
        $settings = Setting::pluck('value', 'key')->all();
        $isSuperAdmin = $user->role === RoleEnums::SuperAdministrator->value;
        $canManageHotel = in_array($user->role, [
            RoleEnums::SuperAdministrator->value,
            RoleEnums::HotelManager->value,
        ], true);

        $gwConfig = $hotel?->payment_gateway_config ?? [];
        $smsConfig = $hotel?->sms_config ?? [];

        return Inertia::render('Admin/Settings/Index', [
            'settings' => $settings,
            'isSuperAdmin' => $isSuperAdmin,
            'canManageHotel' => $canManageHotel,
            'hotel' => $hotel ? [
                'id' => $hotel->id,
                'name' => $hotel->name,
                'logo_path' => $hotel->logo_path,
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

        $hotel->update($updateData);

        Log::create([
            'user_id' => auth()->id(),
            'log' => "Updated branding, payment gateway, and SMS integration settings for {$hotel->name}",
        ]);

        return back()->with('success', "Property branding & integration settings updated for {$hotel->name}.");
    }
}
