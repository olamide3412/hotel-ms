<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotels', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('address')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('tax_id')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('currency_code', 10)->default('NGN');
            $table->unsignedInteger('vat_rate_bps')->default(750); // 7.5%
            $table->unsignedInteger('service_charge_rate_bps')->default(1000); // 10%
            $table->unsignedInteger('consumption_tax_rate_bps')->default(500); // 5% (e.g. Lagos consumption tax)
            $table->string('invoice_prefix', 20)->default('INV-');
            $table->string('reservation_prefix', 20)->default('RES-');
            $table->string('timezone', 50)->default('Africa/Lagos');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotels');
    }
};
