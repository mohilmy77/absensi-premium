<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AttendanceService
{
    /**
     * Check if a given time (HH:MM or HH:MM:SS) falls within a start and end time window.
     * Supports both same-day windows (e.g. 06:00 to 10:00) and overnight windows (e.g. 23:00 to 07:00).
     */
    public function isTimeWithinWindow(string $currentTime, string $startTime, string $endTime): bool
    {
        $current = substr($currentTime, 0, 5);
        $start = substr($startTime, 0, 5);
        $end = substr($endTime, 0, 5);

        if ($start <= $end) {
            return $current >= $start && $current <= $end;
        }

        return $current >= $start || $current <= $end;
    }

    /**
     * Calculate adjusted time string ("HH:MM") by adding or subtracting minutes.
     */
    public function adjustTimeMinutes(string $time, int $deltaMinutes): string
    {
        $timeParts = explode(':', $time);
        $totalMinutes = ((int) $timeParts[0]) * 60 + ((int) ($timeParts[1] ?? 0)) + $deltaMinutes;
        $totalMinutes = (($totalMinutes % 1440) + 1440) % 1440;

        $h = intdiv($totalMinutes, 60);
        $m = $totalMinutes % 60;

        return sprintf('%02d:%02d', $h, $m);
    }

    /**
     * Check if current time falls within the check-in window for a given shift.
     * Window: from (shiftStartTime - earlyMinutes) to (shiftStartTime + lateMinutes).
     */
    public function isWithinCheckinShiftWindow(Carbon $now, string $shiftStartTime, int $earlyMinutes, int $lateMinutes): bool
    {
        $shiftStart = $now->copy()->setTimeFromTimeString($shiftStartTime);

        // Case A: If shift starts at or near midnight (e.g. 00:00) and now is late evening before midnight (>= 18:00)
        if ($shiftStart->hour <= 4 && $now->hour >= 18) {
            $shiftStart->addDay();
        }
        // Case B: If shift starts late evening (>= 18:00) and now is early morning after midnight (< 12:00)
        elseif ($shiftStart->hour >= 18 && $now->hour < 12) {
            $shiftStart->subDay();
        }

        $windowStart = $shiftStart->copy()->subMinutes($earlyMinutes);
        $windowEnd = $shiftStart->copy()->addMinutes($lateMinutes);

        return $now->between($windowStart, $windowEnd);
    }

    /**
     * Check if current time falls within the check-out window for a given shift.
     * Window: from (shiftEndTime - earlyMinutes) to (shiftEndTime + lateMinutes).
     */
    public function isWithinCheckoutShiftWindow(Carbon $now, string $shiftStartTime, string $shiftEndTime, int $earlyMinutes, int $lateMinutes): bool
    {
        $shiftStart = $now->copy()->setTimeFromTimeString($shiftStartTime);
        $shiftEnd = $now->copy()->setTimeFromTimeString($shiftEndTime);

        // If shift crosses midnight (e.g. 16:00 to 00:00 or 23:00 to 07:00)
        if ($shiftEnd->lessThanOrEqualTo($shiftStart)) {
            if ($now->hour >= 12) {
                // On shift starting day (e.g. 23:30 at night), shift end is tomorrow
                $shiftEnd->addDay();
            } else {
                // In early morning after midnight (e.g. 00:15 or 00:50), shift started yesterday
                $shiftStart->subDay();
            }
        }

        $windowStart = $shiftEnd->copy()->subMinutes($earlyMinutes);
        $windowEnd = $shiftEnd->copy()->addMinutes($lateMinutes);

        return $now->between($windowStart, $windowEnd);
    }

    /**
     * Calculate straight-line distance between two coordinates in meters using Haversine formula.
     */
    public function calculateDistance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000; // in meters

        $latDelta = deg2rad($lat2 - $lat1);
        $lonDelta = deg2rad($lon2 - $lon1);

        $a = sin($latDelta / 2) * sin($latDelta / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($lonDelta / 2) * sin($lonDelta / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return round($earthRadius * $c, 2);
    }

    /**
     * Calculate points earned and penalty based on shift start time, actual clock-in time, and configurable rules.
     *
     * @param  array<string, mixed>|null  $rules
     * @return array{status: string, late_minutes: int, points: int, penalty: float}
     */
    public function calculatePointsAndPenalty(string $shiftStartTime, Carbon $clockInTime, ?array $rules = null): array
    {
        $targetTime = $clockInTime->copy()->setTimeFromTimeString($shiftStartTime);

        // Case A: If shift starts at or near midnight (e.g. 00:00) and clock-in is late evening before midnight (>= 18:00)
        if ($targetTime->hour <= 4 && $clockInTime->hour >= 18) {
            $targetTime->addDay();
        }
        // Case B: If shift starts late evening (>= 18:00) and clock-in is early morning after midnight (< 12:00)
        elseif ($targetTime->hour >= 18 && $clockInTime->hour < 12) {
            $targetTime->subDay();
        }

        $ontimeTolerance = (int) ($rules['ontime_tolerance_minutes'] ?? 0);
        $tier1Max = (int) ($rules['late_tier1_max_minutes'] ?? 15);
        $tier2Max = (int) ($rules['late_tier2_max_minutes'] ?? 30);
        $tier3Max = (int) ($rules['late_tier3_max_minutes'] ?? 60);
        $penaltyAmount = (float) ($rules['late_penalty_amount'] ?? 25000.00);

        $ontimePoints = (int) ($rules['ontime_points'] ?? 30);
        $tier1Points = (int) ($rules['late_tier1_points'] ?? 20);
        $tier2Points = (int) ($rules['late_tier2_points'] ?? 10);
        $tier3Points = (int) ($rules['late_tier3_points'] ?? 0);
        $penaltyPoints = (int) ($rules['late_penalty_points'] ?? 0);

        $ontimeDeadline = $targetTime->copy()->addMinutes($ontimeTolerance);

        if ($clockInTime->lessThanOrEqualTo($ontimeDeadline)) {
            return [
                'status' => 'Tepat waktu',
                'late_minutes' => 0,
                'points' => $ontimePoints,
                'penalty' => 0.00,
            ];
        }

        $lateMinutes = (int) $targetTime->diffInMinutes($clockInTime);

        if ($lateMinutes <= $tier1Max) {
            $minStart = $ontimeTolerance + 1;

            return [
                'status' => "Terlambat ({$minStart}-{$tier1Max} mnt)",
                'late_minutes' => $lateMinutes,
                'points' => $tier1Points,
                'penalty' => 0.00,
            ];
        }

        if ($lateMinutes <= $tier2Max) {
            $minStart = $tier1Max + 1;

            return [
                'status' => "Terlambat ({$minStart}-{$tier2Max} mnt)",
                'late_minutes' => $lateMinutes,
                'points' => $tier2Points,
                'penalty' => 0.00,
            ];
        }

        if ($lateMinutes <= $tier3Max) {
            return [
                'status' => "Terlambat (>{$tier2Max} mnt)",
                'late_minutes' => $lateMinutes,
                'points' => $tier3Points,
                'penalty' => 0.00,
            ];
        }

        return [
            'status' => "Terlambat (>{$tier3Max} mnt)",
            'late_minutes' => $lateMinutes,
            'points' => $penaltyPoints,
            'penalty' => $penaltyAmount,
        ];
    }

    /**
     * Store compressed selfie photo to public disk.
     */
    public function storeCompressedPhoto(string $base64Data, int $userId, string $type = 'in'): string
    {
        // Strip out base64 header if present
        if (preg_match('/^data:image\/(\w+);base64,/', $base64Data, $matches)) {
            $base64Data = substr($base64Data, strpos($base64Data, ',') + 1);
        }

        $imageData = base64_decode($base64Data);
        $now = Carbon::now();
        $year = $now->format('Y');
        $month = $now->format('m');

        $fileName = sprintf('user_%d_%s_%s_%s.jpg', $userId, $type, $now->format('Ymd_His'), Str::random(6));
        $filePath = "attendances/{$year}/{$month}/{$fileName}";

        Storage::disk('public')->put($filePath, $imageData);

        return $filePath;
    }
}
