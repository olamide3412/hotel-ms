<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotels', function (Blueprint $table) {
            $table->unsignedSmallInteger('max_advance_booking_days')->default(30)->after('caution_fee_amount');
            $table->unsignedSmallInteger('max_online_stay_nights')->default(30)->after('max_advance_booking_days');
        });
    }

    public function down(): void
    {
        Schema::table('hotels', function (Blueprint $table) {
            $table->dropColumn(['max_advance_booking_days', 'max_online_stay_nights']);
        });
    }
};
