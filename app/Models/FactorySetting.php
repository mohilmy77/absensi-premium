<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FactorySetting extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'factory_name',
        'latitude',
        'longitude',
        'radius_meters',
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
    ];

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:8',
            'longitude' => 'decimal:8',
            'radius_meters' => 'integer',
            'checkin_early_minutes' => 'integer',
            'checkin_late_minutes' => 'integer',
            'checkout_early_minutes' => 'integer',
            'checkout_late_minutes' => 'integer',
        ];
    }

    /**
     * Get or create the factory setting singleton.
     */
    public static function current(): self
    {
        $factory = static::firstOrCreate([], [
            'factory_name' => 'Pabrik Premium Es Kristal Gorontalo',
            'latitude' => 0.55791400,
            'longitude' => 123.05594800,
            'radius_meters' => 100,
            'shift1_start_time' => '08:00',
            'shift1_end_time' => '17:00',
            'shift2_start_time' => '16:00',
            'shift2_end_time' => '00:00',
            'shift3_start_time' => '00:00',
            'shift3_end_time' => '08:00',
            'checkin_early_minutes' => 30,
            'checkin_late_minutes' => 60,
            'checkout_early_minutes' => 30,
            'checkout_late_minutes' => 60,
        ]);

        // Ensure default values if existing record had nulls before migration
        $updated = false;
        if (! $factory->shift1_start_time) { $factory->shift1_start_time = '08:00'; $updated = true; }
        if (! $factory->shift1_end_time) { $factory->shift1_end_time = '17:00'; $updated = true; }
        if (! $factory->shift2_start_time) { $factory->shift2_start_time = '16:00'; $updated = true; }
        if (! $factory->shift2_end_time) { $factory->shift2_end_time = '00:00'; $updated = true; }
        if (! $factory->shift3_start_time) { $factory->shift3_start_time = '00:00'; $updated = true; }
        if (! $factory->shift3_end_time) { $factory->shift3_end_time = '08:00'; $updated = true; }
        if (is_null($factory->checkin_early_minutes)) { $factory->checkin_early_minutes = 30; $updated = true; }
        if (is_null($factory->checkin_late_minutes)) { $factory->checkin_late_minutes = 60; $updated = true; }
        if (is_null($factory->checkout_early_minutes)) { $factory->checkout_early_minutes = 30; $updated = true; }
        if (is_null($factory->checkout_late_minutes)) { $factory->checkout_late_minutes = 60; $updated = true; }

        if ($updated) {
            $factory->save();
        }

        return $factory;
    }

    /**
     * Get shift times by shift name.
     *
     * @return array{start: string, end: string}
     */
    public function getShiftTimes(string $shiftName): array
    {
        return match ($shiftName) {
            'Shift 2' => ['start' => substr($this->shift2_start_time ?: '16:00', 0, 5), 'end' => substr($this->shift2_end_time ?: '00:00', 0, 5)],
            'Shift 3' => ['start' => substr($this->shift3_start_time ?: '00:00', 0, 5), 'end' => substr($this->shift3_end_time ?: '08:00', 0, 5)],
            default => ['start' => substr($this->shift1_start_time ?: '08:00', 0, 5), 'end' => substr($this->shift1_end_time ?: '17:00', 0, 5)],
        };
    }
}
