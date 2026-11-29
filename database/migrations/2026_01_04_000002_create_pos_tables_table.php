<?php

use App\Enums\PosTableStatusEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_tables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pos_outlet_id')->constrained('pos_outlets')->cascadeOnDelete();
            $table->string('label', 50);
            $table->unsignedSmallInteger('capacity')->default(4);
            $table->string('status', 20)->default(PosTableStatusEnum::Free->value);
            $table->timestamps();

            $table->index(['pos_outlet_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_tables');
    }
};
