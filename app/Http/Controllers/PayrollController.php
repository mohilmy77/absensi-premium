<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\PayrollRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollController extends Controller
{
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

        $days = $monthAttendances->filter(fn ($a) => $a->time_in !== null || in_array($a->status, ['Izin', 'Sakit', 'Cuti']))->count();
        $daysAbsent = $monthAttendances->filter(function ($a) {
            if ($a->status === 'Alpa') {
                return true;
            }
            $isIzinOrSakit = in_array($a->status, ['Izin', 'Sakit']) || str_contains($a->status ?? '', 'Izin') || str_contains($a->status ?? '', 'Sakit');

            return $isIzinOrSakit && empty($a->photo_in);
        })->count();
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

        $totalBonus = $bonus + $customBonus;
        $totalPenalties = $denda + $customPotongan;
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
                'daysPresent' => $payroll->days_present,
                'daysAbsent' => $daysAbsent,
                'dailyWage' => $dailyWage,
                'monthlyBaseSalary' => $monthlyBaseSalary,
                'basePay' => (float) $payroll->base_pay,
                'totalPoints' => $payroll->total_points,
                'rewardBonus' => (float) $payroll->reward_bonus,
                'tunjangan' => (float) $customTunjangan,
                'kasbon' => (float) $customKasbon,
                'penaltiesTotal' => (float) $payroll->penalties_total,
                'netSalary' => (float) $payroll->net_salary,
                'status' => $payroll->status,
                'adjustments' => $adjustments,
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

        $employees = User::where('role', 'karyawan')
            ->with(['employeeProfile', 'payrollRecords' => function ($q) use ($month, $year) {
                $q->where('period_month', $month)->where('period_year', $year);
            }])
            ->get();

        $rows = $employees->map(function ($emp) use ($month, $year, $daysInMonth) {
            $payroll = $emp->payrollRecords->first();
            $dailyWage = (float) ($emp->employeeProfile?->daily_wage ?? 50000.00);
            $monthlyBaseSalary = $dailyWage * $daysInMonth;

            // Calculate attendance figures for this month
            $monthAttendances = Attendance::where('user_id', $emp->id)
                ->whereMonth('date', $month)
                ->whereYear('date', $year)
                ->get();

            $days = $monthAttendances->filter(fn ($a) => $a->time_in !== null || in_array($a->status, ['Izin', 'Sakit', 'Cuti']))->count();
            $daysAbsent = $monthAttendances->filter(function ($a) {
            if ($a->status === 'Alpa') {
                return true;
            }
            $isIzinOrSakit = in_array($a->status, ['Izin', 'Sakit']) || str_contains($a->status ?? '', 'Izin') || str_contains($a->status ?? '', 'Sakit');

            return $isIzinOrSakit && empty($a->photo_in);
        })->count();
            $pts = $monthAttendances->sum('points_earned');
            $attendanceDenda = (float) $monthAttendances->sum('penalty_amount');
            $base = $days * $dailyWage;

            $tierBonus = 0.00;
            if ($pts >= 900) {
                $tierBonus = 250000.00;
            } elseif ($pts >= 750) {
                $tierBonus = 150000.00;
            } elseif ($pts >= 500) {
                $tierBonus = 100000.00;
            }

            if (! $payroll) {
                $net = max(0, $base + $tierBonus - $attendanceDenda);
                $absentPotongan = (float) ($daysAbsent * $dailyWage);
                $pinjamanPotongan = $attendanceDenda;
                $jumlahGaji = (float) ($monthlyBaseSalary + $tierBonus);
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
                    'penaltiesTotal' => $attendanceDenda,
                    'jumlahPotongan' => $jumlahPotongan,
                    'totalGajiDiterima' => $totalGajiDiterima,
                    'netSalary' => $net,
                    'status' => 'Draft',
                    'adjustments' => [],
                ];
            }

            $adjustments = $payroll->adjustments ?? [];
            $customBonus = collect($adjustments)->where('type', 'bonus')->sum('amount');
            $customTunjangan = collect($adjustments)->where('type', 'tunjangan')->sum('amount');
            $customKasbon = collect($adjustments)->where('type', 'kasbon')->sum('amount');
            $customPotongan = collect($adjustments)->where('type', 'potongan')->sum('amount');

            $totalBonus = $tierBonus + $customBonus;
            $totalPenalties = $attendanceDenda + $customPotongan;
            $net = max(0, $base + $totalBonus + $customTunjangan - $totalPenalties - $customKasbon);

            $absentPotongan = (float) ($daysAbsent * $dailyWage);
            $pinjamanPotongan = (float) $totalPenalties;
            $jumlahGaji = (float) ($monthlyBaseSalary + $customTunjangan + $totalBonus);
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
        $headers = ['NO', 'NAMA KARYAWAN', 'DIVISI', 'GAJI POKOK', 'HARI KERJA', 'ABSEN', 'POTONGAN', 'SISA GAJI'];
        $sheet->fromArray($headers, null, 'A5');
        $sheet->getStyle('A5:H5')->getFont()->setBold(true);
        $sheet->getStyle('A5:H5')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFF1F5F9');
        $sheet->getStyle('A5:H5')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getRowDimension(5)->setRowHeight(25);

        $totalGajiPokok = 0;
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

            $days = $monthAttendances->filter(fn ($a) => $a->time_in !== null || in_array($a->status, ['Izin', 'Sakit', 'Cuti']))->count();
            $daysAbsent = $monthAttendances->filter(function ($a) {
            if ($a->status === 'Alpa') {
                return true;
            }
            $isIzinOrSakit = in_array($a->status, ['Izin', 'Sakit']) || str_contains($a->status ?? '', 'Izin') || str_contains($a->status ?? '', 'Sakit');

            return $isIzinOrSakit && empty($a->photo_in);
        })->count();
            $pts = $monthAttendances->sum('points_earned');
            $attendanceDenda = (float) $monthAttendances->sum('penalty_amount');
            $base = $days * $dailyWage;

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

            $penalties = $attendanceDenda + $customPotongan + $customKasbon;
            $bonus = $tierBonus + $customBonus + $customTunjangan;
            $net = max(0, $base + $bonus - $penalties);

            if (! $emp->is_active) {
                $base = 0;
                $bonus = 0;
                $penalties = 0;
                $net = 0;
            }

            $totalGajiPokok += $monthlyBaseSalary;
            $totalPotongan += $penalties;
            $totalSisaGaji += $net;

            $formattedGajiPokok = 'Rp ' . number_format($monthlyBaseSalary, 0, ',', '.');
            $formattedPotongan = $penalties > 0 ? ('- Rp ' . number_format($penalties, 0, ',', '.')) : 'Rp 0';
            $formattedSisaGaji = 'Rp ' . number_format($net, 0, ',', '.');

            $sheet->setCellValue("A{$currentRow}", $idx + 1);
            $sheet->setCellValue("B{$currentRow}", $emp->name);
            $sheet->setCellValue("C{$currentRow}", $emp->employeeProfile?->division ?? 'Produksi');
            $sheet->setCellValue("D{$currentRow}", $formattedGajiPokok);
            $sheet->setCellValue("E{$currentRow}", $days . ' Hari');
            $sheet->setCellValue("F{$currentRow}", $daysAbsent . ' Hari');
            $sheet->setCellValue("G{$currentRow}", $formattedPotongan);
            $sheet->setCellValue("H{$currentRow}", $formattedSisaGaji);

            $sheet->getStyle("A{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("D{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("E{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("F{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("G{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("H{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("H{$currentRow}")->getFont()->setBold(true);

            $currentRow++;
        }

        // Total Row
        $sheet->mergeCells("A{$currentRow}:C{$currentRow}");
        $sheet->setCellValue("A{$currentRow}", 'TOTAL GAJI');
        $sheet->setCellValue("D{$currentRow}", 'Rp ' . number_format($totalGajiPokok, 0, ',', '.'));
        $sheet->setCellValue("G{$currentRow}", $totalPotongan > 0 ? ('- Rp ' . number_format($totalPotongan, 0, ',', '.')) : 'Rp 0');
        $sheet->setCellValue("H{$currentRow}", 'Rp ' . number_format($totalSisaGaji, 0, ',', '.'));

        $sheet->getStyle("A{$currentRow}:H{$currentRow}")->getFont()->setBold(true);
        $sheet->getStyle("A{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("D{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("G{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("H{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("A{$currentRow}:H{$currentRow}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFF8FAFC');

        // Apply Borders to entire table
        $tableRange = "A5:H{$currentRow}";
        $sheet->getStyle($tableRange)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FFCBD5E1');

        // Signatures Block
        $signDateRow = $currentRow + 2;
        $sheet->mergeCells("G{$signDateRow}:H{$signDateRow}");
        $sheet->setCellValue("G{$signDateRow}", 'Gorontalo, ' . $signDate);
        $sheet->getStyle("G{$signDateRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $signTitleRow = $signDateRow + 1;
        $sheet->setCellValue("B{$signTitleRow}", 'Menyetujui,');
        $sheet->getStyle("B{$signTitleRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->mergeCells("G{$signTitleRow}:H{$signTitleRow}");
        $sheet->setCellValue("G{$signTitleRow}", 'Diajukan Oleh,');
        $sheet->getStyle("G{$signTitleRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $signNameRow = $signTitleRow + 4;
        $sheet->setCellValue("B{$signNameRow}", 'MOH ZUHRI BADIARAD');
        $sheet->getStyle("B{$signNameRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("B{$signNameRow}")->getFont()->setBold(true);
        $sheet->mergeCells("G{$signNameRow}:H{$signNameRow}");
        $sheet->setCellValue("G{$signNameRow}", 'MOHAMAD RAFLI S BADIARAD');
        $sheet->getStyle("G{$signNameRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("G{$signNameRow}")->getFont()->setBold(true);

        // Auto-fit all column widths
        foreach (range('A', 'H') as $col) {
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

        $days = $monthAttendances->filter(fn ($a) => $a->time_in !== null || in_array($a->status, ['Izin', 'Sakit', 'Cuti']))->count();
        $pts = $monthAttendances->sum('points_earned');
        $attendanceDenda = (float) $monthAttendances->sum('penalty_amount');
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
            'date' => now()->toDateString(),
        ];
        $currentAdjustments[] = $newAdj;

        $customBonus = collect($currentAdjustments)->where('type', 'bonus')->sum('amount');
        $customTunjangan = collect($currentAdjustments)->where('type', 'tunjangan')->sum('amount');
        $customKasbon = collect($currentAdjustments)->where('type', 'kasbon')->sum('amount');
        $customPotongan = collect($currentAdjustments)->where('type', 'potongan')->sum('amount');

        $totalBonus = $tierBonus + $customBonus;
        $totalPenalties = $attendanceDenda + $customPotongan;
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

        $days = $monthAttendances->filter(fn ($a) => $a->time_in !== null || in_array($a->status, ['Izin', 'Sakit', 'Cuti']))->count();
        $pts = $monthAttendances->sum('points_earned');
        $attendanceDenda = (float) $monthAttendances->sum('penalty_amount');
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
        $totalPenalties = $attendanceDenda + $customPotongan;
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
}
