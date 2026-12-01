<?php

namespace Tests\Feature;

use App\Models\User;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class PayrollExportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.database' => 'db_absensi',
        ]);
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
        $sheet = $spreadsheet->getActiveSheet();

        $this->assertEquals('DAFTAR GAJI KARYAWAN', $sheet->getCell('A1')->getValue());
        $this->assertEquals('PREMIUM KRISTAL', $sheet->getCell('A2')->getValue());
        $this->assertEquals('BULAN NOVEMBER 2026', $sheet->getCell('A3')->getValue());

        // Table Header
        $this->assertEquals('NO', $sheet->getCell('A5')->getValue());
        $this->assertEquals('NAMA KARYAWAN', $sheet->getCell('B5')->getValue());
        $this->assertEquals('DIVISI', $sheet->getCell('C5')->getValue());
        $this->assertEquals('GAJI POKOK', $sheet->getCell('D5')->getValue());
        $this->assertEquals('HARI KERJA', $sheet->getCell('E5')->getValue());
        $this->assertEquals('ABSEN', $sheet->getCell('F5')->getValue());
        $this->assertEquals('POTONGAN', $sheet->getCell('G5')->getValue());
        $this->assertEquals('SISA GAJI', $sheet->getCell('H5')->getValue());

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
        $this->assertEquals('PT. PREMIUM ES KRISTAL GORONTALO', $sheet->getCell('A2')->getValue());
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
        $this->assertEquals('PT. PREMIUM ES KRISTAL GORONTALO', $sheet->getCell('A2')->getValue());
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
            'title' => 'Kasbon Operasional',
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
            'title' => 'Tunjangan Transport',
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

    public function test_days_absent_only_counts_alpa_and_izin_sakit_without_photo(): void
    {
        $admin = User::where('role', 'admin')->first();
        $employeeWithPhoto = User::find(21); // Kurnia Maatila has photo_in on 2026-11-21

        $responseView = $this->actingAs($admin)->get(route('admin.payroll', [
            'month' => 11,
            'year' => 2026,
        ]));
        $responseView->assertOk();
        $records = $responseView->viewData('page')['props']['records'];
        $empRecord = collect($records)->firstWhere('id', $employeeWithPhoto->id);

        $this->assertNotNull($empRecord);
        // Kurnia has Izin with photo uploaded on 2026-11-21, so it must not be counted as absent
        $this->assertEquals(0, $empRecord['daysAbsent']);
    }
}
