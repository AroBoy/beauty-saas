<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workers', function (Blueprint $table) {
            // 1 disables overlapping bookings, 0 removes the cap.
            $table->unsignedSmallInteger('appointment_limit')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('workers', fn (Blueprint $table) => $table->dropColumn('appointment_limit'));
    }
};
