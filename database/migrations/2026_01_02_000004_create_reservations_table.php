<?php

use App\Enums\ReservationSourceEnum;
use App\Enums\ReservationStatusEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained('hotels')->cascadeOnDelete();
            $table->foreignId('guest_id')->constrained('guests')->cascadeOnDelete();
            $table->foreignId('room_type_id')->constrained('room_types')->cascadeOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->string('reservation_number', 50)->unique();
            $table->string('status', 30)->default(ReservationStatusEnum::Tentative->value);
            $table->string('source', 30)->default(ReservationSourceEnum::WalkIn->value);
            $table->date('arrival_date');
            $table->date('departure_date');
            $table->dateTime('actual_check_in_at')->nullable();
            $table->dateTime('actual_check_out_at')->nullable();
            $table->unsignedSmallInteger('adults')->default(1);
            $table->unsignedSmallInteger('children')->default(0);
            $table->decimal('rate_applied', 15, 2);
            $table->decimal('deposit_required', 15, 2)->default(0.00);
            $table->text('special_requests')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['hotel_id', 'status']);
            $table->index(['hotel_id', 'arrival_date', 'departure_date']);
            $table->index(['room_id', 'arrival_date', 'departure_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations');
    }
};
