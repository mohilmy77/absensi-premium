<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\FactorySetting;
use App\Models\ShiftSchedule;
use App\Models\User;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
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

class ManualAttendanceController extends Controller
{
    public function __construct(protected AttendanceService $attendanceService)
    {
    }

    /**
     * Display attendance recapitulation & manual entry view.
     */
    public function index(Request $request): Response
    {
        $now = Carbon::now('Asia/Makassar');
        $todayStr = $now->toDateString();

        $employees = User::where('role', 'karyawan')
            ->where('is_active', true)
            ->with('employeeProfile')
            ->orderBy('nik', 'asc')
            ->get()
            ->map(fn ($e) => [
                'id' => $e->id,
                'nik' => $e->nik,
                'username' => $e->username,
                'name' => $e->name,
                'division' => $e->employeeProfile?->division ?? 'Produksi',
                'isActive' => $e->is_active,
            ]);

        $baseQuery = $this->buildFilteredQuery($request);

        $countHadir = (clone $baseQuery)->where(function ($q) {
            $q->where('status', 'like', '%Tepat waktu%')
                ->orWhere('status', 'like', '%Terlambat%');
        })->count();
        $countTerlambat = (clone $baseQuery)->where('status', 'like', '%Terlambat%')->count();
        $countIzinSakit = (clone $baseQuery)->where(function ($q) {
            $q->where('status', 'like', '%Izin%')
                ->orWhere('status', 'like', '%Sakit%')
                ->orWhere('status', 'Cuti');
        })->count();
        $countAlpa = (clone $baseQuery)->where('status', 'Alpa')->count();

        $paginator = $baseQuery->paginate(6)->withQueryString();
        $recordsData = $paginator->getCollection()->map(function ($att) {
            return [
                'id' => $att->id,
                'date' => $att->date->toDateString(),
                'employeeId' => $att->user->nik,
                'username' => $att->user->username,
                'userId' => $att->user_id,
                'name' => $att->user->name,
                'division' => $att->user->employeeProfile?->division ?? 'Produksi',
                'shift' => $att->schedule?->shift_name ?? 'Shift 1',
                'timeIn' => $att->time_in ? substr($att->time_in, 0, 5) : '-',
                'timeOut' => $att->time_out ? substr($att->time_out, 0, 5) : '-',
                'status' => $att->status,
                'statusNote' => $att->status_note,
                'points' => $att->points_earned,
                'penalty' => (float) $att->penalty_amount,
                'photo' => $att->photo_in_url,
                'photoOut' => $att->photo_out_url,
                'distance' => $att->distance_in,
                'distanceOut' => $att->distance_out,
                'lat' => (float) $att->lat_in,
                'lng' => (float) $att->long_in,
                'latOut' => (float) $att->lat_out,
                'lngOut' => (float) $att->long_out,
            ];
        })->values();

        $checkDate = $request->filled('check_date')
            ? Carbon::parse($request->input('check_date'))->toDateString()
            : $todayStr;
        $recordedUserIds = Attendance::whereDate('date', $checkDate)->pluck('user_id')->all();

        $factory = FactorySetting::current();

        return Inertia::render('Admin/ManualAttendance', [
            'employees' => $employees,
            'records' => [
                'data' => $recordsData,
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem() ?? 0,
                'to' => $paginator->lastItem() ?? 0,
            ],
            'stats' => [
                'hadir' => $countHadir,
                'terlambat' => $countTerlambat,
                'izinSakit' => $countIzinSakit,
                'alpa' => $countAlpa,
            ],
            'filters' => [
                'search' => (string) $request->input('search', ''),
                'division' => (string) $request->input('division', 'Semua divisi'),
                'shift' => (string) $request->input('shift', 'Semua shift'),
                'period' => (string) $request->input('period', 'Hari Ini'),
                'start_date' => (string) $request->input('start_date', ''),
                'end_date' => (string) $request->input('end_date', ''),
            ],
            'checkDate' => $checkDate,
            'recordedUserIds' => $recordedUserIds,
            'factory' => [
                'latitude' => (float) $factory->latitude,
                'longitude' => (float) $factory->longitude,
                'radius_meters' => (int) ($factory->radius_meters ?? 100),
                'alpa_penalty_amount' => (float) ($factory->alpa_penalty_amount ?? 100000),
                'izin_no_attachment_penalty' => (float) ($factory->izin_no_attachment_penalty ?? 50000),
                'sakit_no_attachment_penalty' => (float) ($factory->sakit_no_attachment_penalty ?? 50000),
                'izin_sakit_with_attachment_penalty' => (float) ($factory->izin_sakit_with_attachment_penalty ?? 0),
            ],
        ]);
    }

