<?php

namespace App\Http\Controllers;

use App\Models\FactorySetting;
use App\Models\ShiftSchedule;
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

class ScheduleController extends Controller
{
    /**
     * Display weekly schedule for the employee.
     */
    public function employeeView(Request $request): Response
    {
        $user = $request->user();
        $startOfWeek = Carbon::now('Asia/Makassar')->startOfWeek();
        $factory = FactorySetting::current();
        $defaultShift1 = $factory->getShiftTimes('Shift 1');

        $weekDays = [];
        for ($i = 0; $i < 7; $i++) {
            $date = $startOfWeek->copy()->addDays($i);
            $schedule = ShiftSchedule::where('user_id', $user->id)
                ->whereDate('date', $date->toDateString())
                ->first();

            $shiftName = $schedule?->shift_name ?? 'Shift 1';
            $shiftTimes = $shiftName === 'Libur' ? null : $factory->getShiftTimes($shiftName);

            $weekDays[] = [
                'date' => $date->toDateString(),
                'dayName' => $date->translatedFormat('l'),
                'formattedDate' => $date->format('d M'),
                'isToday' => $date->isToday(),
                'shiftName' => $shiftName,
                'startTime' => $schedule?->start_time ? substr($schedule->start_time, 0, 5) : ($shiftTimes['start'] ?? $defaultShift1['start']),
                'endTime' => $schedule?->end_time ? substr($schedule->end_time, 0, 5) : ($shiftTimes['end'] ?? $defaultShift1['end']),
            ];
        }

        return Inertia::render('Employee/Schedule', [
            'weekDays' => $weekDays,
        ]);
    }

    /**
     * Display admin weekly matrix schedule view.
     */
    public function adminView(Request $request): Response
    {
        $startOfWeek = Carbon::now('Asia/Makassar')->startOfWeek();
        if ($request->filled('start_date')) {
            $startOfWeek = Carbon::parse($request->input('start_date'))->startOfWeek();
        }

        $employees = User::where('role', 'karyawan')
            ->with('employeeProfile')
            ->get();

        $dates = [];
        for ($i = 0; $i < 7; $i++) {
            $d = $startOfWeek->copy()->addDays($i);
            $dates[] = [
                'date' => $d->toDateString(),
                'day' => $d->format('D'),
                'formatted' => $d->format('d/m'),
            ];
        }

        $matrix = [];
        foreach ($employees as $emp) {
            $schedulesMap = [];
            foreach ($dates as $d) {
                $sch = ShiftSchedule::where('user_id', $emp->id)
                    ->whereDate('date', $d['date'])
                    ->first();

                $schedulesMap[$d['date']] = $sch?->shift_name ?? 'Shift 1';
            }

            $matrix[] = [
                'id' => $emp->id,
                'nik' => $emp->nik,
                'username' => $emp->username,
                'name' => $emp->name,
                'division' => $emp->employeeProfile?->division ?? 'Produksi',
                'isActive' => $emp->is_active,
                'schedules' => $schedulesMap,
            ];
        }

        $factory = \App\Models\FactorySetting::current();
        $todayWeekStart = Carbon::now('Asia/Makassar')->startOfWeek()->toDateString();

        return Inertia::render('Admin/Schedule', [
            'dates' => $dates,
            'matrix' => $matrix,
            'currentStart' => $startOfWeek->toDateString(),
            'todayWeekStart' => $todayWeekStart,
            'factory' => [
                'shift1_start_time' => substr($factory->shift1_start_time ?? '08:00', 0, 5),
                'shift1_end_time' => substr($factory->shift1_end_time ?? '17:00', 0, 5),
                'shift2_start_time' => substr($factory->shift2_start_time ?? '16:00', 0, 5),
                'shift2_end_time' => substr($factory->shift2_end_time ?? '00:00', 0, 5),
                'shift3_start_time' => substr($factory->shift3_start_time ?? '00:00', 0, 5),
                'shift3_end_time' => substr($factory->shift3_end_time ?? '08:00', 0, 5),
            ],
        ]);
    }

