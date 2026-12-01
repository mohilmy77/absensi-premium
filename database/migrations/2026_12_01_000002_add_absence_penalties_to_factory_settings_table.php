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
            $table->decimal('alpa_penalty_amount', 12, 2)->default(100000.00)->after('late_penalty_points');
            $table->decimal('izin_sakit_no_attachment_penalty', 12, 2)->default(50000.00)->after('alpa_penalty_amount');
            $table->decimal('izin_sakit_with_attachment_penalty', 12, 2)->default(0.00)->after('izin_sakit_no_attachment_penalty');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('factory_settings', function (Blueprint $table) {
            $table->dropColumn([
                'alpa_penalty_amount',
                'izin_sakit_no_attachment_penalty',
                'izin_sakit_with_attachment_penalty',
            ]);
        });
    }
};
