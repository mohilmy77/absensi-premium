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
        Schema::create('factory_settings', function (Blueprint $table) {
            $table->id();
            $table->string('factory_name')->default('Pabrik Premium Es Kristal Gorontalo');
            $table->decimal('latitude', 10, 8)->default(0.55791400);
            $table->decimal('longitude', 11, 8)->default(123.05594800);
            $table->unsignedInteger('radius_meters')->default(100);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('factory_settings');
    }
};
