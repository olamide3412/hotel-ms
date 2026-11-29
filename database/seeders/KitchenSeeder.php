<?php

namespace Database\Seeders;

use App\Models\Hotel;
use App\Models\KitchenStation;
use App\Models\MenuItem;
use Illuminate\Database\Seeder;

class KitchenSeeder extends Seeder
{
    public function run(): void
    {
        $hotel = Hotel::first();
        if (!$hotel) return;

        // 1. Hot Kitchen (Soups, Swallows, Rice)
        $hotKitchen = KitchenStation::firstOrCreate(
            ['hotel_id' => $hotel->id, 'slug' => 'hot-kitchen'],
            ['name' => 'Hot Kitchen / Swallows', 'sort_order' => 1, 'is_active' => true]
        );

        // 2. Grill & BBQ Station (Asun, Suya, Grills)
        $grillStation = KitchenStation::firstOrCreate(
            ['hotel_id' => $hotel->id, 'slug' => 'grill-station'],
            ['name' => 'Grill & Suya Station', 'sort_order' => 2, 'is_active' => true]
        );

        // 3. Bar & Beverage Counter
        $barStation = KitchenStation::firstOrCreate(
            ['hotel_id' => $hotel->id, 'slug' => 'bar-counter'],
            ['name' => 'Bar & Beverage Counter', 'sort_order' => 3, 'is_active' => true]
        );

        // Attach menu items to stations
        $hotItems = MenuItem::where(function ($q) {
            $q->where('name', 'like', '%Soup%')
              ->orWhere('name', 'like', '%Rice%')
              ->orWhere('name', 'like', '%Yam%');
        })->get();

        foreach ($hotItems as $item) {
            $item->stations()->syncWithoutDetaching([$hotKitchen->id]);
        }

        $grillItems = MenuItem::where(function ($q) {
            $q->where('name', 'like', '%Asun%')
              ->orWhere('name', 'like', '%Suya%')
              ->orWhere('name', 'like', '%Wings%')
              ->orWhere('name', 'like', '%Grill%');
        })->get();

        foreach ($grillItems as $item) {
            $item->stations()->syncWithoutDetaching([$grillStation->id]);
        }

        $drinkItems = MenuItem::where(function ($q) {
            $q->where('name', 'like', '%Heineken%')
              ->orWhere('name', 'like', '%Guinness%')
              ->orWhere('name', 'like', '%Chapman%')
              ->orWhere('name', 'like', '%Drink%');
        })->get();

        foreach ($drinkItems as $item) {
            $item->stations()->syncWithoutDetaching([$barStation->id]);
        }
    }
}
