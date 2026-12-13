<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            if (! Schema::hasColumn('reservations', 'hold_expires_at')) {
                $table->timestamp('hold_expires_at')->nullable()->after('departure_date')->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            if (Schema::hasColumn('reservations', 'hold_expires_at')) {
                $table->dropIndex(['hold_expires_at']);
                $table->dropColumn('hold_expires_at');
            }
        });
    }
};
