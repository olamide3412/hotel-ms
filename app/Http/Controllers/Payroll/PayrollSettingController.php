<?php

namespace App\Http\Controllers\Payroll;

use App\Actions\Payroll\ComputeTaxAndPensionAction;
use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\PayrollSetting;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PayrollSettingController extends Controller
{
    public function index()
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $setting = PayrollSetting::where('hotel_id', $hotel->id)
            ->latest('effective_from')
            ->first();

        if (!$setting) {
            $setting = PayrollSetting::create([
                'hotel_id' => $hotel->id,
                'paye_bands' => ComputeTaxAndPensionAction::defaultPayeBands(),
                'consolidated_relief_allowance_rule' => [
                    'fixed_annual' => 200000.00, // ₦200,000
                    'fixed_annual_kobo' => 20000000,
                    'gross_percentage_part1' => 1.0,
                    'gross_percentage_part2' => 20.0,
                ],
                'pension_employee_rate_bps' => 800,
                'pension_employer_rate_bps' => 1000,
                'nhf_rate_bps' => null,
                'effective_from' => Carbon::now()->startOfYear()->toDateString(),
            ]);
        }

        return Inertia::render('Payroll/Settings/Index', [
            'setting' => $setting,
        ]);
    }

    public function update(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $validated = $request->validate([
            'pension_employee_rate_bps' => 'required|integer|min:0|max:5000',
            'pension_employer_rate_bps' => 'required|integer|min:0|max:5000',
            'nhf_rate_bps' => 'nullable|integer|min:0|max:1000',
            'paye_bands' => 'required|array',
            'paye_bands.*.name' => 'required|string|max:100',
            'paye_bands.*.rate_percentage' => 'required|numeric|min:0|max:100',
            'paye_bands.*.monthly_limit' => 'nullable|numeric|min:0',
            'paye_bands.*.monthly_limit_kobo' => 'nullable|numeric|min:0',
        ]);

        $setting = PayrollSetting::where('hotel_id', $hotel->id)->latest('effective_from')->first();
        if ($setting) {
            $setting->update([
                'pension_employee_rate_bps' => $validated['pension_employee_rate_bps'],
                'pension_employer_rate_bps' => $validated['pension_employer_rate_bps'],
                'nhf_rate_bps' => $validated['nhf_rate_bps'] ?? null,
                'paye_bands' => $validated['paye_bands'],
            ]);
        }

        return back()->with('success', 'Payroll statutory tax bands and pension settings updated successfully.');
    }
}