    /**
     * Store manual attendance record (Masuk, Sakit, Izin, Alpa, Rotasi Shift).
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'status' => ['required', 'string', 'in:Masuk,Sakit,Izin,Alpa,Rotasi Shift'],
            'date' => ['required', 'date'],
            'time_in' => ['required_if:status,Masuk', 'nullable', 'date_format:H:i'],
            'notes' => ['nullable', 'string', 'max:500'],
            'attachment' => ['nullable', 'file', 'mimes:jpeg,jpg,png,pdf', 'max:5120'],
        ]);

        $user = User::findOrFail($request->input('user_id'));
        $date = Carbon::parse($request->input('date'));
        $dateStr = $date->toDateString();
        $status = $request->input('status');
        $note = $request->input('notes');

        // Check if employee already attended on this date
        $existing = Attendance::where('user_id', $user->id)->whereDate('date', $dateStr)->first();
        if ($existing) {
            return back()->withErrors(['user_id' => "Karyawan {$user->name} sudah memiliki catatan absensi pada tanggal {$dateStr}."]);
        }

        // Handle attachment file upload (compressed image or PDF)
        $photoIn = null;
        $hasAttachment = false;
        if ($request->hasFile('attachment')) {
            $photoIn = $this->attendanceService->storeCompressedAttachment($request->file('attachment'), $user->id);
            $hasAttachment = true;
        }

        // Shift automatically fetched from ShiftSchedule for that day
        $schedule = ShiftSchedule::where('user_id', $user->id)->whereDate('date', $dateStr)->first();
        $scheduleId = $schedule?->id;

        $factory = FactorySetting::current();

        $timeIn = null;
        $finalStatus = $status;
        $lateMinutes = 0;
        $points = 0;
        $penalty = 0.00;

        if ($status === 'Masuk') {
            $shiftName = $schedule?->shift_name ?? 'Shift 1';
            $shiftTimes = $factory->getShiftTimes($shiftName);
            $clockInTime = Carbon::createFromFormat('Y-m-d H:i', "{$dateStr} {$request->input('time_in')}", 'Asia/Makassar');

            $calc = $this->attendanceService->calculatePointsAndPenalty($shiftTimes['start'].':00', $clockInTime, [
                'ontime_tolerance_minutes' => $factory->ontime_tolerance_minutes,
                'late_tier1_max_minutes' => $factory->late_tier1_max_minutes,
                'late_tier2_max_minutes' => $factory->late_tier2_max_minutes,
                'late_tier3_max_minutes' => $factory->late_tier3_max_minutes,
                'late_penalty_amount' => $factory->late_penalty_amount,
                'ontime_points' => $factory->ontime_points,
                'late_tier1_points' => $factory->late_tier1_points,
                'late_tier2_points' => $factory->late_tier2_points,
                'late_tier3_points' => $factory->late_tier3_points,
                'late_penalty_points' => $factory->late_penalty_points,
            ]);

            $timeIn = $clockInTime->format('H:i:s');
            $finalStatus = $calc['status'];
            $lateMinutes = $calc['late_minutes'];
            $points = $calc['points'];
            $penalty = $calc['penalty'];
            $note = $note ?: 'Dicatat manual oleh admin';
        } elseif ($status === 'Alpa') {
            $penalty = (float) ($factory->alpa_penalty_amount ?? 100000.00);
        } elseif ($status === 'Izin') {
            $penalty = $hasAttachment
                ? 0.00
                : (float) ($factory->izin_no_attachment_penalty ?? 50000.00);
        } elseif ($status === 'Sakit') {
            $penalty = $hasAttachment
                ? (float) ($factory->izin_sakit_with_attachment_penalty ?? 0.00)
                : (float) ($factory->sakit_no_attachment_penalty ?? 50000.00);
        } elseif ($status === 'Rotasi Shift') {
            $penalty = 0.00;
            $points = 0;
            $note = $note ?: 'Rotasi shift (istirahat transisi ke shift berikutnya)';
        }

        Attendance::create([
            'user_id' => $user->id,
            'schedule_id' => $scheduleId,
            'date' => $dateStr,
            'time_in' => $timeIn,
            'time_out' => null,
            'photo_in' => $photoIn,
            'photo_out' => null,
            'status' => $finalStatus,
            'status_note' => $note,
            'late_minutes' => $lateMinutes,
            'points_earned' => $points,
            'penalty_amount' => $penalty,
        ]);

        return back()->with('success', "Catatan absensi manual {$finalStatus} untuk {$user->name} berhasil disimpan.");
    }

    /**
     * Delete an attendance record so employee can re-attend.
     */
    public function destroy(int $id): RedirectResponse
    {
        $att = Attendance::findOrFail($id);
        $empName = $att->user->name;
        $dateStr = $att->date->toDateString();

        $att->delete();

        return back()->with('success', "Catatan presensi {$empName} tanggal {$dateStr} berhasil dihapus. Karyawan dapat absen ulang.");
    }

