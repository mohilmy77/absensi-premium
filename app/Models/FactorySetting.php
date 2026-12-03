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
        'alpa_penalty_amount',
        'izin_no_attachment_penalty',
        'sakit_no_attachment_penalty',
        'izin_sakit_with_attachment_penalty',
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
            'ontime_tolerance_minutes' => 'integer',
            'late_tier1_max_minutes' => 'integer',
            'late_tier2_max_minutes' => 'integer',
            'late_tier3_max_minutes' => 'integer',
            'late_penalty_amount' => 'decimal:2',
            'ontime_points' => 'integer',
            'late_tier1_points' => 'integer',
            'late_tier2_points' => 'integer',
            'late_tier3_points' => 'integer',
            'late_penalty_points' => 'integer',
            'alpa_penalty_amount' => 'decimal:2',
            'izin_no_attachment_penalty' => 'decimal:2',
            'sakit_no_attachment_penalty' => 'decimal:2',
            'izin_sakit_with_attachment_penalty' => 'decimal:2',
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
            'ontime_tolerance_minutes' => 0,
            'late_tier1_max_minutes' => 15,
            'late_tier2_max_minutes' => 30,
            'late_tier3_max_minutes' => 60,
            'late_penalty_amount' => 25000.00,
            'ontime_points' => 30,
            'late_tier1_points' => 20,
            'late_tier2_points' => 10,
            'late_tier3_points' => 0,
            'late_penalty_points' => 0,
            'alpa_penalty_amount' => 100000.00,
            'izin_no_attachment_penalty' => 50000.00,
            'sakit_no_attachment_penalty' => 50000.00,
            'izin_sakit_with_attachment_penalty' => 0.00,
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
        if (is_null($factory->ontime_tolerance_minutes)) { $factory->ontime_tolerance_minutes = 0; $updated = true; }
        if (is_null($factory->late_tier1_max_minutes)) { $factory->late_tier1_max_minutes = 15; $updated = true; }
        if (is_null($factory->late_tier2_max_minutes)) { $factory->late_tier2_max_minutes = 30; $updated = true; }
        if (is_null($factory->late_tier3_max_minutes)) { $factory->late_tier3_max_minutes = 60; $updated = true; }
        if (is_null($factory->late_penalty_amount)) { $factory->late_penalty_amount = 25000.00; $updated = true; }
        if (is_null($factory->ontime_points)) { $factory->ontime_points = 30; $updated = true; }
        if (is_null($factory->late_tier1_points)) { $factory->late_tier1_points = 20; $updated = true; }
        if (is_null($factory->late_tier2_points)) { $factory->late_tier2_points = 10; $updated = true; }
        if (is_null($factory->late_tier3_points)) { $factory->late_tier3_points = 0; $updated = true; }
        if (is_null($factory->late_penalty_points)) { $factory->late_penalty_points = 0; $updated = true; }
        if (is_null($factory->alpa_penalty_amount)) { $factory->alpa_penalty_amount = 100000.00; $updated = true; }
        if (is_null($factory->izin_no_attachment_penalty)) { $factory->izin_no_attachment_penalty = 50000.00; $updated = true; }
        if (is_null($factory->sakit_no_attachment_penalty)) { $factory->sakit_no_attachment_penalty = 50000.00; $updated = true; }
        if (is_null($factory->izin_sakit_with_attachment_penalty)) { $factory->izin_sakit_with_attachment_penalty = 0.00; $updated = true; }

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
