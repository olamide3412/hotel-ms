<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cashier_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained('hotels')->cascadeOnDelete();
            $table->foreignId('cashier_id')->constrained('users')->cascadeOnDelete();
            $table->date('shift_date');
            $table->decimal('expected_cash', 14, 2)->default(0);
            $table->decimal('actual_cash', 14, 2)->default(0);
            $table->decimal('expected_pos_card', 14, 2)->default(0);
            $table->decimal('actual_pos_card', 14, 2)->default(0);
            $table->decimal('expected_transfer', 14, 2)->default(0);
            $table->decimal('actual_transfer', 14, 2)->default(0);
            $table->decimal('variance', 14, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamp('reconciled_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cashier_reconciliations');
    }
};

