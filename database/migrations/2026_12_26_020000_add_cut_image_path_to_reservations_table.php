<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->string('cut_image_path')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropUnique(['cut_image_path']);
        });
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn('cut_image_path');
        });
    }
};
