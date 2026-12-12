<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\FactorySetting;
use App\Models\ShiftSchedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ManualAttendanceAndScheduleTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUpTraits(): array
    {
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.database' => 'db_absensi',
        ]);

        return parent::setUpTraits();
    }

    public function test_admin_can_record_manual_masuk_with_time_in(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $emp = User::factory()->create([
            'nik' => 'TST-' . substr((string) microtime(true), -6),
            'role' => 'karyawan',
            'is_active' => true,
        ]);
        $factory = FactorySetting::current();

        $date = '2026-11-10';
        ShiftSchedule::create([
            'user_id' => $emp->id,
            'date' => $date,
            'shift_name' => 'Shift 1',
            'start_time' => $factory->shift1_start_time.':00',
            'end_time' => $factory->shift1_end_time.':00',
        ]);

        // Clock in exactly on shift start time
        $response = $this->actingAs($admin)->post(route('admin.manual.store'), [
            'user_id' => $emp->id,
            'status' => 'Masuk',
            'date' => $date,
            'time_in' => substr($factory->shift1_start_time, 0, 5),
            'notes' => 'Lupa absen pagi',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $att = Attendance::where('user_id', $emp->id)->whereDate('date', $date)->firstOrFail();
        $this->assertSame('Tepat waktu', $att->status);
        $this->assertSame(substr($factory->shift1_start_time, 0, 5).':00', $att->time_in);
        $this->assertSame((int) $factory->ontime_points, (int) $att->points_earned);
        $this->assertSame('Lupa absen pagi', $att->status_note);
    }

    public function test_izin_sakit_attachment_is_compressed_and_url_not_double_prefixed(): void
    {
        Storage::fake('public');

        $admin = User::where('role', 'admin')->firstOrFail();
        $emp = User::factory()->create([
            'nik' => 'TST-' . substr((string) microtime(true), -6),
            'role' => 'karyawan',
            'is_active' => true,
        ]);

        // Create a large 2400x1600 PNG in memory using GD
        $img = imagecreatetruecolor(2400, 1600);
        $color = imagecolorallocate($img, 30, 120, 200);
        imagefill($img, 0, 0, $color);
        $tmpPath = tempnam(sys_get_temp_dir(), 'izin_test_').'.png';
        imagepng($img, $tmpPath);
        imagedestroy($img);

        $file = new UploadedFile($tmpPath, 'surat_dokter.png', 'image/png', null, true);

        $response = $this->actingAs($admin)->post(route('admin.manual.store'), [
            'user_id' => $emp->id,
            'status' => 'Sakit',
            'date' => '2026-11-11',
            'attachment' => $file,
        ]);

        @unlink($tmpPath);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $att = Attendance::where('user_id', $emp->id)->whereDate('date', '2026-11-11')->firstOrFail();
        $this->assertNotNull($att->photo_in);
        $this->assertFalse(str_starts_with($att->photo_in, '/storage/'));
        $this->assertStringEndsWith('.jpg', $att->photo_in);
        Storage::disk('public')->assertExists($att->photo_in);

        // Verify resized <= 1024px
        $storedContent = Storage::disk('public')->get($att->photo_in);
        $info = getimagesizefromstring($storedContent);
        $this->assertSame(1024, $info[0]);
        $this->assertLessThanOrEqual(1024, $info[1]);

        // Verify photo_in_url does not double prefix /storage/
        $this->assertStringStartsWith('/storage/', $att->photo_in_url);
        $this->assertStringNotContainsString('/storage//storage/', $att->photo_in_url);

        // Verify legacy /storage/ value is also safely normalized
        $att->photo_in = '/storage/attendance_photos/legacy.jpg';
        $this->assertSame('/storage/attendance_photos/legacy.jpg', $att->photo_in_url);
    }

    public function test_admin_can_bulk_assign_employee_week_and_copy_previous_week(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $emp = User::factory()->create([
            'nik' => 'TST-' . substr((string) microtime(true), -6),
            'role' => 'karyawan',
            'is_active' => true,
        ]);

        $prevWeekStart = '2026-10-05';
        $nextWeekStart = '2026-10-12';

        // 1. Bulk assign employee to Shift 2 for the whole week
        $bulkResp = $this->actingAs($admin)->post(route('admin.schedule.bulk-employee'), [
            'user_id' => $emp->id,
            'week_start' => $prevWeekStart,
            'shift_name' => 'Shift 2',
        ]);

        $bulkResp->assertRedirect();
        $bulkResp->assertSessionHasNoErrors();

        $this->assertSame(
            7,
            ShiftSchedule::where('user_id', $emp->id)
                ->whereBetween('date', [$prevWeekStart, '2026-10-11'])
                ->where('shift_name', 'Shift 2')
                ->count()
        );

        // Change Sunday on previous week to Libur
        ShiftSchedule::where('user_id', $emp->id)
            ->whereDate('date', '2026-10-11')
            ->update(['shift_name' => 'Libur', 'start_time' => null, 'end_time' => null]);

        // 2. Copy previous week to next week
        $copyResp = $this->actingAs($admin)->post(route('admin.schedule.copy-previous'), [
            'week_start' => $nextWeekStart,
        ]);

        $copyResp->assertRedirect();
        $copyResp->assertSessionHasNoErrors();

        $this->assertSame(
            6,
            ShiftSchedule::where('user_id', $emp->id)
                ->whereBetween('date', [$nextWeekStart, '2026-10-17'])
                ->where('shift_name', 'Shift 2')
                ->count()
        );

        $copiedSunday = ShiftSchedule::where('user_id', $emp->id)
            ->whereDate('date', '2026-10-18')
            ->firstOrFail();
        $this->assertSame('Libur', $copiedSunday->shift_name);
        $this->assertNull($copiedSunday->start_time);
    }

    public function test_manual_attendance_defaults_to_today_and_supports_semua_filter(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $emp = User::factory()->create([
            'nik' => 'TST-' . substr((string) microtime(true), -6),
            'role' => 'karyawan',
            'is_active' => true,
        ]);

        $today = Carbon::now('Asia/Makassar')->toDateString();
        $oldDate = '2026-09-01';

        Attendance::create([
            'user_id' => $emp->id,
            'date' => $today,
            'status' => 'Tepat waktu',
            'time_in' => '08:00:00',
            'points_earned' => 30,
            'penalty_amount' => 0,
        ]);

        Attendance::create([
            'user_id' => $emp->id,
            'date' => $oldDate,
            'status' => 'Izin',
            'points_earned' => 0,
            'penalty_amount' => 0,
        ]);

        // Default page open without period param -> Hari Ini only
        $defaultResp = $this->actingAs($admin)->get(route('admin.manual', ['search' => $emp->nik]));
        $defaultResp->assertOk();
        $defaultResp->assertInertia(fn (Assert $page) => $page
            ->where('filters.period', 'Hari Ini')
            ->has('records.data', 1)
            ->where('records.data.0.date', $today)
        );

        // Explicit period=Semua -> returns both today and historical record
        $allResp = $this->actingAs($admin)->get(route('admin.manual', [
            'search' => $emp->nik,
            'period' => 'Semua',
        ]));
        $allResp->assertOk();
        $allResp->assertInertia(fn (Assert $page) => $page
            ->where('filters.period', 'Semua')
            ->has('records.data', 2)
        );
    }

    public function test_admin_can_record_rotasi_shift_and_employee_can_checkin_shift3_tonight(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $factory = FactorySetting::current();

        $emp = User::factory()->create([
            'nik' => 'ROT-' . substr((string) microtime(true), -6),
            'role' => 'karyawan',
            'is_active' => true,
        ]);

        try {
            Carbon::setTestNow(Carbon::parse('2026-11-20 08:15:00', 'Asia/Makassar'));
            $today = '2026-11-20';
            $tomorrow = '2026-11-21';

            // Today Shift 1, Tomorrow Shift 3 (00:00)
            ShiftSchedule::create([
                'user_id' => $emp->id,
                'date' => $today,
                'shift_name' => 'Shift 1',
                'start_time' => '08:00:00',
                'end_time' => '17:00:00',
            ]);
            ShiftSchedule::create([
                'user_id' => $emp->id,
                'date' => $tomorrow,
                'shift_name' => 'Shift 3',
                'start_time' => '00:00:00',
                'end_time' => '08:00:00',
            ]);

            // Before recording Rotasi Shift, employee shows up in today's alpa count on dashboard
            $beforeDash = $this->actingAs($admin)->get(route('admin.dashboard'));
            $beforeDash->assertOk();
            $alpaBefore = $beforeDash->original->getData()['page']['props']['stats']['alpa'];

            // Admin records Rotasi Shift for today
            $storeResp = $this->actingAs($admin)->post(route('admin.manual.store'), [
                'user_id' => $emp->id,
                'status' => 'Rotasi Shift',
                'date' => $today,
            ]);
            $storeResp->assertSessionHasNoErrors();

            $rotasiAtt = Attendance::where('user_id', $emp->id)->whereDate('date', $today)->firstOrFail();
            $this->assertSame('Rotasi Shift', $rotasiAtt->status);
            $this->assertNull($rotasiAtt->time_in);
            $this->assertSame(0, (int) $rotasiAtt->points_earned);
            $this->assertEquals(0.00, (float) $rotasiAtt->penalty_amount);

            // Dashboard alpa decreases by 1 because Rotasi Shift is not Alpa
            $afterDash = $this->actingAs($admin)->get(route('admin.dashboard'));
            $afterDash->assertOk();
            $alpaAfter = $afterDash->original->getData()['page']['props']['stats']['alpa'];
            $this->assertSame($alpaBefore - 1, $alpaAfter);

            // Employee cannot clock in for today's shift (08:15 WITA)
            $blockedResp = $this->actingAs($emp)->post(route('employee.attendance.store'), [
                'latitude' => (float) $factory->latitude,
                'longitude' => (float) $factory->longitude,
                'is_mock' => false,
                'photo' => 'data:image/jpeg;base64,' . base64_encode('fake-jpg'),
            ]);
            $blockedResp->assertSessionHasErrors('message');

            // At 23:40 WITA tonight, employee CAN clock in for tomorrow's Shift 3 (00:00)
            Carbon::setTestNow(Carbon::parse('2026-11-20 23:40:00', 'Asia/Makassar'));
            $shift3Resp = $this->actingAs($emp)->post(route('employee.attendance.store'), [
                'latitude' => (float) $factory->latitude,
                'longitude' => (float) $factory->longitude,
                'is_mock' => false,
                'photo' => 'data:image/jpeg;base64,' . base64_encode('fake-jpg'),
            ]);
            $shift3Resp->assertSessionHasNoErrors();

            $tomorrowAtt = Attendance::where('user_id', $emp->id)->whereDate('date', $tomorrow)->firstOrFail();
            $this->assertSame('Tepat waktu', $tomorrowAtt->status);
            $this->assertSame('23:40:00', $tomorrowAtt->time_in);
        } finally {
            Carbon::setTestNow();
        }
    }
}
