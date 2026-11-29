<?php

use App\Enums\GuestIdTypeEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained('hotels')->cascadeOnDelete();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('phone', 30);
            $table->string('email')->nullable();
            $table->string('id_type', 30)->default(GuestIdTypeEnum::NIN->value);
            $table->string('id_number', 50)->nullable();
            $table->text('address')->nullable();
            $table->string('nationality', 50)->default('Nigerian');
            $table->string('state_of_origin', 50)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['hotel_id', 'phone']);
            $table->index(['hotel_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guests');
    }
};
