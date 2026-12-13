<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('logs', function (Blueprint $table) {
            $table->foreignId('hotel_id')
                ->nullable()
                ->after('user_id')
                ->constrained('hotels')
                ->nullOnDelete();
            $table->index(['hotel_id', 'created_at']);
        });

        // Backfill existing logs with the acting user's current branch
        $userBranches = DB::table('users')
            ->whereNotNull('current_hotel_id')
            ->pluck('current_hotel_id', 'id');

        foreach ($userBranches as $userId => $hotelId) {
            DB::table('logs')
                ->where('user_id', $userId)
                ->whereNull('hotel_id')
                ->update(['hotel_id' => $hotelId]);
        }
    }

    public function down(): void
    {
        Schema::table('logs', function (Blueprint $table) {
            $table->dropIndex(['hotel_id', 'created_at']);
            $table->dropConstrainedForeignId('hotel_id');
        });
    }
};
