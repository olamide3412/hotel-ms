<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->cascadeOnDelete();
            $table->string('category'); // generator_diesel, water_borehole_maintenance, security_services, waste_disposal, etc.
            $table->string('title');
            $table->decimal('amount', 15, 2);
            $table->date('date');
            $table->string('payment_method')->default('bank_transfer'); // cash, bank_transfer, pos, cheque
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('vendor')->nullable();
            $table->string('receipt_reference')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['hotel_id', 'date']);
            $table->index(['hotel_id', 'category']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
