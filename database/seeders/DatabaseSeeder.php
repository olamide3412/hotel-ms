<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            HotelSeeder::class,
            PosSeeder::class,
            KitchenSeeder::class,
            InventorySeeder::class,
            HrSeeder::class,
            PayrollSeeder::class,
            ExpenseSeeder::class,
        ]);
    }
}
