<?php

namespace Database\Seeders;

use App\Models\FactorySetting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // 1. Factory Geofencing Singleton (Gorontalo)
        FactorySetting::firstOrCreate([], [
            'factory_name' => 'Pabrik Premium Es Kristal Gorontalo',
            'latitude' => 0.55791400,
            'longitude' => 123.05594800,
            'radius_meters' => 100,
        ]);

        // 2. Administrator Master
        User::firstOrCreate(
            ['email' => 'admin@espremium.id'],
            [
                'nik' => 'ADM-001',
                'username' => 'admin',
                'name' => 'Administrator Pabrik',
                'phone' => '081234567890',
                'role' => 'admin',
                'is_active' => true,
                'avatar' => 'AD',
                'password' => Hash::make('admin123'),
            ]
        );
    }
}
