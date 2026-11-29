<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->cascadeOnDelete();
            $table->json('paye_bands');
            $table->json('consolidated_relief_allowance_rule');
            $table->unsignedInteger('pension_employee_rate_bps')->default(800); // 8% = 800 bps
            $table->unsignedInteger('pension_employer_rate_bps')->default(1000); // 10% = 1000 bps
            $table->unsignedInteger('nhf_rate_bps')->nullable()->default(null); // Optional NHF 2.5% = 250 bps
            $table->date('effective_from');
            $table->timestamps();

            $table->index(['hotel_id', 'effective_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_settings');
    }
};
