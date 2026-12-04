<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\PayrollRecord;
use App\Models\User;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Font;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollController extends Controller
{
    public function __construct(protected AttendanceService $attendanceService)
    {
    }

    /**
     * Display employee personal payroll view.
     */
    public function employeeView(Request $request): Response
    {
        $user = $request->user();
        $now = Carbon::now('Asia/Makassar');
        $month = $request->integer('month', $now->month);
        $year = $request->integer('year', $now->year);
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        $isCurrentPeriod = $year > $now->year || ($year === $now->year && $month >= $now->month);

        $payroll = PayrollRecord::firstOrCreate(
            [
                'user_id' => $user->id,
                'period_month' => $month,
                'period_year' => $year,
            ],
            [
                'days_present' => 0,
                'total_points' => 0,
                'base_pay' => 0,
                'reward_bonus' => 0,
                'penalties_total' => 0,
                'net_salary' => 0,
                'status' => 'Draft',
            ]
        );

        $dailyWage = (float) ($user->employeeProfile?->daily_wage ?? 50000.00);
        $monthlyBaseSalary = $dailyWage * $daysInMonth;

        $monthAttendances = Attendance::where('user_id', $user->id)
            ->whereMonth('date', $month)
            ->whereYear('date', $year)
            ->get();

        $days = $this->attendanceService->countPaidDays($monthAttendances);
        $daysAbsent = $this->attendanceService->countAbsentDays($monthAttendances);
        $pts = $monthAttendances->sum('points_earned');
        $denda = (float) $monthAttendances->sum('penalty_amount');
        $base = $days * $dailyWage;

        $bonus = 0.00;
        if ($pts >= 900) {
            $bonus = 250000.00;
        } elseif ($pts >= 750) {
            $bonus = 150000.00;
        } elseif ($pts >= 500) {
            $bonus = 100000.00;
        }

        $adjustments = $payroll->adjustments ?? [];
        $customBonus = collect($adjustments)->where('type', 'bonus')->sum('amount');
        $customTunjangan = collect($adjustments)->where('type', 'tunjangan')->sum('amount');
        $customKasbon = collect($adjustments)->where('type', 'kasbon')->sum('amount');
        $customPotongan = collect($adjustments)->where('type', 'potongan')->sum('amount');

        $attendancePenalties = (float) $monthAttendances->sum('penalty_amount');
        $totalBonus = $bonus + $customBonus;
        $totalPenalties = $attendancePenalties + $customPotongan;
        $net = max(0, $base + $totalBonus + $customTunjangan - $totalPenalties - $customKasbon);

        if ($payroll->status === 'Draft') {
            $payroll->days_present = $days;
            $payroll->total_points = $pts;
            $payroll->base_pay = $base;
            $payroll->reward_bonus = $totalBonus;
            $payroll->penalties_total = $totalPenalties;
            $payroll->net_salary = $net;
            $payroll->save();
        }

        return Inertia::render('Employee/Payroll', [
            'payroll' => [
                'month' => $month,
                'year' => $year,
                'totalPoints' => $payroll->total_points,
                'status' => $payroll->status,
            ],
        ]);
    }

    /**
     * Display admin payroll overview.
     */
    public function adminView(Request $request): Response
    {
        $now = Carbon::now('Asia/Makassar');
        $month = $request->integer('month', $now->month);
        $year = $request->integer('year', $now->year);
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        $isCurrentPeriod = $year > $now->year || ($year === $now->year && $month >= $now->month);

        $employees = User::where('role', 'karyawan')
            ->with(['employeeProfile', 'payrollRecords' => function ($q) use ($month, $year) {
                $q->where('period_month', $month)->where('period_year', $year);
            }])
            ->get();

        $rows = $employees->map(function ($emp) use ($month, $year, $daysInMonth, $isCurrentPeriod) {
            $payroll = $emp->payrollRecords->first();
            $dailyWage = (float) ($emp->employeeProfile?->daily_wage ?? 50000.00);
            $monthlyBaseSalary = $dailyWage * $daysInMonth;

            // Calculate attendance figures for this month
            $monthAttendances = Attendance::where('user_id', $emp->id)
                ->whereMonth('date', $month)
                ->whereYear('date', $year)
                ->get();

            $days = $this->attendanceService->countPaidDays($monthAttendances);
            $daysAbsent = $this->attendanceService->countAbsentDays($monthAttendances);
            $pts = $monthAttendances->sum('points_earned');
            $attendancePenalties = (float) $monthAttendances->sum('penalty_amount');
            $base = $days * $dailyWage;

            $autoDeductions = $monthAttendances
                ->filter(fn ($a) => (float) ($a->penalty_amount ?? 0) > 0)
                ->sortBy('date')
                ->map(function ($a) {
                    $status = (string) ($a->status ?? '');
                    if ($status === 'Alpa') {
                        $title = 'Potongan Alpa';
                    } elseif (str_contains($status, 'Izin')) {
                        $title = empty($a->photo_in) ? 'Potongan Izin Tanpa Lampiran' : 'Potongan Izin';
                    } elseif (str_contains($status, 'Sakit')) {
                        $title = empty($a->photo_in) ? 'Potongan Sakit Tanpa Lampiran' : 'Potongan Sakit Ada Lampiran';
                    } elseif (str_contains($status, 'Terlambat')) {
                        $title = "Denda {$status}";
                    } else {
                        $title = $status !== '' ? "Potongan {$status}" : 'Potongan Absensi';
                    }

                    return [
                        'id' => $a->id,
                        'title' => $title,
                        'status' => $status,
                        'date' => $a->date ? $a->date->toDateString() : '',
                        'amount' => (float) $a->penalty_amount,
                    ];
                })
                ->values()
                ->all();

            $tierBonus = 0.00;
            if ($pts >= 900) {
                $tierBonus = 250000.00;
            } elseif ($pts >= 750) {
                $tierBonus = 150000.00;
            } elseif ($pts >= 500) {
                $tierBonus = 100000.00;
            }

            if (! $payroll) {
                $net = max(0, $base + $tierBonus - $attendancePenalties);
                $absentPotongan = $isCurrentPeriod ? 0.00 : (float) ($daysAbsent * $dailyWage);
                $pinjamanPotongan = $attendancePenalties;
                $slipBasePay = $isCurrentPeriod ? $base : $monthlyBaseSalary;
                $jumlahGaji = (float) ($slipBasePay + $tierBonus);
                $jumlahPotongan = (float) ($absentPotongan + $pinjamanPotongan);
                $totalGajiDiterima = (float) max(0, $jumlahGaji - $jumlahPotongan);

                return [
                    'id' => $emp->id,
                    'payrollId' => null,
                    'nik' => $emp->nik,
                    'username' => $emp->username,
                    'name' => $emp->name,
                    'division' => $emp->employeeProfile?->division ?? 'Produksi',
                    'isActive' => (bool) $emp->is_active,
                    'dailyWage' => $dailyWage,
                    'monthlyBaseSalary' => $monthlyBaseSalary,
                    'daysPresent' => $days,
                    'daysAbsent' => $daysAbsent,
                    'absentPotongan' => $absentPotongan,
                    'totalPoints' => $pts,
                    'basePay' => $base,
                    'rewardBonus' => $tierBonus,
                    'tunjangan' => 0.00,
                    'jumlahGaji' => $jumlahGaji,
                    'kasbon' => 0.00,
                    'pinjamanPotongan' => $pinjamanPotongan,
                    'penaltiesTotal' => $attendancePenalties,
                    'jumlahPotongan' => $jumlahPotongan,
                    'totalGajiDiterima' => $totalGajiDiterima,
                    'netSalary' => $net,
                    'status' => 'Draft',
                    'adjustments' => [],
                    'autoDeductions' => $autoDeductions,
                ];
            }

            $adjustments = $payroll->adjustments ?? [];
            $customBonus = collect($adjustments)->where('type', 'bonus')->sum('amount');
            $customTunjangan = collect($adjustments)->where('type', 'tunjangan')->sum('amount');
            $customKasbon = collect($adjustments)->where('type', 'kasbon')->sum('amount');
            $customPotongan = collect($adjustments)->where('type', 'potongan')->sum('amount');

            $totalBonus = $tierBonus + $customBonus;
            $totalPenalties = $attendancePenalties + $customPotongan;
            $net = max(0, $base + $totalBonus + $customTunjangan - $totalPenalties - $customKasbon);

            $absentPotongan = $isCurrentPeriod ? 0.00 : (float) ($daysAbsent * $dailyWage);
            $pinjamanPotongan = (float) $totalPenalties;
            $slipBasePay = $isCurrentPeriod ? $base : $monthlyBaseSalary;
            $jumlahGaji = (float) ($slipBasePay + $customTunjangan + $totalBonus);
            $jumlahPotongan = (float) ($absentPotongan + $customKasbon + $pinjamanPotongan);
            $totalGajiDiterima = (float) max(0, $jumlahGaji - $jumlahPotongan);

            if ($payroll->status === 'Draft') {
                $payroll->update([
                    'days_present' => $days,
                    'total_points' => $pts,
                    'base_pay' => $base,
                    'reward_bonus' => $totalBonus,
                    'penalties_total' => $totalPenalties,
                    'net_salary' => $net,
                ]);
            }

            return [
                'id' => $emp->id,
                'payrollId' => $payroll->id,
                'nik' => $emp->nik,
                'username' => $emp->username,
                'name' => $emp->name,
                'division' => $emp->employeeProfile?->division ?? 'Produksi',
                'isActive' => (bool) $emp->is_active,
                'dailyWage' => $dailyWage,
                'monthlyBaseSalary' => $monthlyBaseSalary,
                'daysPresent' => $payroll->days_present,
                'daysAbsent' => $daysAbsent,
                'absentPotongan' => $absentPotongan,
                'totalPoints' => $payroll->total_points,
                'basePay' => (float) $payroll->base_pay,
                'rewardBonus' => (float) $payroll->reward_bonus,
                'tunjangan' => (float) $customTunjangan,
                'jumlahGaji' => $jumlahGaji,
                'kasbon' => (float) $customKasbon,
                'pinjamanPotongan' => $pinjamanPotongan,
                'penaltiesTotal' => (float) $totalPenalties,
                'jumlahPotongan' => $jumlahPotongan,
                'totalGajiDiterima' => $totalGajiDiterima,
                'netSalary' => (float) $payroll->net_salary,
                'status' => $payroll->status,
                'adjustments' => $adjustments,
                'autoDeductions' => $autoDeductions,
            ];
        });

        $activeRows = $rows->where('isActive', true);
        $totalGajiKotor = $activeRows->sum('basePay');
        $totalBonusReward = $activeRows->sum('rewardBonus');
        $totalDenda = $activeRows->sum('penaltiesTotal');
        $totalPengeluaranBersih = $activeRows->sum('netSalary');

        return Inertia::render('Admin/Payroll', [
            'month' => $month,
            'year' => $year,
            'isCurrentPeriod' => $isCurrentPeriod,
            'records' => $rows->values()->all(),
            'summary' => [
                'totalBasePay' => $totalGajiKotor,
                'totalBonus' => $totalBonusReward,
                'totalDenda' => $totalDenda,
                'totalNet' => $totalPengeluaranBersih,
            ],
        ]);
    }

    /**
     * Export payroll data as Excel (.xlsx).
     */
    public function export(Request $request): StreamedResponse
    {
        $now = Carbon::now('Asia/Makassar');
        $month = $request->integer('month', $now->month);
        $year = $request->integer('year', $now->year);
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        $isCurrentPeriod = $year > $now->year || ($year === $now->year && $month >= $now->month);

        $monthNamesUpper = [
            1 => 'JANUARI', 2 => 'FEBRUARI', 3 => 'MARET', 4 => 'APRIL',
            5 => 'MEI', 6 => 'JUNI', 7 => 'JULI', 8 => 'AGUSTUS',
            9 => 'SEPTEMBER', 10 => 'OKTOBER', 11 => 'NOVEMBER', 12 => 'DESEMBER',
        ];
        $monthNameUpper = $monthNamesUpper[$month] ?? strtoupper(Carbon::create($year, $month, 1)->translatedFormat('F'));

        $indonesianMonths = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $signDate = $now->format('j') . ' ' . ($indonesianMonths[$now->month] ?? $now->format('F')) . ' ' . $now->year;

        $fileName = sprintf('rekap_gaji_%s_%s.xlsx', $year, str_pad((string) $month, 2, '0', STR_PAD_LEFT));

        $employees = User::where('role', 'karyawan')
            ->with(['employeeProfile', 'payrollRecords' => function ($q) use ($month, $year) {
                $q->where('period_month', $month)->where('period_year', $year);
            }])
            ->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Rekap Gaji');

        // Header Title Block
        $sheet->setCellValue('A1', 'DAFTAR GAJI KARYAWAN');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);

        $sheet->setCellValue('A2', 'PREMIUM KRISTAL');
        $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(11);

        $sheet->setCellValue('A3', 'BULAN ' . $monthNameUpper . ' ' . $year);
        $sheet->getStyle('A3')->getFont()->setBold(true)->setSize(11);

        // Table Header
        $headers = ['NO', 'NAMA KARYAWAN', 'DIVISI', 'GAJI POKOK', 'TUNJANGAN', 'HARI KERJA', 'ABSEN', 'KASBON', 'POTONGAN', 'SISA GAJI'];
        $sheet->fromArray($headers, null, 'A5');
        $sheet->getStyle('A5:J5')->getFont()->setBold(true);
        $sheet->getStyle('A5:J5')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFF1F5F9');
        $sheet->getStyle('A5:J5')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getRowDimension(5)->setRowHeight(25);

        $totalGajiPokok = 0;
        $totalTunjangan = 0;
        $totalKasbon = 0;
        $totalPotongan = 0;
        $totalSisaGaji = 0;
        $startRow = 6;
        $currentRow = $startRow;

        foreach ($employees as $idx => $emp) {
            $payroll = $emp->payrollRecords->first();
            $dailyWage = (float) ($emp->employeeProfile?->daily_wage ?? 50000.00);
            $monthlyBaseSalary = $dailyWage * $daysInMonth;

            $monthAttendances = Attendance::where('user_id', $emp->id)
                ->whereMonth('date', $month)
                ->whereYear('date', $year)
                ->get();

            $days = $this->attendanceService->countPaidDays($monthAttendances);
            $daysAbsent = $this->attendanceService->countAbsentDays($monthAttendances);
            $pts = $monthAttendances->sum('points_earned');
            $attendancePenalties = (float) $monthAttendances->sum('penalty_amount');
            $base = $days * $dailyWage;

            $autoDeductions = $monthAttendances
                ->filter(fn ($a) => (float) ($a->penalty_amount ?? 0) > 0)
                ->sortBy('date')
                ->map(function ($a) {
                    $status = (string) ($a->status ?? '');
                    if ($status === 'Alpa') {
                        $title = 'Potongan Alpa';
                    } elseif (str_contains($status, 'Izin')) {
                        $title = empty($a->photo_in) ? 'Potongan Izin Tanpa Lampiran' : 'Potongan Izin';
                    } elseif (str_contains($status, 'Sakit')) {
                        $title = empty($a->photo_in) ? 'Potongan Sakit Tanpa Lampiran' : 'Potongan Sakit Ada Lampiran';
                    } elseif (str_contains($status, 'Terlambat')) {
                        $title = "Denda {$status}";
                    } else {
                        $title = $status !== '' ? "Potongan {$status}" : 'Potongan Absensi';
                    }

                    return [
                        'id' => $a->id,
                        'title' => $title,
                        'status' => $status,
                        'date' => $a->date ? $a->date->toDateString() : '',
                        'amount' => (float) $a->penalty_amount,
                    ];
                })
                ->values()
                ->all();

            $tierBonus = 0.00;
            if ($pts >= 900) {
                $tierBonus = 250000.00;
            } elseif ($pts >= 750) {
                $tierBonus = 150000.00;
            } elseif ($pts >= 500) {
                $tierBonus = 100000.00;
            }

            $adjustments = $payroll ? ($payroll->adjustments ?? []) : [];
            $customBonus = collect($adjustments)->where('type', 'bonus')->sum('amount');
            $customTunjangan = collect($adjustments)->where('type', 'tunjangan')->sum('amount');
            $customKasbon = collect($adjustments)->where('type', 'kasbon')->sum('amount');
            $customPotongan = collect($adjustments)->where('type', 'potongan')->sum('amount');

            $penalties = $attendancePenalties + $customPotongan;
            $absentPotongan = $isCurrentPeriod ? 0.00 : (float) ($daysAbsent * $dailyWage);
            $bonus = $tierBonus + $customBonus;
            $slipBasePay = $isCurrentPeriod ? $base : $monthlyBaseSalary;
            $net = max(0, $slipBasePay + $bonus + $customTunjangan - $absentPotongan - $penalties - $customKasbon);

            if ($payroll && $payroll->status !== 'Draft') {
                $days = (int) $payroll->days_present;
                $base = (float) $payroll->base_pay;
                $bonus = (float) $payroll->reward_bonus;
                $penalties = (float) $payroll->penalties_total;
                $slipBasePay = $isCurrentPeriod ? $base : $monthlyBaseSalary;
                $net = max(0, $slipBasePay + $bonus + $customTunjangan - $absentPotongan - $penalties - $customKasbon);
            }

            if (! $emp->is_active) {
                $monthlyBaseSalary = 0;
                $days = 0;
                $daysAbsent = 0;
                $base = 0;
                $bonus = 0;
                $customTunjangan = 0;
                $customKasbon = 0;
                $penalties = 0;
                $absentPotongan = 0;
                $net = 0;
            }

            $totalPotonganCol = $penalties + $absentPotongan;

            $totalGajiPokok += $monthlyBaseSalary;
            $totalTunjangan += $customTunjangan;
            $totalKasbon += $customKasbon;
            $totalPotongan += $totalPotonganCol;
            $totalSisaGaji += $net;

            $formattedGajiPokok = 'Rp ' . number_format($monthlyBaseSalary, 0, ',', '.');
            $formattedTunjangan = 'Rp ' . number_format($customTunjangan, 0, ',', '.');
            $formattedKasbon = $customKasbon > 0 ? ('- Rp ' . number_format($customKasbon, 0, ',', '.')) : 'Rp 0';
            $formattedPotongan = $totalPotonganCol > 0 ? ('- Rp ' . number_format($totalPotonganCol, 0, ',', '.')) : 'Rp 0';
            $formattedSisaGaji = 'Rp ' . number_format($net, 0, ',', '.');

            $sheet->setCellValue("A{$currentRow}", $idx + 1);
            $sheet->setCellValue("B{$currentRow}", $emp->name);
            $sheet->setCellValue("C{$currentRow}", $emp->employeeProfile?->division ?? 'Produksi');
            $sheet->setCellValue("D{$currentRow}", $formattedGajiPokok);
            $sheet->setCellValue("E{$currentRow}", $formattedTunjangan);
            $sheet->setCellValue("F{$currentRow}", $days . ' Hari');
            $sheet->setCellValue("G{$currentRow}", $daysAbsent . ' Hari');
            $sheet->setCellValue("H{$currentRow}", $formattedKasbon);
            $sheet->setCellValue("I{$currentRow}", $formattedPotongan);
            $sheet->setCellValue("J{$currentRow}", $formattedSisaGaji);

            $sheet->getStyle("A{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("D{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("E{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("F{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("G{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("H{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("I{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("J{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("J{$currentRow}")->getFont()->setBold(true);

            $currentRow++;
        }

        // Total Row
        $sheet->mergeCells("A{$currentRow}:C{$currentRow}");
        $sheet->setCellValue("A{$currentRow}", 'TOTAL GAJI');
        $sheet->setCellValue("D{$currentRow}", 'Rp ' . number_format($totalGajiPokok, 0, ',', '.'));
        $sheet->setCellValue("E{$currentRow}", 'Rp ' . number_format($totalTunjangan, 0, ',', '.'));
        $sheet->setCellValue("H{$currentRow}", $totalKasbon > 0 ? ('- Rp ' . number_format($totalKasbon, 0, ',', '.')) : 'Rp 0');
        $sheet->setCellValue("I{$currentRow}", $totalPotongan > 0 ? ('- Rp ' . number_format($totalPotongan, 0, ',', '.')) : 'Rp 0');
        $sheet->setCellValue("J{$currentRow}", 'Rp ' . number_format($totalSisaGaji, 0, ',', '.'));

        $sheet->getStyle("A{$currentRow}:J{$currentRow}")->getFont()->setBold(true);
        $sheet->getStyle("A{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("D{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("E{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("H{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("I{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("J{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("A{$currentRow}:J{$currentRow}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFF8FAFC');

        // Apply Borders to entire table
        $tableRange = "A5:J{$currentRow}";
        $sheet->getStyle($tableRange)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FFCBD5E1');

        // Signatures Block
        $signDateRow = $currentRow + 2;
        $sheet->mergeCells("I{$signDateRow}:J{$signDateRow}");
        $sheet->setCellValue("I{$signDateRow}", 'Gorontalo, ' . $signDate);
        $sheet->getStyle("I{$signDateRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $signTitleRow = $signDateRow + 1;
        $sheet->setCellValue("B{$signTitleRow}", 'Menyetujui,');
        $sheet->getStyle("B{$signTitleRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->mergeCells("I{$signTitleRow}:J{$signTitleRow}");
        $sheet->setCellValue("I{$signTitleRow}", 'Diajukan Oleh,');
        $sheet->getStyle("I{$signTitleRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $signNameRow = $signTitleRow + 4;
        $sheet->setCellValue("B{$signNameRow}", 'MOH ZUHRI BADIARAD');
        $sheet->getStyle("B{$signNameRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("B{$signNameRow}")->getFont()->setBold(true);
        $sheet->mergeCells("I{$signNameRow}:J{$signNameRow}");
        $sheet->setCellValue("I{$signNameRow}", 'MOHAMAD RAFLI S BADIARAD');
        $sheet->getStyle("I{$signNameRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("I{$signNameRow}")->getFont()->setBold(true);

        // Auto-fit all column widths
        foreach (range('A', 'J') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /**
     * Add manual bonus or deduction adjustment to an employee's payroll.
     */
    public function addAdjustment(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'min:2020'],
            'type' => ['required', 'string', 'in:bonus,tunjangan,kasbon,potongan'],
            'title' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:1'],
        ]);

        $user = User::findOrFail($validated['user_id']);
        $month = $validated['month'];
        $year = $validated['year'];
        $dailyWage = (float) ($user->employeeProfile?->daily_wage ?? 50000.00);

        // Get or create payroll record
        $payroll = PayrollRecord::firstOrCreate(
            [
                'user_id' => $user->id,
                'period_month' => $month,
                'period_year' => $year,
            ],
            [
                'days_present' => 0,
                'total_points' => 0,
                'base_pay' => 0,
                'reward_bonus' => 0,
                'penalties_total' => 0,
                'net_salary' => 0,
                'status' => 'Draft',
                'adjustments' => [],
            ]
        );

        // Recalculate base figures from attendances
        $monthAttendances = Attendance::where('user_id', $user->id)
            ->whereMonth('date', $month)
            ->whereYear('date', $year)
            ->get();

        $days = $this->attendanceService->countPaidDays($monthAttendances);
        $pts = $monthAttendances->sum('points_earned');
        $attendancePenalties = (float) $monthAttendances->sum('penalty_amount');
        $basePay = $days * $dailyWage;

        $tierBonus = 0.00;
        if ($pts >= 900) {
            $tierBonus = 250000.00;
        } elseif ($pts >= 750) {
            $tierBonus = 150000.00;
        } elseif ($pts >= 500) {
            $tierBonus = 100000.00;
        }

        $currentAdjustments = $payroll->adjustments ?? [];
        $newAdj = [
            'id' => 'ADJ-'.now()->timestamp.'-'.rand(100, 999),
            'type' => $validated['type'],
            'title' => $validated['title'],
            'amount' => (float) $validated['amount'],
            'date' => Carbon::now('Asia/Makassar')->toDateString(),
        ];
        $currentAdjustments[] = $newAdj;

        $customBonus = collect($currentAdjustments)->where('type', 'bonus')->sum('amount');
        $customTunjangan = collect($currentAdjustments)->where('type', 'tunjangan')->sum('amount');
        $customKasbon = collect($currentAdjustments)->where('type', 'kasbon')->sum('amount');
        $customPotongan = collect($currentAdjustments)->where('type', 'potongan')->sum('amount');

        $totalBonus = $tierBonus + $customBonus;
        $totalPenalties = $attendancePenalties + $customPotongan;
        $netSalary = max(0, $basePay + $totalBonus + $customTunjangan - $totalPenalties - $customKasbon);

        $payroll->update([
            'days_present' => $days,
            'total_points' => $pts,
            'base_pay' => $basePay,
            'reward_bonus' => $totalBonus,
            'penalties_total' => $totalPenalties,
            'net_salary' => $netSalary,
            'adjustments' => $currentAdjustments,
        ]);

        $typeLabels = [
            'bonus' => 'Bonus',
            'tunjangan' => 'Tunjangan',
            'kasbon' => 'Kasbon',
            'potongan' => 'Pinjaman / Potongan',
        ];
        $typeLabel = $typeLabels[$validated['type']] ?? 'Penyesuaian';

        return back()->with('success', "{$typeLabel} sebesar Rp ".number_format($validated['amount'], 0, ',', '.')." berhasil ditambahkan untuk {$user->name}.");
    }

    /**
     * Remove manual adjustment.
     */
    public function removeAdjustment(int $recordId, string $adjId): RedirectResponse
    {
        $payroll = PayrollRecord::findOrFail($recordId);
        $user = $payroll->user;
        $dailyWage = (float) ($user->employeeProfile?->daily_wage ?? 50000.00);

        $monthAttendances = Attendance::where('user_id', $user->id)
            ->whereMonth('date', $payroll->period_month)
            ->whereYear('date', $payroll->period_year)
            ->get();

        $days = $this->attendanceService->countPaidDays($monthAttendances);
        $pts = $monthAttendances->sum('points_earned');
        $attendancePenalties = (float) $monthAttendances->sum('penalty_amount');
        $basePay = $days * $dailyWage;

        $tierBonus = 0.00;
        if ($pts >= 900) {
            $tierBonus = 250000.00;
        } elseif ($pts >= 750) {
            $tierBonus = 150000.00;
        } elseif ($pts >= 500) {
            $tierBonus = 100000.00;
        }

        $currentAdjustments = collect($payroll->adjustments ?? [])
            ->filter(fn ($a) => ($a['id'] ?? '') !== $adjId)
            ->values()
            ->all();

        $customBonus = collect($currentAdjustments)->where('type', 'bonus')->sum('amount');
        $customTunjangan = collect($currentAdjustments)->where('type', 'tunjangan')->sum('amount');
        $customKasbon = collect($currentAdjustments)->where('type', 'kasbon')->sum('amount');
        $customPotongan = collect($currentAdjustments)->where('type', 'potongan')->sum('amount');

        $totalBonus = $tierBonus + $customBonus;
        $totalPenalties = $attendancePenalties + $customPotongan;
        $netSalary = max(0, $basePay + $totalBonus + $customTunjangan - $totalPenalties - $customKasbon);

        $payroll->update([
            'days_present' => $days,
            'total_points' => $pts,
            'base_pay' => $basePay,
            'reward_bonus' => $totalBonus,
            'penalties_total' => $totalPenalties,
            'net_salary' => $netSalary,
            'adjustments' => $currentAdjustments,
        ]);

        return back()->with('success', 'Penyesuaian gaji berhasil dihapus.');
    }

    /**
     * Export all employees' payslips as Excel (.xlsx) with 4 slips per sheet (2x2 grid).
     */
    public function exportSlips(Request $request): StreamedResponse
    {
        $now = Carbon::now('Asia/Makassar');
        $month = $request->integer('month', $now->month);
        $year = $request->integer('year', $now->year);
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        $isCurrentPeriod = $year > $now->year || ($year === $now->year && $month >= $now->month);

        $monthNamesUpper = [
            1 => 'JANUARI', 2 => 'FEBRUARI', 3 => 'MARET', 4 => 'APRIL',
            5 => 'MEI', 6 => 'JUNI', 7 => 'JULI', 8 => 'AGUSTUS',
            9 => 'SEPTEMBER', 10 => 'OKTOBER', 11 => 'NOVEMBER', 12 => 'DESEMBER',
        ];
        $indonesianMonths = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        $monthNameUpper = $monthNamesUpper[$month] ?? strtoupper(Carbon::create($year, $month, 1)->translatedFormat('F'));
        $nextMonth = $month === 12 ? 1 : $month + 1;
        $nextYear = $month === 12 ? $year + 1 : $year;
        $signatureDate = '05 '.($indonesianMonths[$nextMonth] ?? 'Oktober').' '.$nextYear;

        $employees = User::where('role', 'karyawan')
            ->with(['employeeProfile', 'payrollRecords' => function ($q) use ($month, $year) {
                $q->where('period_month', $month)->where('period_year', $year);
            }])
            ->get();

        $slips = $employees->map(
            fn (User $emp) => $this->computeEmployeeSlipData($emp, $month, $year, $daysInMonth, $isCurrentPeriod)
        )->values();

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);

        $chunks = $slips->isEmpty() ? collect([collect()]) : $slips->chunk(4);
        $logoPath = public_path('images/logo-premium.png');
        $hasLogo = is_file($logoPath);

        foreach ($chunks->values() as $sheetIdx => $chunk) {
            $sheet = $sheetIdx === 0
                ? $spreadsheet->getActiveSheet()
                : $spreadsheet->createSheet($sheetIdx);
            $sheet->setTitle('Slip Gaji '.($sheetIdx + 1));

            $this->configureSlipSheet($sheet);

            $cards = $chunk->values();
            $slots = [
                0 => ['rowOffset' => 0, 'colOffset' => 0],
                1 => ['rowOffset' => 0, 'colOffset' => 8],
                2 => ['rowOffset' => 26, 'colOffset' => 0],
                3 => ['rowOffset' => 26, 'colOffset' => 8],
            ];

            foreach ($cards as $slotIdx => $slipData) {
                $pos = $slots[$slotIdx];
                $this->renderSlipCard(
                    $sheet,
                    $slipData,
                    $pos['rowOffset'],
                    $pos['colOffset'],
                    $monthNameUpper,
                    $year,
                    $signatureDate,
                    $isCurrentPeriod,
                    $hasLogo ? $logoPath : null
                );
            }

            // Center vertical divider column (I) matching template when right-hand slips exist
            if ($cards->count() > 1) {
                $sheet->getStyle('I2:I27')->getBorders()->applyFromArray([
                    'left' => ['borderStyle' => Border::BORDER_MEDIUM],
                    'right' => ['borderStyle' => Border::BORDER_MEDIUM],
                ]);
            }
            if ($cards->count() > 3) {
                $sheet->getStyle('I28:I53')->getBorders()->applyFromArray([
                    'left' => ['borderStyle' => Border::BORDER_MEDIUM],
                    'right' => ['borderStyle' => Border::BORDER_MEDIUM],
                ]);
            }
        }

        $spreadsheet->setActiveSheetIndex(0);
        $fileName = sprintf('slip_gaji_%s_%s.xlsx', $year, str_pad((string) $month, 2, '0', STR_PAD_LEFT));

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$fileName.'"',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /**
     * Compute payslip values matching adminView / Slip Gaji modal rules.
     *
     * @return array<string, mixed>
     */
    private function computeEmployeeSlipData(
        User $emp,
        int $month,
        int $year,
        int $daysInMonth,
        bool $isCurrentPeriod
    ): array {
        $payroll = $emp->payrollRecords->first();
        $dailyWage = (float) ($emp->employeeProfile?->daily_wage ?? 50000.00);
        $monthlyBaseSalary = $dailyWage * $daysInMonth;

        $monthAttendances = Attendance::where('user_id', $emp->id)
            ->whereMonth('date', $month)
            ->whereYear('date', $year)
            ->get();

        $daysPresent = $this->attendanceService->countPaidDays($monthAttendances);

        $daysAbsent = $this->attendanceService->countAbsentDays($monthAttendances);

        $totalPoints = (int) $monthAttendances->sum('points_earned');
        $attendancePenalties = (float) $monthAttendances->sum('penalty_amount');
        $base = $daysPresent * $dailyWage;

        $tierBonus = 0.00;
        if ($totalPoints >= 900) {
            $tierBonus = 250000.00;
        } elseif ($totalPoints >= 750) {
            $tierBonus = 150000.00;
        } elseif ($totalPoints >= 500) {
            $tierBonus = 100000.00;
        }

        $adjustments = $payroll ? ($payroll->adjustments ?? []) : [];
        $customBonus = (float) collect($adjustments)->where('type', 'bonus')->sum('amount');
        $customTunjangan = (float) collect($adjustments)->where('type', 'tunjangan')->sum('amount');
        $customKasbon = (float) collect($adjustments)->where('type', 'kasbon')->sum('amount');
        $customPotongan = (float) collect($adjustments)->where('type', 'potongan')->sum('amount');

        $isActive = (bool) $emp->is_active;
        $slipBasePay = $isActive ? ($isCurrentPeriod ? $base : $monthlyBaseSalary) : 0.00;
        $tunjangan = $isActive ? $customTunjangan : 0.00;
        $reward = $isActive ? ($tierBonus + $customBonus) : 0.00;
        $absentPotongan = ($isActive && ! $isCurrentPeriod) ? (float) ($daysAbsent * $dailyWage) : 0.00;
        $kasbon = $isActive ? $customKasbon : 0.00;
        $pinjamanPotongan = $isActive ? (float) ($attendancePenalties + $customPotongan) : 0.00;

        return [
            'name' => $emp->name,
            'nik' => $emp->nik ?: '-',
            'division' => $emp->employeeProfile?->division ?? 'Produksi',
            'isActive' => $isActive,
            'daysPresent' => $isActive ? $daysPresent : 0,
            'daysAbsent' => $isActive ? $daysAbsent : 0,
            'totalPoints' => $isActive ? $totalPoints : 0,
            'slipBasePay' => $slipBasePay,
            'tunjangan' => $tunjangan,
            'reward' => $reward,
            'absentPotongan' => $absentPotongan,
            'kasbon' => $kasbon,
            'pinjamanPotongan' => $pinjamanPotongan,
        ];
    }

    /**
     * Configure page setup, margins, column widths, and row heights matching slip.xlsx.
     */
    private function configureSlipSheet(Worksheet $sheet): void
    {
        $pageSetup = $sheet->getPageSetup();
        $pageSetup->setOrientation(PageSetup::ORIENTATION_PORTRAIT);
        $pageSetup->setPaperSize(PageSetup::PAPERSIZE_A4);
        $pageSetup->setFitToPage(true);
        $pageSetup->setFitToWidth(1);
        $pageSetup->setFitToHeight(1);

        $margins = $sheet->getPageMargins();
        $margins->setTop(0.75);
        $margins->setBottom(0.75);
        $margins->setLeft(0.71);
        $margins->setRight(0.71);

        $colWidths = [
            'A' => 1.6,
            'B' => 2.2,
            'C' => 15.5,
            'D' => 2.2,
            'E' => 11.5,
            'F' => 12.5,
            'G' => 18.0,
            'H' => 2.2,
            'I' => 2.2,
            'J' => 2.2,
            'K' => 15.5,
            'L' => 2.2,
            'M' => 11.5,
            'N' => 12.5,
            'O' => 18.0,
            'P' => 2.2,
            'Q' => 1.8,
        ];
        foreach ($colWidths as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        $sheet->getRowDimension(1)->setRowHeight(15);
        foreach ([0, 26] as $offset) {
            $sheet->getRowDimension($offset + 2)->setRowHeight(9);
            $sheet->getRowDimension($offset + 3)->setRowHeight(18);
            $sheet->getRowDimension($offset + 4)->setRowHeight(18);
            $sheet->getRowDimension($offset + 5)->setRowHeight(10);
            for ($r = 6; $r <= 8; $r++) {
                $sheet->getRowDimension($offset + $r)->setRowHeight(17);
            }
            $sheet->getRowDimension($offset + 9)->setRowHeight(8);
            for ($r = 10; $r <= 25; $r++) {
                $sheet->getRowDimension($offset + $r)->setRowHeight(17.5);
            }
            $sheet->getRowDimension($offset + 26)->setRowHeight(18);
            $sheet->getRowDimension($offset + 27)->setRowHeight(12);
        }
    }

    /**
     * Render a single employee payslip card in the 2x2 sheet grid.
     *
     * @param  array<string, mixed>  $data
     */
    private function renderSlipCard(
        Worksheet $sheet,
        array $data,
        int $rowOffset,
        int $colOffset,
        string $monthNameUpper,
        int $year,
        string $signatureDate,
        bool $isCurrentPeriod,
        ?string $logoPath
    ): void {
        $colOuterL = Coordinate::stringFromColumnIndex(2 + $colOffset); // B or J
        $colLbl = Coordinate::stringFromColumnIndex(3 + $colOffset);    // C or K
        $colColon = Coordinate::stringFromColumnIndex(4 + $colOffset);  // D or L
        $colVal = Coordinate::stringFromColumnIndex(5 + $colOffset);    // E or M
        $colMid = Coordinate::stringFromColumnIndex(6 + $colOffset);    // F or N
        $colAmt = Coordinate::stringFromColumnIndex(7 + $colOffset);    // G or O
        $colOuterR = Coordinate::stringFromColumnIndex(8 + $colOffset); // H or P

        $topRow = $rowOffset + 2;
        $botRow = $rowOffset + 27;
        $accFmt = '_-* #,##0_-;\-* #,##0_-;_-* "-"_-;_-@_-';

        // Base bold & vertical-center style inside card (matching slip.xlsx)
        $cardRange = "{$colOuterL}{$topRow}:{$colOuterR}{$botRow}";
        $sheet->getStyle($cardRange)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getStyle($cardRange)->getFont()->setBold(true);

        // Logo top-left of card
        if ($logoPath) {
            $drawing = new Drawing();
            $drawing->setName('Logo Premium Kristal');
            $drawing->setPath($logoPath);
            $drawing->setCoordinates($colLbl.($rowOffset + 3));
            $drawing->setWidth(60);
            $drawing->setHeight(48);
            $drawing->setOffsetX(4);
            $drawing->setOffsetY(2);
            $drawing->setWorksheet($sheet);
        }

        // Header Title & Period
        $titleText = $isCurrentPeriod ? 'SLIP GAJI SEMENTARA' : 'SLIP GAJI';
        $sheet->mergeCells("{$colLbl}".($rowOffset + 3).":{$colAmt}".($rowOffset + 3));
        $sheet->setCellValue($colLbl.($rowOffset + 3), $titleText);
        $sheet->getStyle($colLbl.($rowOffset + 3))->getFont()->setSize($isCurrentPeriod ? 12 : 14)->setBold(true);
        $sheet->getStyle($colLbl.($rowOffset + 3))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->mergeCells("{$colLbl}".($rowOffset + 4).":{$colAmt}".($rowOffset + 4));
        $sheet->setCellValue($colLbl.($rowOffset + 4), 'BULAN '.$monthNameUpper.' '.$year);
        $sheet->getStyle($colLbl.($rowOffset + 4))->getFont()->setSize(11)->setBold(true);
        $sheet->getStyle($colLbl.($rowOffset + 4))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // Employee Info Rows
        $infoRows = [
            $rowOffset + 6 => ['Nama', strtoupper((string) $data['name'])],
            $rowOffset + 7 => ['ID Karyawan', (string) $data['nik']],
            $rowOffset + 8 => ['Divisi', (string) $data['division']],
        ];
        foreach ($infoRows as $r => [$label, $value]) {
            $sheet->setCellValue($colLbl.$r, $label);
            $sheet->getStyle($colLbl.$r)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $sheet->setCellValue($colColon.$r, ':');
            $sheet->getStyle($colColon.$r)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->mergeCells("{$colVal}{$r}:{$colAmt}{$r}");
            $sheet->setCellValue($colVal.$r, $value);
            $sheet->getStyle($colVal.$r)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        }

        // Income Rows
        $curRow = $rowOffset + 10;
        $incomeStartRow = $curRow;

        // Gaji Pokok
        $sheet->setCellValue($colLbl.$curRow, 'Gaji Pokok');
        $sheet->getStyle($colLbl.$curRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $sheet->setCellValue($colColon.$curRow, ':');
        $sheet->getStyle($colColon.$curRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        if ($isCurrentPeriod) {
            $sheet->setCellValue($colMid.$curRow, $data['daysPresent'].' HARI');
            $sheet->getStyle($colMid.$curRow)->getFont()->setSize(9)->setBold(false)->getColor()->setARGB('FF64748B');
            $sheet->getStyle($colMid.$curRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }
        $sheet->setCellValue($colAmt.$curRow, $data['slipBasePay']);
        $sheet->getStyle($colAmt.$curRow)->getNumberFormat()->setFormatCode($accFmt);
        $curRow++;

        // Tunjangan (only shown when > 0)
        if ($data['tunjangan'] > 0) {
            $sheet->setCellValue($colLbl.$curRow, 'Tunjangan');
            $sheet->getStyle($colLbl.$curRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $sheet->setCellValue($colColon.$curRow, ':');
            $sheet->getStyle($colColon.$curRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->setCellValue($colAmt.$curRow, $data['tunjangan']);
            $sheet->getStyle($colAmt.$curRow)->getNumberFormat()->setFormatCode($accFmt);
            $curRow++;
        }

        // Reward
        $sheet->setCellValue($colLbl.$curRow, 'Reward');
        $sheet->getStyle($colLbl.$curRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $sheet->setCellValue($colColon.$curRow, ':');
        $sheet->getStyle($colColon.$curRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        if ($data['totalPoints'] > 0) {
            $sheet->setCellValue($colMid.$curRow, $data['totalPoints'].' POIN');
            $sheet->getStyle($colMid.$curRow)->getFont()->setSize(9)->setBold(false)->getColor()->setARGB('FF64748B');
            $sheet->getStyle($colMid.$curRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }
        $sheet->setCellValue($colAmt.$curRow, $data['reward']);
        $sheet->getStyle($colAmt.$curRow)->getNumberFormat()->setFormatCode($accFmt);
        $incomeEndRow = $curRow;
        $curRow++;

        // Jumlah Gaji
        $sheet->mergeCells("{$colLbl}{$curRow}:{$colMid}{$curRow}");
        $sheet->setCellValue($colLbl.$curRow, 'Jumlah Gaji');
        $sheet->getStyle($colLbl.$curRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->setCellValue($colAmt.$curRow, "=SUM({$colAmt}{$incomeStartRow}:{$colAmt}{$incomeEndRow})");
        $sheet->getStyle($colAmt.$curRow)->getNumberFormat()->setFormatCode($accFmt);
        $sheet->getStyle("{$colLbl}{$curRow}:{$colAmt}{$curRow}")->getBorders()->getTop()->setBorderStyle(Border::BORDER_THIN);
        $jumlahGajiRow = $curRow;
        $curRow++;

        // Potongan Section
        $sheet->mergeCells("{$colLbl}{$curRow}:{$colVal}{$curRow}");
        $sheet->setCellValue($colLbl.$curRow, 'Potongan Gaji :');
        $sheet->getStyle($colLbl.$curRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $curRow++;

        $dedStartRow = $curRow;

        // Absen (only on final/past Slip Gaji, for Alpa days)
        $sheet->setCellValue($colLbl.$curRow, 'Absen');
        $sheet->getStyle($colLbl.$curRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        if (! $isCurrentPeriod && $data['daysAbsent'] > 0) {
            $sheet->setCellValue($colVal.$curRow, $data['daysAbsent'].' HARI');
            $sheet->getStyle($colVal.$curRow)->getFont()->setSize(9)->setBold(false)->getColor()->setARGB('FF64748B');
            $sheet->getStyle($colVal.$curRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }
        $sheet->setCellValue($colMid.$curRow, $data['absentPotongan']);
        $sheet->getStyle($colMid.$curRow)->getNumberFormat()->setFormatCode($accFmt);
        $curRow++;

        // Kasbon
        $sheet->setCellValue($colLbl.$curRow, 'Kasbon');
        $sheet->getStyle($colLbl.$curRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $sheet->setCellValue($colMid.$curRow, $data['kasbon']);
        $sheet->getStyle($colMid.$curRow)->getNumberFormat()->setFormatCode($accFmt);
        $curRow++;

        // Pinjaman/Potongan
        $sheet->mergeCells("{$colLbl}{$curRow}:{$colColon}{$curRow}");
        $sheet->setCellValue($colLbl.$curRow, 'Pinjaman/Potongan');
        $sheet->getStyle($colLbl.$curRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $sheet->setCellValue($colMid.$curRow, $data['pinjamanPotongan']);
        $sheet->getStyle($colMid.$curRow)->getNumberFormat()->setFormatCode($accFmt);
        $dedEndRow = $curRow;
        $curRow++;

        // Jumlah Potongan
        $sheet->mergeCells("{$colLbl}{$curRow}:{$colVal}{$curRow}");
        $sheet->setCellValue($colLbl.$curRow, 'Jumlah Potongan');
        $sheet->getStyle($colLbl.$curRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->setCellValue($colMid.$curRow, "=SUM({$colMid}{$dedStartRow}:{$colMid}{$dedEndRow})");
        $sheet->getStyle($colMid.$curRow)->getNumberFormat()->setFormatCode($accFmt);
        $sheet->getStyle("{$colLbl}{$curRow}:{$colAmt}{$curRow}")->getBorders()->getTop()->setBorderStyle(Border::BORDER_THIN);
        $jumlahPotonganRow = $curRow;
        $curRow++;

        // Total Gaji Diterima
        $sheet->mergeCells("{$colLbl}{$curRow}:{$colMid}{$curRow}");
        $sheet->setCellValue($colLbl.$curRow, 'Total Gaji Diterima');
        $sheet->getStyle($colLbl.$curRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->setCellValue($colAmt.$curRow, "=MAX(0,{$colAmt}{$jumlahGajiRow}-{$colMid}{$jumlahPotonganRow})");
        $sheet->getStyle($colAmt.$curRow)->getNumberFormat()->setFormatCode($accFmt);
        $sheet->getStyle($colAmt.$curRow)->getBorders()->getOutline()->setBorderStyle(Border::BORDER_THIN);

        // Signature Block
        $sigDateRow = $curRow + 2;
        $sheet->setCellValue($colMid.$sigDateRow, 'Gorontalo,');
        $sheet->getStyle($colMid.$sigDateRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->setCellValue($colAmt.$sigDateRow, $signatureDate);
        $sheet->getStyle($colAmt.$sigDateRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

        $sigReceiverRow = $sigDateRow + 1;
        $sheet->mergeCells("{$colMid}{$sigReceiverRow}:{$colAmt}{$sigReceiverRow}");
        $sheet->setCellValue($colMid.$sigReceiverRow, 'Yang Menerima,');
        $sheet->getStyle($colMid.$sigReceiverRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sigNameRow = $rowOffset + 26;
        $sheet->mergeCells("{$colMid}{$sigNameRow}:{$colAmt}{$sigNameRow}");
        $sheet->setCellValue($colMid.$sigNameRow, strtoupper((string) $data['name']));
        $sheet->getStyle($colMid.$sigNameRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle($colMid.$sigNameRow)->getFont()->setUnderline(Font::UNDERLINE_SINGLE);

        // Medium outer border around the card
        $sheet->getStyle($cardRange)->getBorders()->getOutline()->setBorderStyle(Border::BORDER_MEDIUM);
    }
}
