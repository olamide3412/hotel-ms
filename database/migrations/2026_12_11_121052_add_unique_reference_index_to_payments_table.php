<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            // Prevents duplicate webhook/gateway settlement for the same reference per hotel even under concurrent retries.
            // Multiple NULL references (e.g. cash payments without a gateway reference) remain allowed in MySQL/SQLite.
            $table->unique(['hotel_id', 'reference'], 'payments_hotel_id_reference_unique');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique('payments_hotel_id_reference_unique');
        });
    }
};
