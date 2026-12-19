<?php

namespace Tests\Unit;

use App\Services\AttendanceService;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class AttendanceServiceTest extends TestCase
{
    protected AttendanceService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new AttendanceService;
    }

    public function test_haversine_same_point_returns_zero_meters(): void
    {
        $distance = $this->service->calculateDistance(0.557914, 123.055948, 0.557914, 123.055948);
        $this->assertEquals(0.0, $distance);
    }

    public function test_haversine_calculates_reasonable_short_distance(): void
    {
        // Approximately 55 meters offset in latitude (~0.0005 deg)
        $distance = $this->service->calculateDistance(0.557914, 123.055948, 0.558414, 123.055948);
        $this->assertGreaterThan(50.0, $distance);
        $this->assertLessThan(65.0, $distance);
    }

    public function test_on_time_attendance_earns_30_points_and_zero_penalty(): void
    {
        $clockIn = Carbon::parse('2026-11-19 07:55:00');
        $result = $this->service->calculatePointsAndPenalty('08:00:00', $clockIn);

        $this->assertEquals('Tepat waktu', $result['status']);
        $this->assertEquals(30, $result['points']);
        $this->assertEquals(0.00, $result['penalty']);
    }

    public function test_late_within_15_minutes_earns_20_points(): void
    {
        $clockIn = Carbon::parse('2026-11-19 08:10:00');
        $result = $this->service->calculatePointsAndPenalty('08:00:00', $clockIn);

        $this->assertEquals(20, $result['points']);
        $this->assertEquals(10, $result['late_minutes']);
        $this->assertEquals(0.00, $result['penalty']);
    }

    public function test_late_between_16_and_30_minutes_earns_10_points(): void
    {
        $clockIn = Carbon::parse('2026-11-19 08:25:00');
        $result = $this->service->calculatePointsAndPenalty('08:00:00', $clockIn);

        $this->assertEquals(10, $result['points']);
        $this->assertEquals(25, $result['late_minutes']);
        $this->assertEquals(0.00, $result['penalty']);
    }

    public function test_late_over_30_minutes_earns_zero_points(): void
    {
        $clockIn = Carbon::parse('2026-11-19 08:45:00');
        $result = $this->service->calculatePointsAndPenalty('08:00:00', $clockIn);

        $this->assertEquals(0, $result['points']);
        $this->assertEquals(45, $result['late_minutes']);
        $this->assertEquals(0.00, $result['penalty']);
    }

    public function test_late_over_60_minutes_earns_zero_points_and_incurs_penalty(): void
    {
        $clockIn = Carbon::parse('2026-11-19 09:15:00');
        $result = $this->service->calculatePointsAndPenalty('08:00:00', $clockIn);

        $this->assertEquals(0, $result['points']);
        $this->assertEquals(75, $result['late_minutes']);
        $this->assertEquals(25000.00, $result['penalty']);
    }

    public function test_is_time_within_window_normal_range(): void
    {
        // Allowed: 06:00 to 10:00
        $this->assertTrue($this->service->isTimeWithinWindow('06:00', '06:00', '10:00'));
        $this->assertTrue($this->service->isTimeWithinWindow('08:30', '06:00', '10:00'));
        $this->assertTrue($this->service->isTimeWithinWindow('10:00', '06:00', '10:00'));
        $this->assertFalse($this->service->isTimeWithinWindow('05:59', '06:00', '10:00'));
        $this->assertFalse($this->service->isTimeWithinWindow('10:01', '06:00', '10:00'));
    }

    public function test_is_time_within_window_overnight_range(): void
    {
        // Allowed: 23:00 to 07:00 (crosses midnight)
        $this->assertTrue($this->service->isTimeWithinWindow('23:00', '23:00', '07:00'));
        $this->assertTrue($this->service->isTimeWithinWindow('23:45', '23:00', '07:00'));
        $this->assertTrue($this->service->isTimeWithinWindow('00:30', '23:00', '07:00'));
        $this->assertTrue($this->service->isTimeWithinWindow('07:00', '23:00', '07:00'));
        $this->assertFalse($this->service->isTimeWithinWindow('07:01', '23:00', '07:00'));
        $this->assertFalse($this->service->isTimeWithinWindow('22:59', '23:00', '07:00'));
    }

    public function test_adjust_time_minutes(): void
    {
        $this->assertEquals('07:30', $this->service->adjustTimeMinutes('08:00', -30));
        $this->assertEquals('09:00', $this->service->adjustTimeMinutes('08:00', 60));
        $this->assertEquals('23:30', $this->service->adjustTimeMinutes('00:00', -30));
        $this->assertEquals('00:30', $this->service->adjustTimeMinutes('23:45', 45));
    }

    public function test_is_within_checkin_shift_window(): void
    {
        // Shift 1: 08:00, 30 min before (07:30) to 60 min after (09:00)
        $at729 = Carbon::parse('2026-11-20 07:29:00');
        $at730 = Carbon::parse('2026-11-20 07:30:00');
        $at815 = Carbon::parse('2026-11-20 08:15:00');
        $at900 = Carbon::parse('2026-11-20 09:00:00');
        $at901 = Carbon::parse('2026-11-20 09:01:00');

        $this->assertFalse($this->service->isWithinCheckinShiftWindow($at729, '08:00', 30, 60));
        $this->assertTrue($this->service->isWithinCheckinShiftWindow($at730, '08:00', 30, 60));
        $this->assertTrue($this->service->isWithinCheckinShiftWindow($at815, '08:00', 30, 60));
        $this->assertTrue($this->service->isWithinCheckinShiftWindow($at900, '08:00', 30, 60));
        $this->assertFalse($this->service->isWithinCheckinShiftWindow($at901, '08:00', 30, 60));
    }

    public function test_is_within_checkout_shift_window(): void
    {
        // Shift 1: 08:00 - 17:00, Checkout: 30 min before (16:30) to 60 min after (18:00)
        $at1629 = Carbon::parse('2026-11-20 16:29:00');
        $at1630 = Carbon::parse('2026-11-20 16:30:00');
        $at1715 = Carbon::parse('2026-11-20 17:15:00');
        $at1800 = Carbon::parse('2026-11-20 18:00:00');
        $at1801 = Carbon::parse('2026-11-20 18:01:00');

        $this->assertFalse($this->service->isWithinCheckoutShiftWindow($at1629, '08:00', '17:00', 30, 60));
        $this->assertTrue($this->service->isWithinCheckoutShiftWindow($at1630, '08:00', '17:00', 30, 60));
        $this->assertTrue($this->service->isWithinCheckoutShiftWindow($at1715, '08:00', '17:00', 30, 60));
        $this->assertTrue($this->service->isWithinCheckoutShiftWindow($at1800, '08:00', '17:00', 30, 60));
        $this->assertFalse($this->service->isWithinCheckoutShiftWindow($at1801, '08:00', '17:00', 30, 60));
    }

    public function test_shift2_cross_midnight_checkout_window(): void
    {
        // Shift 2: 16:00 to 00:00, checkout window: 23:30 (Friday) s/d 01:00 (Saturday)
        $fri2329 = Carbon::parse('2026-11-20 23:29:00');
        $fri2330 = Carbon::parse('2026-11-20 23:30:00');
        $fri2355 = Carbon::parse('2026-11-20 23:55:00');
        $sat0000 = Carbon::parse('2026-11-21 00:00:00');
        $sat0030 = Carbon::parse('2026-11-21 00:30:00');
        $sat0100 = Carbon::parse('2026-11-21 01:00:00');
        $sat0101 = Carbon::parse('2026-11-21 01:01:00');

        $this->assertFalse($this->service->isWithinCheckoutShiftWindow($fri2329, '16:00', '00:00', 30, 60));
        $this->assertTrue($this->service->isWithinCheckoutShiftWindow($fri2330, '16:00', '00:00', 30, 60));
        $this->assertTrue($this->service->isWithinCheckoutShiftWindow($fri2355, '16:00', '00:00', 30, 60));
        $this->assertTrue($this->service->isWithinCheckoutShiftWindow($sat0000, '16:00', '00:00', 30, 60));
        $this->assertTrue($this->service->isWithinCheckoutShiftWindow($sat0030, '16:00', '00:00', 30, 60));
        $this->assertTrue($this->service->isWithinCheckoutShiftWindow($sat0100, '16:00', '00:00', 30, 60));
        $this->assertFalse($this->service->isWithinCheckoutShiftWindow($sat0101, '16:00', '00:00', 30, 60));
    }

    public function test_shift3_cross_midnight_checkin_window(): void
    {
        // Shift 3: 00:00 to 08:00 (Saturday), checkin window: 23:30 (Friday) s/d 01:00 (Saturday)
        $fri2325 = Carbon::parse('2026-11-20 23:25:00');
        $fri2330 = Carbon::parse('2026-11-20 23:30:00');
        $fri2345 = Carbon::parse('2026-11-20 23:45:00');
        $sat0000 = Carbon::parse('2026-11-21 00:00:00');
        $sat0030 = Carbon::parse('2026-11-21 00:30:00');
        $sat0100 = Carbon::parse('2026-11-21 01:00:00');
        $sat0105 = Carbon::parse('2026-11-21 01:05:00');

        $this->assertFalse($this->service->isWithinCheckinShiftWindow($fri2325, '00:00', 30, 60));
        $this->assertTrue($this->service->isWithinCheckinShiftWindow($fri2330, '00:00', 30, 60));
        $this->assertTrue($this->service->isWithinCheckinShiftWindow($fri2345, '00:00', 30, 60));
        $this->assertTrue($this->service->isWithinCheckinShiftWindow($sat0000, '00:00', 30, 60));
        $this->assertTrue($this->service->isWithinCheckinShiftWindow($sat0030, '00:00', 30, 60));
        $this->assertTrue($this->service->isWithinCheckinShiftWindow($sat0100, '00:00', 30, 60));
        $this->assertFalse($this->service->isWithinCheckinShiftWindow($sat0105, '00:00', 30, 60));
    }

    public function test_shift3_checkin_points_and_penalty_cross_midnight(): void
    {
        // Clocking in Friday 23:45 for Saturday 00:00 shift -> on-time (30 points)
        $earlyClockIn = Carbon::parse('2026-11-20 23:45:00');
        $resultEarly = $this->service->calculatePointsAndPenalty('00:00:00', $earlyClockIn);
        $this->assertEquals('Tepat waktu', $resultEarly['status']);
        $this->assertEquals(30, $resultEarly['points']);
        $this->assertEquals(0, $resultEarly['late_minutes']);
        $this->assertEquals(0.00, $resultEarly['penalty']);

        // Clocking in Saturday 00:10 for Saturday 00:00 shift -> 10 mins late (20 points)
        $lateClockIn = Carbon::parse('2026-11-21 00:10:00');
        $resultLate = $this->service->calculatePointsAndPenalty('00:00:00', $lateClockIn);
        $this->assertEquals('Terlambat (1-15 mnt)', $resultLate['status']);
        $this->assertEquals(20, $resultLate['points']);
        $this->assertEquals(10, $resultLate['late_minutes']);
        $this->assertEquals(0.00, $resultLate['penalty']);
    }

    public function test_shift3_checkout_window_morning(): void
    {
        // Shift 3: 00:00 to 08:00, checkout window: 07:30 s/d 09:00 on Saturday morning
        $sat0725 = Carbon::parse('2026-11-21 07:25:00');
        $sat0730 = Carbon::parse('2026-11-21 07:30:00');
        $sat0800 = Carbon::parse('2026-11-21 08:00:00');
        $sat0900 = Carbon::parse('2026-11-21 09:00:00');
        $sat0905 = Carbon::parse('2026-11-21 09:05:00');

        $this->assertFalse($this->service->isWithinCheckoutShiftWindow($sat0725, '00:00', '08:00', 30, 60));
        $this->assertTrue($this->service->isWithinCheckoutShiftWindow($sat0730, '00:00', '08:00', 30, 60));
        $this->assertTrue($this->service->isWithinCheckoutShiftWindow($sat0800, '00:00', '08:00', 30, 60));
        $this->assertTrue($this->service->isWithinCheckoutShiftWindow($sat0900, '00:00', '08:00', 30, 60));
        $this->assertFalse($this->service->isWithinCheckoutShiftWindow($sat0905, '00:00', '08:00', 30, 60));
    }

    public function test_custom_lateness_and_points_rules(): void
    {
        $rules = [
            'ontime_tolerance_minutes' => 10,
            'late_tier1_max_minutes' => 20,
            'late_tier2_max_minutes' => 40,
            'late_tier3_max_minutes' => 50,
            'late_penalty_amount' => 40000,
            'ontime_points' => 50,
            'late_tier1_points' => 35,
            'late_tier2_points' => 15,
            'late_tier3_points' => 5,
            'late_penalty_points' => 1,
        ];

        $resOntime = $this->service->calculatePointsAndPenalty('08:00:00', Carbon::parse('2026-11-20 08:10:00'), $rules);
        $this->assertEquals('Tepat waktu', $resOntime['status']);
        $this->assertEquals(50, $resOntime['points']);
        $this->assertEquals(0.00, $resOntime['penalty']);

        $resTier1 = $this->service->calculatePointsAndPenalty('08:00:00', Carbon::parse('2026-11-20 08:18:00'), $rules);
        $this->assertEquals('Terlambat (11-20 mnt)', $resTier1['status']);
        $this->assertEquals(35, $resTier1['points']);

        $resPenalty = $this->service->calculatePointsAndPenalty('08:00:00', Carbon::parse('2026-11-20 08:55:00'), $rules);
        $this->assertEquals('Terlambat (>50 mnt)', $resPenalty['status']);
        $this->assertEquals(1, $resPenalty['points']);
        $this->assertEquals(40000.00, $resPenalty['penalty']);
    }

    public function test_rotasi_shift_counts_as_paid_day_and_not_absent(): void
    {
        $rotasi = (object) [
            'status' => 'Rotasi Shift',
            'time_in' => null,
            'photo_in' => null,
        ];

        $this->assertTrue($this->service->isPaidAttendanceDay($rotasi));
        $this->assertSame(1, $this->service->countPaidDays(collect([$rotasi])));
        $this->assertSame(0, $this->service->countAbsentDays(collect([$rotasi])));
    }

    public function test_count_absent_days_includes_alpa_and_izin_without_attachment(): void
    {
        $alpa = (object) ['status' => 'Alpa', 'time_in' => null, 'photo_in' => null];
        $izinNoPhoto = (object) ['status' => 'Izin', 'time_in' => null, 'photo_in' => null];
        $izinWithPhoto = (object) ['status' => 'Izin', 'time_in' => null, 'photo_in' => 'attachments/izin.jpg'];
        $sakitNoPhoto = (object) ['status' => 'Sakit', 'time_in' => null, 'photo_in' => null];
        $rotasi = (object) ['status' => 'Rotasi Shift', 'time_in' => null, 'photo_in' => null];

        $collection = collect([$alpa, $izinNoPhoto, $izinWithPhoto, $sakitNoPhoto, $rotasi]);

        $this->assertTrue($this->service->isAbsentDay($alpa));
        $this->assertTrue($this->service->isAbsentDay($izinNoPhoto));
        $this->assertFalse($this->service->isAbsentDay($izinWithPhoto));
        $this->assertFalse($this->service->isAbsentDay($sakitNoPhoto));
        $this->assertFalse($this->service->isAbsentDay($rotasi));
        $this->assertSame(2, $this->service->countAbsentDays($collection));
    }

    public function test_calculate_point_tier_bonus(): void
    {
        $this->assertEquals(0.0, $this->service->calculatePointTierBonus(0));
        $this->assertEquals(0.0, $this->service->calculatePointTierBonus(499));
        $this->assertEquals(100000.0, $this->service->calculatePointTierBonus(500));
        $this->assertEquals(100000.0, $this->service->calculatePointTierBonus(749));
        $this->assertEquals(150000.0, $this->service->calculatePointTierBonus(750));
        $this->assertEquals(150000.0, $this->service->calculatePointTierBonus(899));
        $this->assertEquals(250000.0, $this->service->calculatePointTierBonus(900));
    }
}
