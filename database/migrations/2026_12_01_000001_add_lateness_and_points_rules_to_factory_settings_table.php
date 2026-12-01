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
            $table->unsignedInteger('ontime_tolerance_minutes')->default(0)->after('checkout_late_minutes');
            $table->unsignedInteger('late_tier1_max_minutes')->default(15)->after('ontime_tolerance_minutes');
            $table->unsignedInteger('late_tier2_max_minutes')->default(30)->after('late_tier1_max_minutes');
            $table->unsignedInteger('late_tier3_max_minutes')->default(60)->after('late_tier2_max_minutes');
            $table->decimal('late_penalty_amount', 12, 2)->default(25000.00)->after('late_tier3_max_minutes');

            $table->integer('ontime_points')->default(30)->after('late_penalty_amount');
            $table->integer('late_tier1_points')->default(20)->after('ontime_points');
            $table->integer('late_tier2_points')->default(10)->after('late_tier1_points');
            $table->integer('late_tier3_points')->default(0)->after('late_tier2_points');
            $table->integer('late_penalty_points')->default(0)->after('late_tier3_points');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('factory_settings', function (Blueprint $table) {
            $table->dropColumn([
                'ontime_tolerance_minutes',
                'late_tier1_max_minutes',
                'late_tier2_max_minutes',
                'late_tier3_max_minutes',
                'late_penalty_amount',
                'ontime_points',
                'late_tier1_points',
                'late_tier2_points',
                'late_tier3_points',
                'late_penalty_points',
            ]);
        });
    }
};
