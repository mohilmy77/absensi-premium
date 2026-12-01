<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('factory_settings', function (Blueprint $table) {
            // 3 Operational Shifts
            $table->string('shift1_start_time', 5)->default('08:00')->after('radius_meters');
            $table->string('shift1_end_time', 5)->default('17:00')->after('shift1_start_time');
            $table->string('shift2_start_time', 5)->default('16:00')->after('shift1_end_time');
            $table->string('shift2_end_time', 5)->default('00:00')->after('shift2_start_time');
            $table->string('shift3_start_time', 5)->default('00:00')->after('shift2_end_time');
            $table->string('shift3_end_time', 5)->default('08:00')->after('shift3_start_time');

            // Attendance Window Rules in Minutes
            $table->unsignedInteger('checkin_early_minutes')->default(30)->after('shift3_end_time');
            $table->unsignedInteger('checkin_late_minutes')->default(60)->after('checkin_early_minutes');
            $table->unsignedInteger('checkout_early_minutes')->default(30)->after('checkin_late_minutes');
            $table->unsignedInteger('checkout_late_minutes')->default(60)->after('checkout_early_minutes');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('factory_settings', function (Blueprint $table) {
            $table->dropColumn([
                'shift1_start_time',
                'shift1_end_time',
                'shift2_start_time',
                'shift2_end_time',
                'shift3_start_time',
                'shift3_end_time',
                'checkin_early_minutes',
                'checkin_late_minutes',
                'checkout_early_minutes',
                'checkout_late_minutes',
            ]);
        });
    }
};
