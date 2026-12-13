<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promo_codes', function (Blueprint $table) {
            if (! Schema::hasColumn('promo_codes', 'room_type_id')) {
                $table->foreignId('room_type_id')
                    ->nullable()
                    ->after('hotel_id')
                    ->constrained('room_types')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('promo_codes', function (Blueprint $table) {
            if (Schema::hasColumn('promo_codes', 'room_type_id')) {
                $table->dropConstrainedForeignId('room_type_id');
            }
        });
    }
};
