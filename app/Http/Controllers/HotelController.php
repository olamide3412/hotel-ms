<?php

namespace App\Http\Controllers;

use App\Models\Hotel;
use App\Models\Room;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class HotelController extends Controller
{
    public function index(Request $request)
    {
        $query = Hotel::query()->withCount(['rooms', 'roomTypes', 'users']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('slug', 'like', "%{$search}%")
                  ->orWhere('address', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('tax_id', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $isActive = $request->status === 'active';
            $query->where('is_active', $isActive);
        }

        $hotels = $query->latest()->paginate(10)->withQueryString();

        $stats = [
            'total_branches' => Hotel::count(),
            'active_branches' => Hotel::where('is_active', true)->count(),
            'total_rooms' => Room::withoutGlobalScopes()->count(),
            'total_staff' => User::count(),
        ];

        return Inertia::render('Admin/Hotels/Index', [
            'hotels' => $hotels,
            'filters' => $request->only(['search', 'status']),
            'stats' => $stats,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'unique:hotels,slug'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'tax_id' => ['nullable', 'string', 'max:100'],
            'currency_code' => ['nullable', 'string', 'max:10'],
            'vat_rate_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'service_charge_rate_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'consumption_tax_rate_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'invoice_prefix' => ['nullable', 'string', 'max:20'],
            'reservation_prefix' => ['nullable', 'string', 'max:20'],
            'timezone' => ['nullable', 'string', 'max:50'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $baseSlug = !empty($validated['slug']) ? Str::slug($validated['slug']) : Str::slug($validated['name']);
        $slug = $baseSlug;
        $counter = 1;
        while (Hotel::where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}-{$counter}";
            $counter++;
        }

        $vatPercent = $validated['vat_rate_percent'] ?? 7.5;
        $servicePercent = $validated['service_charge_rate_percent'] ?? 10.0;
        $consumptionPercent = $validated['consumption_tax_rate_percent'] ?? 5.0;

        $prefixBase = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $validated['name']), 0, 3));
        if (empty($prefixBase)) {
            $prefixBase = 'HTL';
        }

        $hotel = Hotel::create([
            'name' => $validated['name'],
            'slug' => $slug,
            'address' => $validated['address'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'tax_id' => $validated['tax_id'] ?? null,
            'currency_code' => $validated['currency_code'] ?? 'NGN',
            'vat_rate_bps' => (int) round($vatPercent * 100),
            'service_charge_rate_bps' => (int) round($servicePercent * 100),
            'consumption_tax_rate_bps' => (int) round($consumptionPercent * 100),
            'invoice_prefix' => !empty($validated['invoice_prefix']) ? $validated['invoice_prefix'] : "{$prefixBase}-INV-",
            'reservation_prefix' => !empty($validated['reservation_prefix']) ? $validated['reservation_prefix'] : "{$prefixBase}-RES-",
            'timezone' => $validated['timezone'] ?? 'Africa/Lagos',
            'is_active' => $request->has('is_active') ? (bool) $request->is_active : true,
        ]);

        $this->provisionDefaultBranchData($hotel);

        if (function_exists('log_new')) {
            log_new("Created new hotel branch: {$hotel->name} ({$hotel->slug})");
        }

        return redirect()->route('admin.hotels.index')->with('success', "Branch '{$hotel->name}' successfully created with initial departments.");
    }

    protected function provisionDefaultBranchData(Hotel $hotel): void
    {
        $defaultDepartments = [
            ['name' => 'Front Office', 'description' => 'Guest check-in, reception, concierge, room reservations and guest experience desk.'],
            ['name' => 'Food & Beverage', 'description' => 'Restaurant dining, cocktail bar, poolside lounge, banquet catering, and room service.'],
            ['name' => 'Housekeeping & Laundry', 'description' => 'Guest room sanitation, linen change, public area hygiene, and guest laundry services.'],
            ['name' => 'Maintenance & Engineering', 'description' => 'Diesel generator management, HVAC air conditioning, plumbing, and electrical installations.'],
            ['name' => 'Security & Safety', 'description' => 'CCTV monitoring, access control, perimeter patrols, vehicle screening, and fire safety.'],
            ['name' => 'Finance & Procurement', 'description' => 'Night audit, cash reconciliations, inventory stores control, and vendor payments.'],
            ['name' => 'Human Resources & Admin', 'description' => 'Staff welfare, shift rostering, attendance roll-call, payroll, and statutory pension compliance.'],
        ];

        foreach ($defaultDepartments as $dept) {
            \App\Models\Department::withoutGlobalScope('hotel')->firstOrCreate(
                ['hotel_id' => $hotel->id, 'name' => $dept['name']],
                ['description' => $dept['description']]
            );
        }

        \App\Models\PayrollSetting::withoutGlobalScope('hotel')->firstOrCreate(
            ['hotel_id' => $hotel->id],
            [
                'paye_bands' => \App\Actions\Payroll\ComputeTaxAndPensionAction::defaultPayeBands(),
                'consolidated_relief_allowance_rule' => [
                    'fixed_annual' => 200000.00,
                    'fixed_annual_kobo' => 20000000,
                    'gross_percentage_part1' => 1.0,
                    'gross_percentage_part2' => 20.0,
                ],
                'pension_employee_rate_bps' => 800,
                'pension_employer_rate_bps' => 1000,
                'nhf_rate_bps' => null,
                'effective_from' => \Carbon\Carbon::now()->startOfYear()->toDateString(),
            ]
        );
    }

    public function update(Request $request, Hotel $hotel)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', Rule::unique('hotels', 'slug')->ignore($hotel->id)],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'tax_id' => ['nullable', 'string', 'max:100'],
            'currency_code' => ['nullable', 'string', 'max:10'],
            'vat_rate_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'service_charge_rate_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'consumption_tax_rate_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'invoice_prefix' => ['nullable', 'string', 'max:20'],
            'reservation_prefix' => ['nullable', 'string', 'max:20'],
            'timezone' => ['nullable', 'string', 'max:50'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $vatPercent = $validated['vat_rate_percent'] ?? ($hotel->vat_rate_bps / 100);
        $servicePercent = $validated['service_charge_rate_percent'] ?? ($hotel->service_charge_rate_bps / 100);
        $consumptionPercent = $validated['consumption_tax_rate_percent'] ?? ($hotel->consumption_tax_rate_bps / 100);

        $slug = !empty($validated['slug']) ? Str::slug($validated['slug']) : $hotel->slug;

        $hotel->update([
            'name' => $validated['name'],
            'slug' => $slug,
            'address' => $validated['address'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'tax_id' => $validated['tax_id'] ?? null,
            'currency_code' => $validated['currency_code'] ?? $hotel->currency_code,
            'vat_rate_bps' => (int) round($vatPercent * 100),
            'service_charge_rate_bps' => (int) round($servicePercent * 100),
            'consumption_tax_rate_bps' => (int) round($consumptionPercent * 100),
            'invoice_prefix' => $validated['invoice_prefix'] ?? $hotel->invoice_prefix,
            'reservation_prefix' => $validated['reservation_prefix'] ?? $hotel->reservation_prefix,
            'timezone' => $validated['timezone'] ?? $hotel->timezone,
            'is_active' => $request->has('is_active') ? (bool) $request->is_active : $hotel->is_active,
        ]);

        if (function_exists('log_new')) {
            log_new("Updated hotel branch: {$hotel->name}");
        }

        return redirect()->route('admin.hotels.index')->with('success', "Branch '{$hotel->name}' successfully updated.");
    }

    public function toggleStatus(Hotel $hotel)
    {
        $hotel->update(['is_active' => !$hotel->is_active]);

        $statusLabel = $hotel->is_active ? 'enabled' : 'disabled';
        if (function_exists('log_new')) {
            log_new("Changed status of branch '{$hotel->name}' to {$statusLabel}");
        }

        return back()->with('success', "Branch '{$hotel->name}' is now {$statusLabel}.");
    }
}
