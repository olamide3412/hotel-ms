<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('floors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->cascadeOnDelete();
            $table->string('name', 50);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['hotel_id', 'name']);
            $table->index(['hotel_id', 'sort_order']);
        });

        Schema::table('rooms', function (Blueprint $table) {
            $table->foreignId('floor_id')
                ->nullable()
                ->after('room_type_id')
                ->constrained('floors')
                ->nullOnDelete();
        });

        // Safely backfill existing rooms.floor strings into branch-scoped floors records
        $existingPairs = DB::table('rooms')
            ->select('hotel_id', 'floor')
            ->whereNotNull('hotel_id')
            ->whereNotNull('floor')
            ->where('floor', '!=', '')
            ->distinct()
            ->orderBy('hotel_id')
            ->orderBy('floor')
            ->get();

        $now = now();
        $orderPerHotel = [];

        foreach ($existingPairs as $pair) {
            $hotelId = (int) $pair->hotel_id;
            $rawFloor = trim((string) $pair->floor);
            if ($rawFloor === '') {
                continue;
            }

            $order = $orderPerHotel[$hotelId] ?? 0;
            $orderPerHotel[$hotelId] = $order + 1;

            $floorId = DB::table('floors')->insertGetId([
                'hotel_id' => $hotelId,
                'name' => $rawFloor,
                'sort_order' => is_numeric($rawFloor) ? (int) $rawFloor : $order,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('rooms')
                ->where('hotel_id', $hotelId)
                ->where('floor', $pair->floor)
                ->update(['floor_id' => $floorId]);
        }
    }

    public function down(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->dropConstrainedForeignId('floor_id');
        });

        Schema::dropIfExists('floors');
    }
};
