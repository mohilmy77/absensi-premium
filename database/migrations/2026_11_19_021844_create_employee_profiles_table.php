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
        Schema::create('employee_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('employee_id')->unique(); // e.g., PRD-001, KSR-001
            $table->string('division'); // Produksi, Kasir, Supervisor, Driver
            $table->string('employment_status')->default('Baru'); // Baru, Lama
            $table->decimal('basic_salary', 12, 2)->default(1500000.00);
            $table->decimal('daily_wage', 12, 2)->default(50000.00);
            $table->date('joined_date')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('employee_profiles');
    }
};
