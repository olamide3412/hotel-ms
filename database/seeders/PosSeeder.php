<?php

namespace Database\Seeders;

use App\Enums\PosOutletTypeEnum;
use App\Enums\PosTableStatusEnum;
use App\Models\Hotel;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\PosOutlet;
use App\Models\PosTable;
use Illuminate\Database\Seeder;

class PosSeeder extends Seeder
{
    public function run(): void
    {
        $hotel = Hotel::first();
        if (!$hotel) return;

        // 1. Main Restaurant
        $restaurant = PosOutlet::firstOrCreate(
            ['hotel_id' => $hotel->id, 'name' => 'Main Restaurant'],
            ['type' => PosOutletTypeEnum::Restaurant->value, 'is_active' => true]
        );

        // Tables for Restaurant
        for ($i = 1; $i <= 8; $i++) {
            PosTable::firstOrCreate(
                ['pos_outlet_id' => $restaurant->id, 'label' => sprintf("T-%02d", $i)],
                ['capacity' => $i <= 4 ? 4 : 6, 'status' => PosTableStatusEnum::Free->value]
            );
        }

        // Restaurant Categories & Items
        $catBreakfast = MenuCategory::firstOrCreate(
            ['pos_outlet_id' => $restaurant->id, 'name' => 'Breakfast & Starters'],
            ['sort_order' => 1]
        );

        MenuItem::firstOrCreate(
            ['menu_category_id' => $catBreakfast->id, 'name' => 'Boiled Yam & Spicy Egg Sauce'],
            ['description' => 'White yam served with fried eggs, peppers and onions', 'price' => 6500.00]
        );
        MenuItem::firstOrCreate(
            ['menu_category_id' => $catBreakfast->id, 'name' => 'Fresh Catfish Pepper Soup'],
            ['description' => 'Spiced local catfish in aromatic herbs and scent leaves', 'price' => 8000.00]
        );
        MenuItem::firstOrCreate(
            ['menu_category_id' => $catBreakfast->id, 'name' => 'Goat Meat Pepper Soup'],
            ['description' => 'Tender goat meat cubes in rich herbal broth', 'price' => 7500.00]
        );

        $catSoups = MenuCategory::firstOrCreate(
            ['pos_outlet_id' => $restaurant->id, 'name' => 'Traditional Soups & Swallows'],
            ['sort_order' => 2]
        );

        MenuItem::firstOrCreate(
            ['menu_category_id' => $catSoups->id, 'name' => 'Pounded Yam & Egusi with Assorted Meat'],
            ['description' => 'Melon seed soup with shaki, beef, pomo and stockfish, served with smooth pounded yam', 'price' => 9500.00]
        );
        MenuItem::firstOrCreate(
            ['menu_category_id' => $catSoups->id, 'name' => 'Seafood Okro & Semovita'],
            ['description' => 'Crabs, jumbo prawns, fresh fish in rich diced okro broth', 'price' => 14000.00]
        );
        MenuItem::firstOrCreate(
            ['menu_category_id' => $catSoups->id, 'name' => 'Afang Soup with Goat Meat & Eba'],
            ['description' => 'Calabar delicacy with shredded afang leaves, dried fish and goat meat', 'price' => 11000.00]
        );

        $catRice = MenuCategory::firstOrCreate(
            ['pos_outlet_id' => $restaurant->id, 'name' => 'Rice & Specialties'],
            ['sort_order' => 3]
        );

        MenuItem::firstOrCreate(
            ['menu_category_id' => $catRice->id, 'name' => 'Native Smoky Jollof Rice with Grilled Chicken'],
            ['description' => 'Firewood aroma party jollof with dodo and 1/4 grilled chicken', 'price' => 8500.00]
        );
        MenuItem::firstOrCreate(
            ['menu_category_id' => $catRice->id, 'name' => 'Special Fried Rice with Jumbo Tiger Prawns'],
            ['description' => 'Wok fried rice with mixed veggies and butter garlic prawns', 'price' => 12500.00]
        );
        MenuItem::firstOrCreate(
            ['menu_category_id' => $catRice->id, 'name' => 'Ofada Rice & Ayamase (Designer Stew)'],
            ['description' => 'Local unpolished rice served with green pepper bleached palm oil sauce and boiled egg', 'price' => 9000.00]
        );

        // 2. Poolside Bar & Lounge
        $bar = PosOutlet::firstOrCreate(
            ['hotel_id' => $hotel->id, 'name' => 'Poolside Bar & Lounge'],
            ['type' => PosOutletTypeEnum::Bar->value, 'is_active' => true]
        );

        // Tables for Bar
        for ($i = 1; $i <= 6; $i++) {
            PosTable::firstOrCreate(
                ['pos_outlet_id' => $bar->id, 'label' => sprintf("P-%02d", $i)],
                ['capacity' => 4, 'status' => PosTableStatusEnum::Free->value]
            );
        }
        PosTable::firstOrCreate(
            ['pos_outlet_id' => $bar->id, 'label' => 'VIP Lounge 1'],
            ['capacity' => 8, 'status' => PosTableStatusEnum::Free->value]
        );
        PosTable::firstOrCreate(
            ['pos_outlet_id' => $bar->id, 'label' => 'VIP Lounge 2'],
            ['capacity' => 8, 'status' => PosTableStatusEnum::Free->value]
        );

        // Bar Categories & Items
        $catGrills = MenuCategory::firstOrCreate(
            ['pos_outlet_id' => $bar->id, 'name' => 'Grills & Finger Foods'],
            ['sort_order' => 1]
        );

        MenuItem::firstOrCreate(
            ['menu_category_id' => $catGrills->id, 'name' => 'Spicy Peppered Asun'],
            ['description' => 'Smoked and chopped goat meat sautéed with habanero peppers and onions', 'price' => 7500.00]
        );
        MenuItem::firstOrCreate(
            ['menu_category_id' => $catGrills->id, 'name' => 'Beef Suya Platter'],
            ['description' => 'Authentic spiced beef skewers served with sliced red onions and tomatoes', 'price' => 6000.00]
        );
        MenuItem::firstOrCreate(
            ['menu_category_id' => $catGrills->id, 'name' => 'Crispy BBQ Chicken Wings (6 pcs)'],
            ['description' => 'Glazed with signature spicy barbecue sauce', 'price' => 6500.00]
        );

        $catDrinks = MenuCategory::firstOrCreate(
            ['pos_outlet_id' => $bar->id, 'name' => 'Cold Beers & Ciders'],
            ['sort_order' => 2]
        );

        MenuItem::firstOrCreate(
            ['menu_category_id' => $catDrinks->id, 'name' => 'Heineken Lager (Bottle 600ml)'],
            ['price' => 2500.00]
        );
        MenuItem::firstOrCreate(
            ['menu_category_id' => $catDrinks->id, 'name' => 'Guinness Foreign Extra Stout'],
            ['price' => 2500.00]
        );
        MenuItem::firstOrCreate(
            ['menu_category_id' => $catDrinks->id, 'name' => 'Classic Chapman Drink'],
            ['description' => 'Angostura bitters, Fanta, Sprite, cucumber and lemon slice', 'price' => 4000.00]
        );

        // 3. Room Service Outlet
        PosOutlet::firstOrCreate(
            ['hotel_id' => $hotel->id, 'name' => 'In-Room Dining'],
            ['type' => PosOutletTypeEnum::RoomService->value, 'is_active' => true]
        );
    }
}
