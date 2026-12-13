<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_outlets', function (Blueprint $table) {
            $table->text('description')->nullable()->after('type');
            $table->string('cover_image')->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('pos_outlets', function (Blueprint $table) {
            $table->dropColumn(['description', 'cover_image']);
        });
    }
};
