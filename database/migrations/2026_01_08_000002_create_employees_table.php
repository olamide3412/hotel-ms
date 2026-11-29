<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('phone');
            $table->string('email')->nullable();
            $table->string('nin')->nullable();
            $table->string('bank_name');
            $table->string('bank_account_number');
            $table->string('job_title')->nullable();
            $table->date('employment_date');
            $table->string('employment_status')->default('active'); // active, on_leave, suspended, terminated
            $table->decimal('base_salary', 15, 2)->default(0.00);
            $table->timestamps();

            $table->index(['hotel_id', 'department_id']);
            $table->index(['hotel_id', 'employment_status']);
            $table->index(['hotel_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
