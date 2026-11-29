<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('group')->default('general');
            $table->timestamps();
        });

        // Insert default initial contact settings
        $now = now();
        DB::table('settings')->insert([
            [
                'key' => 'contact_email',
                'value' => 'reservations@ekograndhotel.com',
                'group' => 'contact',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'contact_phone',
                'value' => '+234 1 277 8000',
                'group' => 'contact',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'contact_whatsapp',
                'value' => '2348030001111',
                'group' => 'contact',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'contact_address',
                'value' => 'Plot 1415, Adetokunbo Ademola Street, Victoria Island, Lagos, Nigeria',
                'group' => 'contact',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'contact_hours',
                'value' => '24/7 Front Desk & Concierge Operations',
                'group' => 'contact',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'rc_number',
                'value' => 'RC 1049283',
                'group' => 'general',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
