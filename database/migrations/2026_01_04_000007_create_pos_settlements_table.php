<?php

use App\Enums\PosSettlementMethodEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pos_order_id')->constrained('pos_orders')->cascadeOnDelete();
            $table->string('method', 30)->default(PosSettlementMethodEnum::Cash->value);
            $table->decimal('amount', 15, 2);
            $table->foreignId('folio_item_id')->nullable()->constrained('folio_items')->nullOnDelete();
            $table->string('reference', 100)->nullable();
            $table->string('bank_name', 100)->nullable();
            $table->foreignId('cashier_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->index(['pos_order_id', 'method']);
            $table->index(['folio_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_settlements');
    }
};
