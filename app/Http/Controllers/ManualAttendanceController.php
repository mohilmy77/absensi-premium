<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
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

class ManualAttendanceController extends Controller
{
    /**
     * Display attendance recapitulation & manual entry view.
     */
    public function index(Request $request): Response
    {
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

        $attendances = Attendance::with(['user.employeeProfile', 'schedule'])
            ->orderBy('date', 'desc')
            ->orderBy('id', 'desc')
            ->get()
            ->map(function ($att) {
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
            });

        $factory = FactorySetting::current();

        return Inertia::render('Admin/ManualAttendance', [
            'employees' => $employees,
            'records' => $attendances,
            'factory' => [
                'latitude' => (float) $factory->latitude,
                'longitude' => (float) $factory->longitude,
                'radius_meters' => (int) ($factory->radius_meters ?? 100),
                'alpa_penalty_amount' => (float) ($factory->alpa_penalty_amount ?? 100000),
                'izin_sakit_no_attachment_penalty' => (float) ($factory->izin_sakit_no_attachment_penalty ?? 50000),
                'izin_sakit_with_attachment_penalty' => (float) ($factory->izin_sakit_with_attachment_penalty ?? 0),
            ],
        ]);
    }

    /**
     * Store manual attendance record (Sakit, Izin, Alpa only).
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'status' => ['required', 'string', 'in:Sakit,Izin,Alpa'],
            'date' => ['required', 'date'],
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

        // Handle attachment file upload (Surat Izin / Dokter)
        $photoIn = null;
        $hasAttachment = false;
        if ($request->hasFile('attachment')) {
            $path = $request->file('attachment')->store('attendance_photos', 'public');
            $photoIn = '/storage/'.$path;
            $hasAttachment = true;
        }

        // Shift automatically fetched from ShiftSchedule for that day (User request: don't choose shift)
        $schedule = ShiftSchedule::where('user_id', $user->id)->whereDate('date', $dateStr)->first();
        $scheduleId = $schedule?->id;

        $factory = FactorySetting::current();

        // Salary deduction & points rules (configured in Pengaturan Pabrik):
        $penalty = 0.00;
        if ($status === 'Alpa') {
            $penalty = (float) ($factory->alpa_penalty_amount ?? 100000.00);
        } elseif ($status === 'Izin' || $status === 'Sakit') {
            $penalty = $hasAttachment
                ? (float) ($factory->izin_sakit_with_attachment_penalty ?? 0.00)
                : (float) ($factory->izin_sakit_no_attachment_penalty ?? 50000.00);
        }

        $points = 0;

        Attendance::create([
            'user_id' => $user->id,
            'schedule_id' => $scheduleId,
            'date' => $dateStr,
            'time_in' => null,
            'time_out' => null,
            'photo_in' => $photoIn,
            'photo_out' => null,
            'status' => $status,
            'status_note' => $note,
            'points_earned' => $points,
            'penalty_amount' => $penalty,
        ]);

        return back()->with('success', "Catatan absensi manual {$status} untuk {$user->name} berhasil disimpan.");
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
        $query = Attendance::with(['user.employeeProfile', 'schedule'])
            ->orderBy('date', 'desc')
            ->orderBy('id', 'desc');

        if ($request->filled('division') && $request->input('division') !== 'Semua divisi') {
            $query->whereHas('user.employeeProfile', function ($q) use ($request) {
                $q->where('division', $request->input('division'));
            });
        }

        if ($request->filled('shift') && $request->input('shift') !== 'Semua shift') {
            $query->whereHas('schedule', function ($q) use ($request) {
                $q->where('shift_name', $request->input('shift'));
            });
        }

        if ($request->filled('status') && $request->input('status') !== 'Semua') {
            $query->where('status', 'like', '%' . $request->input('status') . '%');
        }

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween('date', [$request->input('start_date'), $request->input('end_date')]);
        } elseif ($request->filled('start_date')) {
            $query->whereDate('date', '>=', $request->input('start_date'));
        } elseif ($request->filled('end_date')) {
            $query->whereDate('date', '<=', $request->input('end_date'));
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->whereHas('user', function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('nik', 'like', "%{$search}%");
            });
        }

        $records = $query->get();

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
}
