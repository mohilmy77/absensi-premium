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
        Schema::table('factory_settings', function (Blueprint $table) {
            $table->decimal('izin_no_attachment_penalty', 12, 2)->default(50000.00)->after('alpa_penalty_amount');
            $table->decimal('sakit_no_attachment_penalty', 12, 2)->default(50000.00)->after('izin_no_attachment_penalty');
        });

        if (Schema::hasColumn('factory_settings', 'izin_sakit_no_attachment_penalty')) {
            DB::table('factory_settings')->update([
                'izin_no_attachment_penalty' => DB::raw('izin_sakit_no_attachment_penalty'),
                'sakit_no_attachment_penalty' => DB::raw('izin_sakit_no_attachment_penalty'),
            ]);

            Schema::table('factory_settings', function (Blueprint $table) {
                $table->dropColumn('izin_sakit_no_attachment_penalty');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('factory_settings', function (Blueprint $table) {
            $table->decimal('izin_sakit_no_attachment_penalty', 12, 2)->default(50000.00)->after('alpa_penalty_amount');
        });

        if (Schema::hasColumn('factory_settings', 'izin_no_attachment_penalty')) {
            DB::table('factory_settings')->update([
                'izin_sakit_no_attachment_penalty' => DB::raw('izin_no_attachment_penalty'),
            ]);
        }

        Schema::table('factory_settings', function (Blueprint $table) {
            $table->dropColumn([
                'izin_no_attachment_penalty',
                'sakit_no_attachment_penalty',
            ]);
        });
    }
};