    /**
     * Export attendance records as Excel (.xlsx).
     */
    public function export(Request $request): StreamedResponse
    {
        $records = $this->buildFilteredQuery($request)->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Rekap Absensi');

        // Header Title Block
        $sheet->setCellValue('A1', 'REKAPITULASI ABSENSI KARYAWAN');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);

        $sheet->setCellValue('A2', 'PREMIUM ES KRISTAL GORONTALO');
        $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(11);

        $now = Carbon::now('Asia/Makassar');
        $sheet->setCellValue('A3', 'Dicetak pada: ' . $now->translatedFormat('d F Y H:i') . ' WITA');
        $sheet->getStyle('A3')->getFont()->setSize(10);

        // Table Header
        $headers = ['NO', 'NIK', 'NAMA KARYAWAN', 'DIVISI', 'SHIFT', 'TANGGAL', 'JAM MASUK', 'JAM PULANG', 'STATUS', 'POIN', 'CATATAN'];
        $sheet->fromArray($headers, null, 'A5');
        $lastCol = 'K';

        $sheet->getStyle("A5:{$lastCol}5")->getFont()->setBold(true);
        $sheet->getStyle("A5:{$lastCol}5")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFF1F5F9');
        $sheet->getStyle("A5:{$lastCol}5")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getRowDimension(5)->setRowHeight(25);

        $currentRow = 6;
        foreach ($records as $idx => $att) {
            $timeIn = $att->time_in ? substr($att->time_in, 0, 5) : '-';
            $timeOut = $att->time_out ? substr($att->time_out, 0, 5) : '-';

            $row = [
                $idx + 1,
                $att->user?->nik ?? '-',
                $att->user?->name ?? '-',
                $att->user?->employeeProfile?->division ?? 'Produksi',
                $att->schedule?->shift_name ?? 'Shift 1',
                $att->date ? $att->date->format('d/m/Y') : '-',
                $timeIn,
                $timeOut,
                $att->status ?? '-',
                (int) ($att->points_earned ?? 0),
                $att->status_note ?? '',
            ];

            $sheet->fromArray($row, null, "A{$currentRow}");
            $sheet->getStyle("A{$currentRow}:B{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("E{$currentRow}:J{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $currentRow++;
        }

        if ($currentRow === 6) {
            $sheet->mergeCells("A6:{$lastCol}6");
            $sheet->setCellValue('A6', 'Tidak ada data absensi yang sesuai filter.');
            $sheet->getStyle('A6')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $currentRow = 7;
        }

        $tableRange = "A5:{$lastCol}" . ($currentRow - 1);
        $sheet->getStyle($tableRange)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FFCBD5E1');

        foreach (range('A', $lastCol) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $fileName = 'rekap_absensi_' . date('Ymd_His') . '.xlsx';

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
     * Build filtered attendance query shared by index() and export().
     */
    private function buildFilteredQuery(Request $request): Builder
    {
        $query = Attendance::with(['user.employeeProfile', 'schedule'])
            ->orderBy('date', 'desc')
            ->orderBy('id', 'desc');

        if ($request->filled('division') && $request->input('division') !== 'Semua divisi') {
            $query->whereHas('user.employeeProfile', function ($q) use ($request) {
                $q->where('division', $request->input('division'));
            });
        }

        if ($request->filled('shift') && $request->input('shift') !== 'Semua shift') {
            $shift = $request->input('shift');
            $query->where(function ($q) use ($shift) {
                $q->whereHas('schedule', fn ($sq) => $sq->where('shift_name', $shift));
                if ($shift === 'Shift 1') {
                    $q->orWhereNull('schedule_id');
                }
            });
        }

        if ($request->filled('status') && $request->input('status') !== 'Semua') {
            $query->where('status', 'like', '%'.$request->input('status').'%');
        }

        // Resolve period shorthand or explicit start_date/end_date
        $now = Carbon::now('Asia/Makassar');
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        $period = $request->input('period', 'Hari Ini');

        if (! $startDate && ! $endDate) {
            if ($period === 'Hari Ini') {
                $startDate = $now->toDateString();
                $endDate = $now->toDateString();
            } elseif ($period === 'Kemarin') {
                $yesterday = $now->copy()->subDay()->toDateString();
                $startDate = $yesterday;
                $endDate = $yesterday;
            } elseif ($period === '7 Hari Terakhir') {
                $startDate = $now->copy()->subDays(7)->toDateString();
                $endDate = $now->toDateString();
            } elseif ($period === 'Bulan Ini') {
                $startDate = $now->copy()->startOfMonth()->toDateString();
                $endDate = $now->copy()->endOfMonth()->toDateString();
            }
        }

        if ($startDate && $endDate) {
            $query->whereBetween('date', [$startDate, $endDate]);
        } elseif ($startDate) {
            $query->whereDate('date', '>=', $startDate);
        } elseif ($endDate) {
            $query->whereDate('date', '<=', $endDate);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->whereHas('user', function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('nik', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%");
            });
        }

        return $query;
    }
}
