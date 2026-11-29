<?php

namespace Database\Seeders;

use App\Actions\Inventory\CreatePurchaseOrderAction;
use App\Actions\Inventory\ReceivePurchaseOrderAction;
use App\Enums\PurchaseOrderStatusEnum;
use App\Enums\StockAdjustmentTypeEnum;
use App\Enums\StockUnitEnum;
use App\Models\Hotel;
use App\Models\StockAdjustment;
use App\Models\StockCategory;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class InventorySeeder extends Seeder
{
    public function run(): void
    {
        $hotel = Hotel::first();
        if (!$hotel) return;

        $admin = User::first();

        // 1. Stock Categories
        $catFood = StockCategory::firstOrCreate(
            ['hotel_id' => $hotel->id, 'name' => 'Food & Dry Provisions'],
            ['description' => 'Grains, flours, oils, spices, and non-perishable pantry essentials.']
        );

        $catMeat = StockCategory::firstOrCreate(
            ['hotel_id' => $hotel->id, 'name' => 'Fresh Proteins & Butchery'],
            ['description' => 'Catfish, goat meat for asun, beef, chicken, and seafood.']
        );

        $catBeverage = StockCategory::firstOrCreate(
            ['hotel_id' => $hotel->id, 'name' => 'Bar & Beverages'],
            ['description' => 'Draft and bottled beers, soft drinks, spirits, and cocktail mixes.']
        );

        $catHousekeeping = StockCategory::firstOrCreate(
            ['hotel_id' => $hotel->id, 'name' => 'Housekeeping & Laundry'],
            ['description' => 'Bed linens, bath towels, detergents, sanitizers, and room cleaning chemicals.']
        );

        $catAmenities = StockCategory::firstOrCreate(
            ['hotel_id' => $hotel->id, 'name' => 'Guest Amenities & Toiletries'],
            ['description' => 'Dental kits, bath soaps, vanity packs, shampoo, and slippers.']
        );

        // 2. Suppliers
        $supFood = Supplier::firstOrCreate(
            ['hotel_id' => $hotel->id, 'name' => 'Lagos Wholesale Foods Ltd'],
            [
                'contact_person' => 'Alhaji Musa Garba',
                'phone' => '+2348031112233',
                'email' => 'orders@lagoswholesalefoods.ng',
                'address' => 'Mile 12 Market Complex, Kosofe, Lagos',
                'payment_terms' => 'Net 14 Days',
                'is_active' => true,
            ]
        );

        $supBeverage = Supplier::firstOrCreate(
            ['hotel_id' => $hotel->id, 'name' => 'Eko Beverage & Breweries Distributor'],
            [
                'contact_person' => 'Mr. Femi Adeleke',
                'phone' => '+2348023334455',
                'email' => 'distribution@ekobev.ng',
                'address' => 'Plot 8, Commercial Avenue, Ikeja, Lagos',
                'payment_terms' => 'Net 30 Days',
                'is_active' => true,
            ]
        );

        $supClean = Supplier::firstOrCreate(
            ['hotel_id' => $hotel->id, 'name' => 'CleanCare Hospitality Supplies Nigeria'],
            [
                'contact_person' => 'Mrs. Ngozi Okeke',
                'phone' => '+2348055556677',
                'email' => 'sales@cleancare.com.ng',
                'address' => 'Block B, Trade Fair Complex, Badagry Expressway, Lagos',
                'payment_terms' => 'Cash on Delivery',
                'is_active' => true,
            ]
        );

        // 3. Stock Items
        $items = [
            [
                'category_id' => $catFood->id,
                'name' => 'Royal Parboiled Rice (50kg Bag)',
                'sku' => 'FOOD-RICE-50KG',
                'unit' => StockUnitEnum::Pack,
                'reorder_level' => 5,
                'current_quantity' => 18,
                'cost_per_unit' => 85000.00, // ₦85,000
            ],
            [
                'category_id' => $catMeat->id,
                'name' => 'Fresh Catfish (Live/Cleaned)',
                'sku' => 'FOOD-FISH-CAT',
                'unit' => StockUnitEnum::Kg,
                'reorder_level' => 15,
                'current_quantity' => 4.5, // LOW STOCK TRIGGER (< 15 kg)
                'cost_per_unit' => 3800.00, // ₦3,800
            ],
            [
                'category_id' => $catMeat->id,
                'name' => 'Goat Meat Cuts (for Pepper Soup & Asun)',
                'sku' => 'FOOD-MEAT-GOAT',
                'unit' => StockUnitEnum::Kg,
                'reorder_level' => 10,
                'current_quantity' => 25,
                'cost_per_unit' => 5200.00, // ₦5,200
            ],
            [
                'category_id' => $catBeverage->id,
                'name' => 'Heineken Lager Beer (Carton 24x330ml)',
                'sku' => 'BEV-BEER-HNKN',
                'unit' => StockUnitEnum::Carton,
                'reorder_level' => 10,
                'current_quantity' => 28,
                'cost_per_unit' => 17500.00, // ₦17,500
            ],
            [
                'category_id' => $catBeverage->id,
                'name' => 'Chapman Angostura & Syrup Base (5L)',
                'sku' => 'BEV-MIX-CHAPMAN',
                'unit' => StockUnitEnum::Litre,
                'reorder_level' => 6,
                'current_quantity' => 2.0, // LOW STOCK TRIGGER (< 6 Litres)
                'cost_per_unit' => 14000.00, // ₦14,000
            ],
            [
                'category_id' => $catHousekeeping->id,
                'name' => 'Luxury Cotton Bath Towels (White)',
                'sku' => 'HK-LINEN-TOWL',
                'unit' => StockUnitEnum::Pcs,
                'reorder_level' => 25,
                'current_quantity' => 75,
                'cost_per_unit' => 4500.00, // ₦4,500
            ],
            [
                'category_id' => $catAmenities->id,
                'name' => 'Guest Sanitized Slippers',
                'sku' => 'AMN-SLIP-01',
                'unit' => StockUnitEnum::Pcs,
                'reorder_level' => 40,
                'current_quantity' => 120,
                'cost_per_unit' => 650.00, // ₦650
            ],
            [
                'category_id' => $catHousekeeping->id,
                'name' => 'Industrial Floor Disinfectant (20L Drum)',
                'sku' => 'HK-CHEM-DRUM',
                'unit' => StockUnitEnum::Litre,
                'reorder_level' => 3,
                'current_quantity' => 6,
                'cost_per_unit' => 22000.00, // ₦22,000
            ],
        ];

        $createdItems = [];
        foreach ($items as $data) {
            $item = StockItem::firstOrCreate(
                ['hotel_id' => $hotel->id, 'sku' => $data['sku']],
                [
                    'stock_category_id' => $data['category_id'],
                    'name' => $data['name'],
                    'unit' => $data['unit'],
                    'reorder_level' => $data['reorder_level'],
                    'current_quantity' => $data['current_quantity'],
                    'cost_per_unit' => $data['cost_per_unit'],
                    'is_active' => true,
                ]
            );
            $createdItems[$data['sku']] = $item;
        }

        // 4. Sample Seed Purchase Orders
        // Historical Received PO
        if (isset($createdItems['FOOD-RICE-50KG'])) {
            $poAction = app(CreatePurchaseOrderAction::class);
            $receiveAction = app(ReceivePurchaseOrderAction::class);

            $po1 = $poAction->execute(
                supplier: $supFood,
                items: [
                    [
                        'stock_item_id' => $createdItems['FOOD-RICE-50KG']->id,
                        'quantity' => 10,
                        'unit_cost' => 85000.00,
                    ],
                ],
                notes: 'Delivered and verified at store room dock.',
                orderedBy: $admin?->id,
                markOrdered: true
            );

            // Receive it
            $receiveAction->execute($po1, $admin?->id);
        }

        // Active In-Transit PO
        if (isset($createdItems['BEV-BEER-HNKN']) && isset($createdItems['BEV-MIX-CHAPMAN'])) {
            $poAction = app(CreatePurchaseOrderAction::class);
            $poAction->execute(
                supplier: $supBeverage,
                items: [
                    [
                        'stock_item_id' => $createdItems['BEV-BEER-HNKN']->id,
                        'quantity' => 15,
                        'unit_cost' => 17500.00,
                    ],
                    [
                        'stock_item_id' => $createdItems['BEV-MIX-CHAPMAN']->id,
                        'quantity' => 5,
                        'unit_cost' => 14000.00,
                    ],
                ],
                notes: 'Urgent restocking for weekend poolside bar operations.',
                orderedBy: $admin?->id,
                markOrdered: true
            );
        }
    }
}
