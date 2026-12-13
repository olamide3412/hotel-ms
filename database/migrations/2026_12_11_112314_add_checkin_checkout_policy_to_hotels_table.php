<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotels', function (Blueprint $table) {
            $table->string('check_in_time', 20)->default('14:00')->after('max_online_stay_nights');
            $table->string('check_out_time', 20)->default('12:00')->after('check_in_time');
            $table->text('booking_policy')->nullable()->after('check_out_time');
        });
    }

    public function down(): void
    {
        Schema::table('hotels', function (Blueprint $table) {
            $table->dropColumn(['check_in_time', 'check_out_time', 'booking_policy']);
        });
    }
};