    /**
     * Export weekly schedule matrix as Excel (.xlsx).
     */
    public function export(Request $request): StreamedResponse
    {
        $startOfWeek = Carbon::now('Asia/Makassar')->startOfWeek();
        if ($request->filled('start_date')) {
            $startOfWeek = Carbon::parse($request->input('start_date'))->startOfWeek();
        }
        $endOfWeek = $startOfWeek->copy()->addDays(6);

        $dayNamesIndo = [
            'Mon' => 'Senin', 'Tue' => 'Selasa', 'Wed' => 'Rabu',
            'Thu' => 'Kamis', 'Fri' => 'Jumat', 'Sat' => 'Sabtu', 'Sun' => 'Minggu',
        ];

        $employees = User::where('role', 'karyawan')
            ->with('employeeProfile')
            ->orderBy('nik', 'asc')
            ->get();

        $dates = [];
        for ($i = 0; $i < 7; $i++) {
            $d = $startOfWeek->copy()->addDays($i);
            $dates[] = [
                'date' => $d->toDateString(),
                'day' => $dayNamesIndo[$d->format('D')] ?? $d->format('D'),
                'formatted' => $d->format('d/m'),
            ];
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Jadwal Shift');

        // Header Title Block
        $sheet->setCellValue('A1', 'JADWAL SHIFT KERJA KARYAWAN');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);

        $sheet->setCellValue('A2', 'PREMIUM ES KRISTAL GORONTALO');
        $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(11);

        $sheet->setCellValue('A3', 'Periode: ' . $startOfWeek->format('d/m/Y') . ' - ' . $endOfWeek->format('d/m/Y'));
        $sheet->getStyle('A3')->getFont()->setBold(true)->setSize(10);

        // Table Header
        $headers = ['NO', 'NIK', 'NAMA KARYAWAN', 'DIVISI'];
        foreach ($dates as $d) {
            $headers[] = $d['day'] . " (" . $d['formatted'] . ')';
        }
        $sheet->fromArray($headers, null, 'A5');

        $lastCol = 'K';
        $sheet->getStyle("A5:{$lastCol}5")->getFont()->setBold(true);
        $sheet->getStyle("A5:{$lastCol}5")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFF1F5F9');
        $sheet->getStyle("A5:{$lastCol}5")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getRowDimension(5)->setRowHeight(25);

        $currentRow = 6;
        foreach ($employees as $idx => $emp) {
            $row = [
                $idx + 1,
                $emp->nik,
                $emp->name,
                $emp->employeeProfile?->division ?? 'Produksi',
            ];

            foreach ($dates as $d) {
                $sch = ShiftSchedule::where('user_id', $emp->id)
                    ->whereDate('date', $d['date'])
                    ->first();

                $row[] = $sch?->shift_name ?? 'Shift 1';
            }

            $sheet->fromArray($row, null, "A{$currentRow}");
            $sheet->getStyle("A{$currentRow}:B{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("E{$currentRow}:{$lastCol}{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $currentRow++;
        }

        $tableRange = "A5:{$lastCol}" . ($currentRow - 1);
        $sheet->getStyle($tableRange)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FFCBD5E1');

        foreach (range('A', $lastCol) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $fileName = sprintf('jadwal_shift_%s.xlsx', $startOfWeek->toDateString());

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
     * Update shift schedule assignment.
     */
    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'date' => ['required', 'date'],
            'shift_name' => ['required', 'string', 'in:Shift 1,Shift 2,Shift 3,Libur'],
        ]);

        $factory = \App\Models\FactorySetting::current();
        $shiftName = $request->input('shift_name');

        if ($shiftName === 'Libur') {
            $startTime = null;
            $endTime = null;
        } else {
            $times = $factory->getShiftTimes($shiftName);
            $startTime = $times['start'].':00';
            $endTime = $times['end'].':00';
        }

        ShiftSchedule::updateOrCreate(
            [
                'user_id' => $request->input('user_id'),
                'date' => $request->input('date'),
            ],
            [
                'shift_name' => $shiftName,
                'start_time' => $startTime,
                'end_time' => $endTime,
            ]
        );

        return back()->with('success', 'Jadwal shift berhasil diperbarui.');
    }
}
