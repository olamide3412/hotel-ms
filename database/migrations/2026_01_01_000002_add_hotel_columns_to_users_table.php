<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('current_hotel_id')->nullable()->after('password')->constrained('hotels')->nullOnDelete();
            $table->boolean('is_super_admin')->default(false)->after('current_hotel_id');
            $table->string('phone', 30)->nullable()->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['current_hotel_id']);
            $table->dropColumn(['current_hotel_id', 'is_super_admin', 'phone']);
        });
    }
};
