<?php

namespace Database\Seeders;

use App\Enums\ExpenseCategoryEnum;
use App\Models\Expense;
use App\Models\Hotel;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class ExpenseSeeder extends Seeder
{
    public function run(): void
    {
        $hotel = Hotel::first();
        if (! $hotel) {
            return;
        }

        $admin = User::first();

        $expenses = [
            [
                'category' => ExpenseCategoryEnum::GeneratorDiesel,
                'title' => 'AGO Diesel fuel supply 1,500L (Perkins 250kVA)',
                'amount' => 1875000.00, // ₦1,875,000.00 (@ ₦1,250/L)
                'date' => Carbon::now()->subDays(12)->toDateString(),
                'payment_method' => 'bank_transfer',
                'vendor' => 'TotalEnergies Marketing Nigeria Plc',
                'receipt_reference' => 'TOT-LAG-2026-8812',
                'notes' => 'Bulk diesel delivery for primary 250kVA & 150kVA generators.',
            ],
            [
                'category' => ExpenseCategoryEnum::WaterBorehole,
                'title' => 'Borehole Submersible Pump Servicing & Water Treatment Chemicals',
                'amount' => 380000.00, // ₦380,000.00
                'date' => Carbon::now()->subDays(10)->toDateString(),
                'payment_method' => 'bank_transfer',
                'vendor' => 'Lekki Water Engineering Solutions',
                'receipt_reference' => 'LWES-2026-041',
                'notes' => 'Chlorination dosing, sand bed filtration backwash and pump impeller servicing.',
            ],
            [
                'category' => ExpenseCategoryEnum::WasteDisposal,
                'title' => 'LAWMA Commercial Waste Collection Monthly Levy',
                'amount' => 120000.00, // ₦120,000.00
                'date' => Carbon::now()->subDays(8)->toDateString(),
                'payment_method' => 'bank_transfer',
                'vendor' => 'Lagos Waste Management Authority (LAWMA)',
                'receipt_reference' => 'LAWMA-ETI-OSA-2026-90',
                'notes' => 'Commercial hospitality premises monthly waste disposal tariff.',
            ],
            [
                'category' => ExpenseCategoryEnum::Security,
                'title' => 'Halogen Security Guards Contract (8 Guards, Day & Night Shift)',
                'amount' => 640000.00, // ₦640,000.00
                'date' => Carbon::now()->subDays(6)->toDateString(),
                'payment_method' => 'bank_transfer',
                'vendor' => 'Halogen Group Nigeria Ltd',
                'receipt_reference' => 'HAL-SEC-2026-0922',
                'notes' => 'Monthly armed & unarmed security guard deployment and perimeter surveillance.',
            ],
            [
                'category' => ExpenseCategoryEnum::FoodProvisions,
                'title' => 'Mile 12 Market Fresh Kitchen Provisions (Meat, Fish, Vegetables)',
                'amount' => 450000.00, // ₦450,000.00
                'date' => Carbon::now()->subDays(4)->toDateString(),
                'payment_method' => 'cash',
                'vendor' => 'Mile 12 Fresh Produce Suppliers',
                'receipt_reference' => 'M12-VND-0881',
                'notes' => 'Restocking kitchen dry & cold stores: beef, croaker fish, scotch bonnets, tomatoes.',
            ],
            [
                'category' => ExpenseCategoryEnum::RepairsMaintenance,
                'title' => 'Air Conditioning Repairs & Gas Recharge (Room 201, 204 & Bar)',
                'amount' => 175000.00, // ₦175,000.00
                'date' => Carbon::now()->subDays(2)->toDateString(),
                'payment_method' => 'bank_transfer',
                'vendor' => 'CoolTech HVAC Solutions Ikeja',
                'receipt_reference' => 'CT-INV-4410',
                'notes' => 'R410A gas refill and capacitor replacement on 3 split AC units.',
            ],
            [
                'category' => ExpenseCategoryEnum::StaffWelfare,
                'title' => 'Staff Canteen Daily Lunch Catering & Welfare Subsidy',
                'amount' => 195000.00, // ₦195,000.00
                'date' => Carbon::now()->subDays(1)->toDateString(),
                'payment_method' => 'bank_transfer',
                'vendor' => 'Mama Put Enterprise Lekki',
                'receipt_reference' => 'MP-WEL-2026-11',
                'notes' => 'Bi-weekly meal provision for housekeeping, front desk, and kitchen shift staff.',
            ],
            [
                'category' => ExpenseCategoryEnum::Utilities,
                'title' => 'Eko Electricity Distribution (EKEDC) Band A Prepaid Token & MTN Fiber',
                'amount' => 850000.00, // ₦850,000.00
                'date' => Carbon::now()->toDateString(),
                'payment_method' => 'bank_transfer',
                'vendor' => 'EKEDC & MTN Business',
                'receipt_reference' => 'EK-MTR-881920-01',
                'notes' => 'Commercial maximum demand meter units recharge and dedicated 50Mbps fiber uplink.',
            ],
        ];

        foreach ($expenses as $data) {
            Expense::firstOrCreate(
                [
                    'hotel_id' => $hotel->id,
                    'receipt_reference' => $data['receipt_reference'],
                ],
                array_merge($data, [
                    'hotel_id' => $hotel->id,
                    'recorded_by' => $admin?->id,
                ])
            );
        }
    }
}
