<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotels', function (Blueprint $table) {
            $table->json('feature_flags')->nullable()->after('is_active');
            $table->json('payment_gateway_config')->nullable()->after('feature_flags');
            $table->json('sms_config')->nullable()->after('payment_gateway_config');
        });
    }

    public function down(): void
    {
        Schema::table('hotels', function (Blueprint $table) {
            $table->dropColumn(['feature_flags', 'payment_gateway_config', 'sms_config']);
        });
    }
};

