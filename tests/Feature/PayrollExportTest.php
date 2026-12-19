<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class PayrollExportTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
    }

    protected function setUpTraits(): array
    {
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.database' => 'db_absensi',
        ]);

        return parent::setUpTraits();
    }

    public function test_admin_can_export_payroll_excel_with_table_format(): void
    {
        $admin = User::where('role', 'admin')->first();

        $response = $this->actingAs($admin)->get(route('admin.payroll.export', [
            'month' => 11,
            'year' => 2026,
        ]));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $content = $response->streamedContent();
        $this->assertNotEmpty($content);

        // Load spreadsheet from streamed binary content
        $tempFile = tempnam(sys_get_temp_dir(), 'xlsx_test_');
        file_put_contents($tempFile, $content);

        $spreadsheet = IOFactory::load($tempFile);
        $sheet = $spreadsheet->getSheetByName('Rekap Gaji');
        $this->assertNotNull($sheet);

        $this->assertEquals('DAFTAR GAJI KARYAWAN', $sheet->getCell('B2')->getValue());
        $this->assertEquals('PREMIUM KRISTAL', $sheet->getCell('B3')->getValue());
        $this->assertEquals('BULAN NOVEMBER 2026', $sheet->getCell('B4')->getValue());

        // Table Header matching template columns (B6:M6 with H=HARI KERJA, G=REWARD)
        $this->assertEquals('NO', $sheet->getCell('B6')->getValue());
        $this->assertEquals('NAMA KARYAWAN', $sheet->getCell('C6')->getValue());
        $this->assertEquals('BAGIAN', $sheet->getCell('D6')->getValue());
        $this->assertEquals('GAJI POKOK', $sheet->getCell('E6')->getValue());
        $this->assertEquals('TUNJANGAN', $sheet->getCell('F6')->getValue());
        $this->assertEquals('REWARD', $sheet->getCell('G6')->getValue());
        $this->assertEquals('HARI KERJA', $sheet->getCell('H6')->getValue());
        $this->assertEquals('ABSEN', $sheet->getCell('I6')->getValue());
        $this->assertEquals('KAS BON', $sheet->getCell('K6')->getValue());
        $this->assertEquals('PINJAMAN / POTONGAN', $sheet->getCell('L6')->getValue());
        $this->assertEquals('SISA GAJI', $sheet->getCell('M6')->getValue());

        // Numeric / formula checks on first employee row (Row 7)
        $this->assertIsNumeric($sheet->getCell('E7')->getValue());
        $this->assertStringStartsWith('=', (string) $sheet->getCell('G7')->getValue());
        $this->assertStringStartsWith('=MAX(0,', (string) $sheet->getCell('M7')->getValue());

        @unlink($tempFile);
    }

    public function test_admin_can_export_schedule_excel(): void
    {
        $admin = User::where('role', 'admin')->first();

        $response = $this->actingAs($admin)->get(route('admin.schedule.export'));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $content = $response->streamedContent();
        $this->assertNotEmpty($content);

        $tempFile = tempnam(sys_get_temp_dir(), 'xlsx_sched_');
        file_put_contents($tempFile, $content);

        $spreadsheet = IOFactory::load($tempFile);
        $sheet = $spreadsheet->getActiveSheet();

        $this->assertEquals('JADWAL SHIFT KERJA KARYAWAN', $sheet->getCell('A1')->getValue());
        $this->assertEquals('PREMIUM ES KRISTAL GORONTALO', $sheet->getCell('A2')->getValue());
        $this->assertEquals('NO', $sheet->getCell('A5')->getValue());
        $this->assertEquals('NIK', $sheet->getCell('B5')->getValue());
        $this->assertEquals('NAMA KARYAWAN', $sheet->getCell('C5')->getValue());
        $this->assertEquals('DIVISI', $sheet->getCell('D5')->getValue());

        @unlink($tempFile);
    }

    public function test_admin_can_export_attendance_excel(): void
    {
        $admin = User::where('role', 'admin')->first();

        $response = $this->actingAs($admin)->get(route('admin.manual.export'));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $content = $response->streamedContent();
        $this->assertNotEmpty($content);

        $tempFile = tempnam(sys_get_temp_dir(), 'xlsx_att_');
        file_put_contents($tempFile, $content);

        $spreadsheet = IOFactory::load($tempFile);
        $sheet = $spreadsheet->getActiveSheet();

        $this->assertEquals('REKAPITULASI ABSENSI KARYAWAN', $sheet->getCell('A1')->getValue());
        $this->assertEquals('PREMIUM ES KRISTAL GORONTALO', $sheet->getCell('A2')->getValue());
        $this->assertEquals('NO', $sheet->getCell('A5')->getValue());
        $this->assertEquals('NIK', $sheet->getCell('B5')->getValue());
        $this->assertEquals('NAMA KARYAWAN', $sheet->getCell('C5')->getValue());
        $this->assertEquals('DIVISI', $sheet->getCell('D5')->getValue());

        @unlink($tempFile);
    }

    public function test_admin_can_export_attendance_excel_with_filters(): void
    {
        $admin = User::where('role', 'admin')->first();

        $response = $this->actingAs($admin)->get(route('admin.manual.export', [
            'division' => 'Produksi',
            'shift' => 'Shift 1',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
            'search' => 'Zul',
        ]));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_admin_can_add_kasbon_and_tunjangan_adjustments(): void
    {
        $admin = User::where('role', 'admin')->first();
        $employee = User::where('role', 'karyawan')->first();

        // Add Kasbon
        $responseKasbon = $this->actingAs($admin)->post(route('admin.payroll.adjustment'), [
            'user_id' => $employee->id,
            'month' => 11,
            'year' => 2026,
            'type' => 'kasbon',
            'title' => 'Kasbon',
            'amount' => 100000,
        ]);
        $responseKasbon->assertRedirect();
        $responseKasbon->assertSessionHas('success');

        // Add Tunjangan
        $responseTunjangan = $this->actingAs($admin)->post(route('admin.payroll.adjustment'), [
            'user_id' => $employee->id,
            'month' => 11,
            'year' => 2026,
            'type' => 'tunjangan',
            'title' => 'Tunjangan',
            'amount' => 150000,
        ]);
        $responseTunjangan->assertRedirect();
        $responseTunjangan->assertSessionHas('success');

        // Check Admin View data
        $responseView = $this->actingAs($admin)->get(route('admin.payroll', [
            'month' => 11,
            'year' => 2026,
        ]));
        $responseView->assertOk();
        $records = $responseView->viewData('page')['props']['records'];
        $empRecord = collect($records)->firstWhere('id', $employee->id);

        $this->assertNotNull($empRecord);
        $this->assertArrayHasKey('kasbon', $empRecord);
        $this->assertArrayHasKey('tunjangan', $empRecord);
        $this->assertArrayHasKey('monthlyBaseSalary', $empRecord);
        $this->assertArrayHasKey('daysAbsent', $empRecord);
        $this->assertArrayHasKey('absentPotongan', $empRecord);
        $this->assertArrayHasKey('jumlahGaji', $empRecord);
        $this->assertArrayHasKey('pinjamanPotongan', $empRecord);
        $this->assertArrayHasKey('jumlahPotongan', $empRecord);
        $this->assertArrayHasKey('totalGajiDiterima', $empRecord);
        $this->assertGreaterThanOrEqual(100000, $empRecord['kasbon']);
        $this->assertGreaterThanOrEqual(150000, $empRecord['tunjangan']);
    }

    public function test_days_absent_only_counts_alpa(): void
    {
        $admin = User::where('role', 'admin')->first();
        $employeeWithPhoto = User::find(21); // Kurnia Maatila has Izin with photo_in on 2026-11-21

        $responseView = $this->actingAs($admin)->get(route('admin.payroll', [
            'month' => 11,
            'year' => 2026,
        ]));
        $responseView->assertOk();
        $records = $responseView->viewData('page')['props']['records'];
        $empRecord = collect($records)->firstWhere('id', $employeeWithPhoto->id);

        $this->assertNotNull($empRecord);
        $this->assertEquals(0, $empRecord['daysAbsent']);
    }

    public function test_pinjaman_potongan_includes_absence_penalties_and_past_slip_deducts_alpa_daily_wage(): void
    {
        $admin = User::where('role', 'admin')->first();
        // User 16 (Ramdan Ahmad) has 1 Alpa (100k penalty) & 1 Izin without photo (50k penalty) in 2026-11, and 0 Terlambat
        $responseView = $this->actingAs($admin)->get(route('admin.payroll', [
            'month' => 11,
            'year' => 2026,
        ]));
        $responseView->assertOk();
        $records = $responseView->viewData('page')['props']['records'];
        $ramdan = collect($records)->firstWhere('id', 16);

        $this->assertNotNull($ramdan);
        $this->assertEquals(2, $ramdan['daysAbsent']); // Alpa (1) + Izin without attachment (1)
        $this->assertEquals((float) (2 * $ramdan['dailyWage']), (float) $ramdan['absentPotongan']); // Past period: 2 * dailyWage
        $this->assertEquals(150000.0, (float) $ramdan['pinjamanPotongan']); // Alpa (100k) + Izin no attachment (50k)
        $this->assertNotEmpty($ramdan['autoDeductions']);
        $this->assertContains('Potongan Alpa', array_column($ramdan['autoDeductions'], 'title'));
        $this->assertContains('Potongan Izin Tanpa Lampiran', array_column($ramdan['autoDeductions'], 'title'));
    }

    public function test_employee_cannot_clock_in_when_admin_already_recorded_absence(): void
    {
        $employee = User::where('role', 'karyawan')->first();
        $today = \Carbon\Carbon::now('Asia/Makassar')->toDateString();

        Attendance::updateOrCreate(
            ['user_id' => $employee->id, 'date' => $today],
            [
                'time_in' => null,
                'status' => 'Sakit',
                'points_earned' => 0,
                'penalty_amount' => 0,
            ]
        );

        $response = $this->actingAs($employee)->post(route('employee.attendance.store'), [
            'latitude' => 0.557914,
            'longitude' => 123.055948,
            'photo' => 'data:image/jpeg;base64,' . base64_encode('test'),
            'is_mock' => true,
        ]);

        $response->assertSessionHasErrors('message');
    }

    public function test_current_period_vs_past_period_slip_base_pay(): void
    {
        $admin = User::where('role', 'admin')->first();
        $now = \Carbon\Carbon::now('Asia/Makassar');

        // Current period
        $currResp = $this->actingAs($admin)->get(route('admin.payroll', [
            'month' => $now->month,
            'year' => $now->year,
        ]));
        $currResp->assertOk();
        $currProps = $currResp->viewData('page')['props'];
        $this->assertTrue($currProps['isCurrentPeriod']);
        $firstCurr = $currProps['records'][0];
        $this->assertEquals(
            (float) ($firstCurr['basePay'] + $firstCurr['tunjangan'] + $firstCurr['rewardBonus']),
            (float) $firstCurr['jumlahGaji']
        );

        // Past period (Nov 2026 when current is Dec 2026)
        $prevDate = $now->copy()->subMonth();
        $prevResp = $this->actingAs($admin)->get(route('admin.payroll', [
            'month' => $prevDate->month,
            'year' => $prevDate->year,
        ]));
        $prevResp->assertOk();
        $prevProps = $prevResp->viewData('page')['props'];
        $this->assertFalse($prevProps['isCurrentPeriod']);
        $firstPrev = $prevProps['records'][0];
        $this->assertEquals(
            (float) ($firstPrev['monthlyBaseSalary'] + $firstPrev['tunjangan'] + $firstPrev['rewardBonus']),
            (float) $firstPrev['jumlahGaji']
        );
    }

    public function test_login_strictly_enforces_selected_role(): void
    {
        $admin = User::where('role', 'admin')->first();
        $employee = User::where('role', 'karyawan')->first();

        // Employee credential with admin role selected -> blocked
        $respEmpAsAdmin = $this->post(route('login'), [
            'email' => $employee->nik,
            'password' => 'password',
            'role' => 'admin',
        ]);
        $respEmpAsAdmin->assertSessionHasErrors('email');
        $this->assertGuest();

        // Admin credential with karyawan role selected -> blocked
        $respAdminAsEmp = $this->post(route('login'), [
            'email' => $admin->email,
            'password' => 'admin123',
            'role' => 'karyawan',
        ]);
        $respAdminAsEmp->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_manual_attendance_uses_configured_absence_penalties(): void
    {
        $admin = User::where('role', 'admin')->first();
        $employee = User::where('role', 'karyawan')->where('is_active', true)->first();
        $factory = \App\Models\FactorySetting::current();
        $factory->update([
            'alpa_penalty_amount' => 125000,
            'izin_no_attachment_penalty' => 75000,
            'sakit_no_attachment_penalty' => 30000,
            'izin_sakit_with_attachment_penalty' => 15000,
        ]);

        $testDate = '2026-12-28';
        Attendance::where('user_id', $employee->id)->whereDate('date', $testDate)->delete();

        $this->actingAs($admin)->post(route('admin.manual.store'), [
            'user_id' => $employee->id,
            'status' => 'Alpa',
            'date' => $testDate,
        ])->assertRedirect();

        $attAlpa = Attendance::where('user_id', $employee->id)->whereDate('date', $testDate)->first();
        $this->assertNotNull($attAlpa);
        $this->assertEquals(125000.0, (float) $attAlpa->penalty_amount);

        $testDate2 = '2026-12-29';
        Attendance::where('user_id', $employee->id)->whereDate('date', $testDate2)->delete();

        $this->actingAs($admin)->post(route('admin.manual.store'), [
            'user_id' => $employee->id,
            'status' => 'Izin',
            'date' => $testDate2,
        ])->assertRedirect();

        $attIzin = Attendance::where('user_id', $employee->id)->whereDate('date', $testDate2)->first();
        $this->assertNotNull($attIzin);
        $this->assertEquals(75000.0, (float) $attIzin->penalty_amount);

        $testDate3 = '2026-12-30';
        Attendance::where('user_id', $employee->id)->whereDate('date', $testDate3)->delete();

        $this->actingAs($admin)->post(route('admin.manual.store'), [
            'user_id' => $employee->id,
            'status' => 'Sakit',
            'date' => $testDate3,
        ])->assertRedirect();

        $attSakit = Attendance::where('user_id', $employee->id)->whereDate('date', $testDate3)->first();
        $this->assertNotNull($attSakit);
        $this->assertEquals(30000.0, (float) $attSakit->penalty_amount);

        // Verify Payroll puts Alpa, Izin, and Sakit penalties into pinjamanPotongan, while current period absentPotongan stays 0
        $payrollResp = $this->actingAs($admin)->get(route('admin.payroll', [
            'month' => 12,
            'year' => 2026,
        ]));
        $payrollResp->assertOk();
        $empPayroll = collect($payrollResp->viewData('page')['props']['records'])->firstWhere('id', $employee->id);
        $this->assertNotNull($empPayroll);
        $this->assertEquals(0.0, (float) $empPayroll['absentPotongan']);
        $this->assertGreaterThanOrEqual(125000 + 75000 + 30000, $empPayroll['pinjamanPotongan']);
    }

    public function test_izin_with_and_without_attachment_payroll_rules(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');

        $admin = User::where('role', 'admin')->firstOrFail();
        $emp = User::factory()->create(['nik' => 'TST-IZN-01', 'role' => 'karyawan', 'is_active' => true]);
        \App\Models\EmployeeProfile::create([
            'user_id' => $emp->id,
            'employee_id' => $emp->nik,
            'division' => 'Produksi',
            'daily_wage' => 60000,
            'basic_salary' => 1800000,
        ]);

        $factory = \App\Models\FactorySetting::current();
        $factory->update([
            'izin_no_attachment_penalty' => 45000,
            'izin_sakit_with_attachment_penalty' => 15000,
        ]);

        $now = \Carbon\Carbon::now('Asia/Makassar');
        $d1 = $now->copy()->startOfMonth()->toDateString();
        $d2 = $now->copy()->startOfMonth()->addDay()->toDateString();

        // 1. Izin WITHOUT attachment -> salary NOT counted, penalty = 45000
        $this->actingAs($admin)->post(route('admin.manual.store'), [
            'user_id' => $emp->id,
            'status' => 'Izin',
            'date' => $d1,
        ])->assertRedirect();

        $attNoAttach = Attendance::where('user_id', $emp->id)->whereDate('date', $d1)->firstOrFail();
        $this->assertEquals(45000.0, (float) $attNoAttach->penalty_amount);

        // 2. Izin WITH attachment -> salary IS counted (60000), penalty = 0
        $img = imagecreatetruecolor(100, 100);
        $tmpPath = tempnam(sys_get_temp_dir(), 'izin_att_').'.png';
        imagepng($img, $tmpPath);
        imagedestroy($img);
        $file = new \Illuminate\Http\UploadedFile($tmpPath, 'izin.png', 'image/png', null, true);

        $this->actingAs($admin)->post(route('admin.manual.store'), [
            'user_id' => $emp->id,
            'status' => 'Izin',
            'date' => $d2,
            'attachment' => $file,
        ])->assertRedirect();
        @unlink($tmpPath);

        $attWithAttach = Attendance::where('user_id', $emp->id)->whereDate('date', $d2)->firstOrFail();
        $this->assertEquals(0.0, (float) $attWithAttach->penalty_amount);
        $this->assertNotNull($attWithAttach->photo_in);

        // Verify Payroll & Slip Gaji rules
        $payrollResp = $this->actingAs($admin)->get(route('admin.payroll', [
            'month' => $now->month,
            'year' => $now->year,
        ]));
        $payrollResp->assertOk();
        $empRec = collect($payrollResp->viewData('page')['props']['records'])->firstWhere('id', $emp->id);
        $this->assertNotNull($empRec);
        $this->assertEquals(1, $empRec['daysPresent']); // Only d2 (with attachment) counts as paid
        $this->assertEquals(1, $empRec['daysAbsent']); // Izin without attachment counts as Absen
        $this->assertEquals(60000.0, (float) $empRec['basePay']);
        $this->assertEquals(0.0, (float) $empRec['absentPotongan']); // Current period Slip Gaji Sementara does not apply Alpa daily wage deduction
        $this->assertEquals(45000.0, (float) $empRec['pinjamanPotongan']); // Izin without attachment penalty goes to Pinjaman/Potongan
        $this->assertEquals(15000.0, (float) $empRec['totalGajiDiterima']); // 60000 - 45000
    }

    public function test_admin_dashboard_shift_operations_counts_default_shift1_and_attendances(): void
    {
        $admin = User::where('role', 'admin')->first();
        $employee = User::where('role', 'karyawan')->where('is_active', true)->first();
        $today = \Carbon\Carbon::now('Asia/Makassar')->toDateString();

        // Simulate employee clocked in today without an explicit ShiftSchedule row (defaults to Shift 1)
        \App\Models\ShiftSchedule::where('user_id', $employee->id)->whereDate('date', $today)->delete();
        Attendance::updateOrCreate(
            ['user_id' => $employee->id, 'date' => $today],
            [
                'schedule_id' => null,
                'time_in' => '08:00:00',
                'status' => 'Tepat waktu',
                'points_earned' => 30,
                'penalty_amount' => 0,
            ]
        );

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));
        $response->assertOk();
        $shiftOps = collect($response->viewData('page')['props']['shiftOperations']);
        $shift1 = $shiftOps->firstWhere('name', 'Shift 1');

        $this->assertNotNull($shift1);
        $this->assertGreaterThan(0, $shift1['scheduledCount']);
        $this->assertGreaterThan(0, $shift1['attendedCount']);
    }

    public function test_admin_can_export_payslips_excel_with_4_cards_per_sheet(): void
    {
        $admin = User::where('role', 'admin')->first();

        // Ensure at least 5 karyawan exist in transaction so export splits across 2 sheets (4 + remaining)
        $existingCount = User::where('role', 'karyawan')->count();
        for ($i = $existingCount + 1; $i <= 5; $i++) {
            $u = User::create([
                'nik' => 'TST-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                'username' => 'testslip'.$i,
                'name' => 'Karyawan Slip '.$i,
                'email' => 'testslip'.$i.'@example.com',
                'role' => 'karyawan',
                'is_active' => true,
                'avatar' => 'KS',
                'password' => bcrypt('password'),
            ]);
            \App\Models\EmployeeProfile::create([
                'user_id' => $u->id,
                'division' => 'Produksi',
                'daily_wage' => 60000,
                'basic_salary' => 1800000,
            ]);
        }

        $totalEmployees = User::where('role', 'karyawan')->count();
        $expectedSlipSheets = (int) ceil($totalEmployees / 4);
        $expectedTotalSheets = 1 + $expectedSlipSheets + 1; // Rekap Gaji + Slip Gaji 1..N + Rekapan Point

        // Give the first employee a Tunjangan adjustment and 600 attendance points on past month (Oct 2026)
        $firstEmp = User::where('role', 'karyawan')->first();
        Attendance::create([
            'user_id' => $firstEmp->id,
            'date' => '2026-10-05',
            'time_in' => '08:00:00',
            'status' => 'Tepat waktu',
            'points_earned' => 600,
            'penalty_amount' => 0,
        ]);
        \App\Models\PayrollRecord::updateOrCreate(
            ['user_id' => $firstEmp->id, 'period_month' => 10, 'period_year' => 2026],
            [
                'days_present' => 20,
                'total_points' => 600,
                'base_pay' => 1000000,
                'reward_bonus' => 100000,
                'penalties_total' => 0,
                'net_salary' => 1250000,
                'status' => 'Draft',
                'adjustments' => [
                    ['id' => 'adj-tunj-1', 'type' => 'tunjangan', 'title' => 'Tunjangan Makan', 'amount' => 150000],
                    ['id' => 'adj-kasb-1', 'type' => 'kasbon', 'title' => 'Kasbon Harian', 'amount' => 50000],
                ],
            ]
        );

        // 1. Test combined past period export (Rekap Gaji + Slip Gaji 1..N + Rekapan Point)
        $response = $this->actingAs($admin)->get(route('admin.payroll.export', [
            'month' => 10,
            'year' => 2026,
        ]));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $tempFile = tempnam(sys_get_temp_dir(), 'xlsx_slips_');
        file_put_contents($tempFile, $response->streamedContent());

        $spreadsheet = IOFactory::load($tempFile);
        $this->assertEquals($expectedTotalSheets, $spreadsheet->getSheetCount());

        // Sheet 0: Rekap Gaji
        $rekapSheet = $spreadsheet->getSheet(0);
        $this->assertEquals('Rekap Gaji', $rekapSheet->getTitle());
        $this->assertEquals(150000, (float) $rekapSheet->getCell('F7')->getValue());
        $this->assertEquals(100000, (float) $rekapSheet->getCell('G7')->getCalculatedValue());
        $this->assertEquals(23.1796875, $rekapSheet->getColumnDimension('C')->getWidth());

        // Sheet 1: Slip Gaji 1
        $slipSheet1 = $spreadsheet->getSheet(1);
        $this->assertEquals('Slip Gaji 1', $slipSheet1->getTitle());
        $this->assertEquals('SLIP GAJI', $slipSheet1->getCell('C3')->getValue());
        $this->assertEquals('BULAN OKTOBER 2026', $slipSheet1->getCell('C4')->getValue());
        $this->assertEquals('ID Karyawan', $slipSheet1->getCell('C7')->getValue());
        $this->assertEquals('Divisi', $slipSheet1->getCell('C8')->getValue());
        $this->assertEquals('Gaji Pokok', $slipSheet1->getCell('C10')->getValue());
        $this->assertEquals('Tunjangan', $slipSheet1->getCell('C11')->getValue());
        $this->assertEquals("='Rekap Gaji'!F7", $slipSheet1->getCell('G11')->getValue());
        $this->assertEquals(150000, (float) $slipSheet1->getCell('G11')->getCalculatedValue());
        $this->assertEquals('Reward', $slipSheet1->getCell('C12')->getValue());
        $this->assertEquals('Jumlah Gaji', $slipSheet1->getCell('C13')->getValue());
        $this->assertEquals('Potongan Gaji :', $slipSheet1->getCell('C14')->getValue());
        $this->assertEquals('Pinjaman/Potongan', $slipSheet1->getCell('C17')->getValue());
        $this->assertEquals('Total Gaji Diterima', $slipSheet1->getCell('C19')->getValue());
        $this->assertEquals('05 November 2026', $slipSheet1->getCell('G21')->getValue());

        // Top-right & bottom-left & bottom-right cards exist on Slip Gaji 1
        $this->assertEquals('SLIP GAJI', $slipSheet1->getCell('K3')->getValue());
        $this->assertEquals('SLIP GAJI', $slipSheet1->getCell('C29')->getValue());
        $this->assertEquals('SLIP GAJI', $slipSheet1->getCell('K29')->getValue());

        // Slip Gaji 2 starts at Top-Left with 5th employee
        $slipSheet2 = $spreadsheet->getSheet(2);
        $this->assertEquals('Slip Gaji 2', $slipSheet2->getTitle());
        $this->assertEquals('SLIP GAJI', $slipSheet2->getCell('C3')->getValue());

        // Last Sheet: Rekapan Point
        $pointSheet = $spreadsheet->getSheet($expectedTotalSheets - 1);
        $this->assertEquals('Rekapan Point', $pointSheet->getTitle());
        $this->assertEquals('REKAP POINT OKTOBER 2026', $pointSheet->getCell('B2')->getValue());
        $this->assertEquals('BAGIAN', $pointSheet->getCell('D4')->getValue());
        $this->assertEquals('POIN', $pointSheet->getCell('E4')->getValue());
        $this->assertEquals('RUPIAH', $pointSheet->getCell('F4')->getValue());
        $this->assertEquals('ttd', $pointSheet->getCell('G4')->getValue());
        $this->assertEquals('FFB6DEE8', $pointSheet->getStyle('I4')->getFill()->getStartColor()->getARGB());
        $this->assertEquals(22.81640625, $pointSheet->getColumnDimension('C')->getWidth());
        $this->assertEquals(600, (int) $pointSheet->getCell('E5')->getValue());
        $this->assertEquals('=LOOKUP(E5,$I$5:$J$8)', $pointSheet->getCell('F5')->getValue());
        $this->assertEquals(100000, (float) $pointSheet->getCell('F5')->getCalculatedValue());

        @unlink($tempFile);

        // 2. Test current period (SLIP GAJI SEMENTARA + HARI label on Gaji Pokok)
        $now = \Carbon\Carbon::now('Asia/Makassar');
        $currResp = $this->actingAs($admin)->get(route('admin.payroll.export', [
            'month' => $now->month,
            'year' => $now->year,
        ]));
        $currResp->assertOk();

        $tempCurr = tempnam(sys_get_temp_dir(), 'xlsx_slips_curr_');
        file_put_contents($tempCurr, $currResp->streamedContent());
        $currSs = IOFactory::load($tempCurr);
        $currSlipSheet = $currSs->getSheet(1);
        $this->assertEquals('SLIP GAJI SEMENTARA', $currSlipSheet->getCell('C3')->getValue());
        $this->assertStringContainsString('HARI', (string) $currSlipSheet->getCell('F10')->getValue());

        @unlink($tempCurr);
    }

    public function test_admin_can_create_and_update_employee_employment_status_to_tetap(): void
    {
        $admin = User::where('role', 'admin')->first();

        $this->actingAs($admin)->post(route('admin.employees.store'), [
            'name' => 'Budi Tetap',
            'division' => 'Produksi',
            'employment_status' => 'Tetap',
            'daily_wage' => 55000,
        ])->assertRedirect();

        $created = User::where('name', 'Budi Tetap')->with('employeeProfile')->first();
        $this->assertNotNull($created);
        $this->assertEquals('Tetap', $created->employeeProfile->employment_status);

        $this->actingAs($admin)->put(route('admin.employees.update', $created->id), [
            'name' => 'Budi Tetap',
            'division' => 'Produksi',
            'employment_status' => 'Baru',
            'daily_wage' => 55000,
        ])->assertRedirect();

        $created->refresh();
        $this->assertEquals('Baru', $created->employeeProfile->employment_status);

        $this->actingAs($admin)->put(route('admin.employees.update', $created->id), [
            'name' => 'Budi Tetap',
            'division' => 'Produksi',
            'employment_status' => 'Tetap',
            'daily_wage' => 55000,
        ])->assertRedirect();

        $created->refresh();
        $this->assertEquals('Tetap', $created->employeeProfile->employment_status);
    }

    public function test_admin_forgot_and_reset_password_flow_only_allows_admin(): void
    {
        \Illuminate\Support\Facades\Notification::fake();

        $admin = User::where('role', 'admin')->first();
        $employee = User::where('role', 'karyawan')->first();

        $this->get(route('password.request'))->assertOk();

        // Karyawan email must be rejected
        $this->post(route('password.email'), [
            'email' => $employee->email,
        ])->assertSessionHasErrors('email');

        \Illuminate\Support\Facades\Notification::assertNothingSent();

        // Admin email receives ResetPassword notification
        $this->post(route('password.email'), [
            'email' => $admin->email,
        ])->assertSessionHas('status');

        $token = null;
        \Illuminate\Support\Facades\Notification::assertSentTo(
            $admin,
            \Illuminate\Auth\Notifications\ResetPassword::class,
            function ($notification) use (&$token) {
                $token = $notification->token;

                return ! empty($token);
            }
        );

        $this->assertNotNull($token);
        $this->get(route('password.reset', ['token' => $token, 'email' => $admin->email]))->assertOk();

        $this->post(route('password.store'), [
            'token' => $token,
            'email' => $admin->email,
            'password' => 'newadminpass123',
            'password_confirmation' => 'newadminpass123',
        ])->assertRedirect(route('login'));

        $admin->refresh();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('newadminpass123', $admin->password));
    }

    public function test_manual_attendance_and_employee_history_are_server_paginated_and_filtered(): void
    {
        $admin = User::where('role', 'admin')->first();
        $employee = User::where('role', 'karyawan')->where('is_active', true)->first();

        // Create 8 attendance records on distinct dates for the employee
        $dates = [];
        for ($i = 1; $i <= 8; $i++) {
            $d = sprintf('2026-10-%02d', $i);
            $dates[] = $d;
            Attendance::updateOrCreate(
                ['user_id' => $employee->id, 'date' => $d],
                [
                    'time_in' => '08:00:00',
                    'status' => $i <= 6 ? 'Tepat waktu' : 'Terlambat (1-15 mnt)',
                    'points_earned' => $i <= 6 ? 30 : 20,
                    'penalty_amount' => 0,
                ]
            );
        }

        // 1. Admin ManualAttendance returns max 6 items per page + accurate stats + recordedUserIds
        $adminResp = $this->actingAs($admin)->get(route('admin.manual', [
            'period' => 'Kustom',
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-08',
            'search' => $employee->nik,
            'check_date' => '2026-10-05',
        ]));
        $adminResp->assertOk();
        $adminProps = $adminResp->viewData('page')['props'];
        $this->assertCount(6, $adminProps['records']['data']);
        $this->assertEquals(8, $adminProps['records']['total']);
        $this->assertEquals(2, $adminProps['records']['last_page']);
        $this->assertEquals(8, $adminProps['stats']['hadir']);
        $this->assertEquals(2, $adminProps['stats']['terlambat']);
        $this->assertContains($employee->id, $adminProps['recordedUserIds']);

        // 2. Employee History returns max 6 items per page and supports status filter
        $empResp = $this->actingAs($employee)->get(route('employee.history', [
            'status' => 'Terlambat',
        ]));
        $empResp->assertOk();
        $empProps = $empResp->viewData('page')['props'];
        $this->assertLessThanOrEqual(6, count($empProps['records']['data']));
        $this->assertGreaterThanOrEqual(2, $empProps['records']['total']);
        foreach ($empProps['records']['data'] as $row) {
            $this->assertStringContainsString('Terlambat', $row['status']);
        }
    }

    public function test_dashboards_show_top3_while_payroll_pages_show_full_leaderboard_with_current_user_flag(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $activeEmployeesCount = User::where('role', 'karyawan')->where('is_active', true)->count();
        $targetEmp = User::where('role', 'karyawan')->where('is_active', true)->firstOrFail();

        $now = \Carbon\Carbon::now('Asia/Makassar');

        // Dashboards return max 3
        $adminDash = $this->actingAs($admin)->get(route('admin.dashboard'));
        $adminDash->assertOk();
        $this->assertLessThanOrEqual(3, count($adminDash->viewData('page')['props']['leaderboard']));

        $empDash = $this->actingAs($targetEmp)->get(route('employee.dashboard'));
        $empDash->assertOk();
        $this->assertLessThanOrEqual(3, count($empDash->viewData('page')['props']['leaderboard']));

        // Employee Poin Saya returns full active leaderboard & marks logged-in employee
        $empPayroll = $this->actingAs($targetEmp)->get(route('employee.payroll'));
        $empPayroll->assertOk();
        $empLb = $empPayroll->viewData('page')['props']['leaderboard'];
        $this->assertCount($activeEmployeesCount, $empLb);
        $marked = collect($empLb)->filter(fn ($r) => ! empty($r['isCurrentUser']));
        $this->assertCount(1, $marked);
        $this->assertEquals($targetEmp->id, $marked->first()['id']);

        // Admin Daftar Gaji returns full active leaderboard for selected period
        $adminPayroll = $this->actingAs($admin)->get(route('admin.payroll', [
            'month' => $now->month,
            'year' => $now->year,
        ]));
        $adminPayroll->assertOk();
        $adminLb = $adminPayroll->viewData('page')['props']['leaderboard'];
        $this->assertCount($activeEmployeesCount, $adminLb);
    }
}
