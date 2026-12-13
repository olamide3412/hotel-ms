<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotels', function (Blueprint $table) {
            $table->string('tagline', 255)->nullable()->after('name');
            $table->json('cover_images')->nullable()->after('logo_path');
            $table->decimal('caution_fee_amount', 12, 2)->default(0)->after('consumption_tax_rate_bps');
            $table->json('social_links')->nullable()->after('sms_config');
        });

        Schema::table('room_types', function (Blueprint $table) {
            $table->json('images')->nullable()->after('amenities');
        });

        Schema::table('reservations', function (Blueprint $table) {
            $table->decimal('caution_fee_amount', 12, 2)->default(0)->after('deposit_required');
            $table->string('refund_bank_name', 100)->nullable()->after('caution_fee_amount');
            $table->string('refund_account_number', 20)->nullable()->after('refund_bank_name');
            $table->string('refund_account_name', 150)->nullable()->after('refund_account_number');
        });
    }

    public function down(): void
    {
        Schema::table('hotels', function (Blueprint $table) {
            $table->dropColumn(['tagline', 'cover_images', 'caution_fee_amount', 'social_links']);
        });

        Schema::table('room_types', function (Blueprint $table) {
            $table->dropColumn(['images']);
        });

        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn(['caution_fee_amount', 'refund_bank_name', 'refund_account_number', 'refund_account_name']);
        });
    }
};

