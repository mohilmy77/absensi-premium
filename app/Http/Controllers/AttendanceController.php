<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\FactorySetting;
use App\Models\PayrollRecord;
use App\Models\ShiftSchedule;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceController extends Controller
{
    public function __construct(
        protected AttendanceService $attendanceService
    ) {}

    /**
     * Display employee attendance page.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $now = Carbon::now('Asia/Makassar');
        $today = $now->toDateString();
        $yesterday = $now->copy()->subDay()->toDateString();
        $tomorrow = $now->copy()->addDay()->toDateString();

        $factory = FactorySetting::current();

        $schedule = null;
        $attendance = null;

        // 1. Check if there is an active session from yesterday needing checkout (e.g. Shift 2 ending at 00:00)
        // Active when current time is in the early morning within the shift's checkout window
        if ($now->hour < 12) {
            $yesterdayAtt = Attendance::where('user_id', $user->id)
                ->whereDate('date', $yesterday)
                ->first();

            if ($yesterdayAtt && $yesterdayAtt->time_in && ! $yesterdayAtt->time_out) {
                $yesterdaySched = ShiftSchedule::where('user_id', $user->id)
                    ->whereDate('date', $yesterday)
                    ->first();

                $yShiftName = $yesterdaySched?->shift_name ?? 'Shift 2';
                $yTimes = $factory->getShiftTimes($yShiftName);
                $yStart = $yTimes['start'];
                $yEnd = $yTimes['end'];

                $earlyMins = (int) ($factory->checkout_early_minutes ?? 30);
                $lateMins = (int) ($factory->checkout_late_minutes ?? 60);

                if ($this->attendanceService->isWithinCheckoutShiftWindow($now, $yStart, $yEnd, $earlyMins, $lateMins)) {
                    $schedule = $yesterdaySched ?? new ShiftSchedule([
                        'user_id' => $user->id,
                        'date' => $yesterday,
                        'shift_name' => $yShiftName,
                        'start_time' => $yStart.':00',
                        'end_time' => $yEnd.':00',
                    ]);
                    $attendance = $yesterdayAtt;
                }
            }
        }

        // 2. Check if tomorrow has Shift 3 starting at 00:00 and user is either within checkin window OR already checked in early
        if (! $schedule && $now->hour >= 18) {
            $tomorrowSched = ShiftSchedule::where('user_id', $user->id)
                ->whereDate('date', $tomorrow)
                ->first();

            $tShiftName = $tomorrowSched?->shift_name ?? 'Shift 3';
            $tTimes = $factory->getShiftTimes($tShiftName);
            $tStart = $tTimes['start'];
            $tEnd = $tTimes['end'];

            if ($tStart === '00:00') {
                $tomorrowAtt = Attendance::where('user_id', $user->id)
                    ->whereDate('date', $tomorrow)
                    ->first();

                $earlyMins = (int) ($factory->checkin_early_minutes ?? 30);
                $lateMins = (int) ($factory->checkin_late_minutes ?? 60);

                // If already checked in for tomorrow's Shift 3 (session is active)
                if ($tomorrowAtt && $tomorrowAtt->time_in && ! $tomorrowAtt->time_out) {
                    $schedule = $tomorrowSched ?? new ShiftSchedule([
                        'user_id' => $user->id,
                        'date' => $tomorrow,
                        'shift_name' => $tShiftName,
                        'start_time' => $tStart.':00',
                        'end_time' => $tEnd.':00',
                    ]);
                    $attendance = $tomorrowAtt;
                }
                // Or if within check-in window to check in for tomorrow's Shift 3
                elseif ((! $tomorrowAtt || ! $tomorrowAtt->time_in) && $this->attendanceService->isWithinCheckinShiftWindow($now, $tStart, $earlyMins, $lateMins)) {
                    $schedule = $tomorrowSched ?? new ShiftSchedule([
                        'user_id' => $user->id,
                        'date' => $tomorrow,
                        'shift_name' => $tShiftName,
                        'start_time' => $tStart.':00',
                        'end_time' => $tEnd.':00',
                    ]);
                    $attendance = $tomorrowAtt;
                }
            }
        }

        // 3. Normal / default: load today's schedule and attendance
        if (! $schedule) {
            $schedule = ShiftSchedule::where('user_id', $user->id)
                ->whereDate('date', $today)
                ->first();

            $attendance = Attendance::where('user_id', $user->id)
                ->whereDate('date', $today)
                ->first();
        }

        return Inertia::render('Employee/Attendance', [
            'factory' => $factory,
            'todaySchedule' => $schedule,
            'todayAttendance' => $attendance ? [
                'id' => $attendance->id,
                'timeIn' => $attendance->time_in,
                'timeOut' => $attendance->time_out,
                'status' => $attendance->status,
                'points' => $attendance->points_earned,
                'photo' => $attendance->photo_in_url,
                'photoOut' => $attendance->photo_out_url,
                'distance' => $attendance->distance_in,
                'distanceOut' => $attendance->distance_out,
                'lat' => (float) $attendance->lat_in,
                'lng' => (float) $attendance->long_in,
                'latOut' => (float) $attendance->lat_out,
                'lngOut' => (float) $attendance->long_out,
            ] : null,
        ]);
    }

    /**
     * Submit check-in (Masuk).
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'latitude' => ['required', 'numeric'],
            'longitude' => ['required', 'numeric'],
            'photo' => ['required', 'string'],
            'is_mock' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        $now = Carbon::now('Asia/Makassar');
        $today = $now->toDateString();
        $tomorrow = $now->copy()->addDay()->toDateString();
        $factory = FactorySetting::current();

        $targetDate = $today;
        $schedule = null;
        $shiftName = 'Shift 1';

        // Check if checking in late evening for tomorrow's Shift 3 (starts at 00:00)
        if ($now->hour >= 18) {
            $tomorrowSched = ShiftSchedule::where('user_id', $user->id)
                ->whereDate('date', $tomorrow)
                ->first();

            $tShiftName = $tomorrowSched?->shift_name ?? 'Shift 3';
            $tTimes = $factory->getShiftTimes($tShiftName);
            $tStart = ($tomorrowSched && $tomorrowSched->start_time) ? substr($tomorrowSched->start_time, 0, 5) : $tTimes['start'];

            $earlyMins = (int) ($factory->checkin_early_minutes ?? 30);
            $lateMins = (int) ($factory->checkin_late_minutes ?? 60);

            if ($tStart === '00:00' && $this->attendanceService->isWithinCheckinShiftWindow($now, $tStart, $earlyMins, $lateMins)) {
                $targetDate = $tomorrow;
                $schedule = $tomorrowSched;
                $shiftName = $tShiftName;
            }
        }

        if ($targetDate === $today) {
            $schedule = ShiftSchedule::where('user_id', $user->id)
                ->whereDate('date', $today)
                ->first();
            $shiftName = $schedule?->shift_name ?? 'Shift 1';
        }

        $existing = Attendance::where('user_id', $user->id)
            ->whereDate('date', $targetDate)
            ->first();

        if ($existing && in_array($existing->status, ['Sakit', 'Izin', 'Alpa', 'Cuti', 'Rotasi Shift'])) {
            $blockedMessage = $existing->status === 'Rotasi Shift'
                ? 'Anda tercatat Rotasi Shift untuk hari ini sehingga tidak perlu melakukan absensi pada shift hari ini. Anda dapat absen kembali pada jadwal shift berikutnya (termasuk Shift 3 pukul 00:00 mulai malam ini).'
                : "Anda sudah tercatat {$existing->status} oleh admin hari ini, sehingga tidak dapat melakukan absensi hari ini. Silakan absen kembali di hari berikutnya.";

            return back()->withErrors([
                'message' => $blockedMessage,
            ]);
        }

        if ($existing && $existing->time_in) {
            return back()->withErrors(['message' => 'Anda sudah melakukan absensi masuk untuk sesi kerja ini.']);
        }

        $lat = (float) $request->input('latitude');
        $lng = (float) $request->input('longitude');
        $isMock = (bool) $request->input('is_mock');

        $distance = $this->attendanceService->calculateDistance(
            $lat,
            $lng,
            (float) $factory->latitude,
            (float) $factory->longitude
        );

        if (! $isMock && $distance > $factory->radius_meters) {
            return back()->withErrors([
                'message' => "Posisi Anda berada di luar radius pabrik ({$distance} meter > {$factory->radius_meters} meter). Mohon mendekat ke lokasi pabrik.",
            ]);
        }

        if ($shiftName === 'Libur') {
            return back()->withErrors(['message' => 'Hari ini adalah jadwal Libur Anda. Anda tidak perlu melakukan absensi.']);
        }

        // Attendance Window Enforcement for the specific shift
        $shiftTimes = $factory->getShiftTimes($shiftName);
        $shiftStartTime = $shiftTimes['start'];

        $earlyMins = (int) ($factory->checkin_early_minutes ?? 30);
        $lateMins = (int) ($factory->checkin_late_minutes ?? 60);

        if (! $this->attendanceService->isWithinCheckinShiftWindow($now, $shiftStartTime, $earlyMins, $lateMins)) {
            $windowStart = $this->attendanceService->adjustTimeMinutes($shiftStartTime, -$earlyMins);
            $windowEnd = $this->attendanceService->adjustTimeMinutes($shiftStartTime, $lateMins);

            return back()->withErrors([
                'message' => "Presensi masuk saat ini tidak dapat dilakukan. Untuk {$shiftName} ({$shiftStartTime} WITA), presensi masuk dibuka pukul {$windowStart} s/d {$windowEnd} WITA ({$earlyMins} menit sebelum s/d {$lateMins} menit setelah jam masuk).",
            ]);
        }

        $calc = $this->attendanceService->calculatePointsAndPenalty($shiftStartTime.':00', $now, [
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

        $photoPath = $this->attendanceService->storeCompressedPhoto($request->input('photo'), $user->id, 'in');

        $attendance = Attendance::updateOrCreate(
            [
                'user_id' => $user->id,
                'date' => $targetDate,
            ],
            [
                'schedule_id' => $schedule?->id,
                'time_in' => $now->format('H:i:s'),
                'photo_in' => $photoPath,
                'lat_in' => $lat,
                'long_in' => $lng,
                'distance_in' => $distance,
                'status' => $calc['status'],
                'late_minutes' => $calc['late_minutes'],
                'points_earned' => $calc['points'],
                'penalty_amount' => $calc['penalty'],
            ]
        );

        // Update target month payroll record
        $this->syncPayrollRecord($user, Carbon::parse($targetDate));

        return back()->with('success', "Presensi masuk berhasil! Anda memperoleh +{$calc['points']} poin.");
    }

    /**
     * Submit check-out (Pulang).
     */
    public function checkout(Request $request): RedirectResponse
    {
        $request->validate([
            'latitude' => ['required', 'numeric'],
            'longitude' => ['required', 'numeric'],
            'photo' => ['required', 'string'],
            'is_mock' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        $now = Carbon::now('Asia/Makassar');
        $today = $now->toDateString();
        $yesterday = $now->copy()->subDay()->toDateString();
        $factory = FactorySetting::current();

        $targetAttendance = null;
        $targetSchedule = null;
        $shiftName = 'Shift 1';

        // 1. Check if there is an uncompleted session from yesterday that crosses midnight (e.g. Shift 2 ending at 00:00)
        if ($now->hour < 12) {
            $yesterdayAtt = Attendance::where('user_id', $user->id)
                ->whereDate('date', $yesterday)
                ->first();

            if ($yesterdayAtt && $yesterdayAtt->time_in && ! $yesterdayAtt->time_out) {
                $yesterdaySched = ShiftSchedule::where('user_id', $user->id)
                    ->whereDate('date', $yesterday)
                    ->first();

                $yShiftName = $yesterdaySched?->shift_name ?? 'Shift 2';
                $yTimes = $factory->getShiftTimes($yShiftName);
                $yStart = ($yesterdaySched && $yesterdaySched->start_time) ? substr($yesterdaySched->start_time, 0, 5) : $yTimes['start'];
                $yEnd = ($yesterdaySched && $yesterdaySched->end_time) ? substr($yesterdaySched->end_time, 0, 5) : $yTimes['end'];

                $earlyMins = (int) ($factory->checkout_early_minutes ?? 30);
                $lateMins = (int) ($factory->checkout_late_minutes ?? 60);

                if ($this->attendanceService->isWithinCheckoutShiftWindow($now, $yStart, $yEnd, $earlyMins, $lateMins)) {
                    $targetAttendance = $yesterdayAtt;
                    $targetSchedule = $yesterdaySched;
                    $shiftName = $yShiftName;
                }
            }
        }

        // 2. Otherwise check today's attendance
        if (! $targetAttendance) {
            $todayAtt = Attendance::where('user_id', $user->id)
                ->whereDate('date', $today)
                ->first();

            if ($todayAtt && in_array($todayAtt->status, ['Sakit', 'Izin', 'Alpa', 'Cuti', 'Rotasi Shift'])) {
                $blockedMessage = $todayAtt->status === 'Rotasi Shift'
                    ? 'Anda tercatat Rotasi Shift untuk hari ini sehingga tidak perlu melakukan absensi pada shift hari ini. Silakan absen kembali pada jadwal shift berikutnya.'
                    : "Anda sudah tercatat {$todayAtt->status} oleh admin hari ini, sehingga tidak dapat melakukan absensi hari ini. Silakan absen kembali di hari berikutnya.";

                return back()->withErrors([
                    'message' => $blockedMessage,
                ]);
            }

            if ($todayAtt && $todayAtt->time_in) {
                $todaySched = ShiftSchedule::where('user_id', $user->id)
                    ->whereDate('date', $today)
                    ->first();

                $targetAttendance = $todayAtt;
                $targetSchedule = $todaySched;
                $shiftName = $todaySched?->shift_name ?? 'Shift 1';
            }
        }

        if (! $targetAttendance || ! $targetAttendance->time_in) {
            return back()->withErrors(['message' => 'Anda belum melakukan absensi masuk hari ini.']);
        }

        if ($targetAttendance->time_out) {
            return back()->withErrors(['message' => 'Anda sudah melakukan absensi pulang untuk sesi kerja ini.']);
        }

        $lat = (float) $request->input('latitude');
        $lng = (float) $request->input('longitude');
        $isMock = (bool) $request->input('is_mock');

        $distance = $this->attendanceService->calculateDistance(
            $lat,
            $lng,
            (float) $factory->latitude,
            (float) $factory->longitude
        );

        if (! $isMock && $distance > $factory->radius_meters) {
            return back()->withErrors([
                'message' => "Posisi Anda berada di luar radius pabrik ({$distance} meter > {$factory->radius_meters} meter). Mohon mendekat ke lokasi pabrik.",
            ]);
        }

        // Attendance Window Enforcement for the specific shift
        $shiftTimes = $factory->getShiftTimes($shiftName);
        $shiftStartTime = $shiftTimes['start'];
        $shiftEndTime = $shiftTimes['end'];

        $earlyMins = (int) ($factory->checkout_early_minutes ?? 30);
        $lateMins = (int) ($factory->checkout_late_minutes ?? 60);

        if (! $this->attendanceService->isWithinCheckoutShiftWindow($now, $shiftStartTime, $shiftEndTime, $earlyMins, $lateMins)) {
            $windowStart = $this->attendanceService->adjustTimeMinutes($shiftEndTime, -$earlyMins);
            $windowEnd = $this->attendanceService->adjustTimeMinutes($shiftEndTime, $lateMins);

            return back()->withErrors([
                'message' => "Presensi pulang saat ini tidak dapat dilakukan. Untuk {$shiftName} (jam pulang {$shiftEndTime} WITA), presensi pulang dibuka pukul {$windowStart} s/d {$windowEnd} WITA ({$earlyMins} menit sebelum s/d {$lateMins} menit setelah jam pulang).",
            ]);
        }

        $photoPath = $this->attendanceService->storeCompressedPhoto($request->input('photo'), $user->id, 'out');

        $targetAttendance->update([
            'time_out' => $now->format('H:i:s'),
            'photo_out' => $photoPath,
            'lat_out' => $lat,
            'long_out' => $lng,
            'distance_out' => $distance,
        ]);

        $this->syncPayrollRecord($user, Carbon::parse($targetAttendance->date));

        return back()->with('success', 'Presensi pulang berhasil dicatat. Terima kasih atas dedikasi kerja Anda hari ini!');
    }

    /**
     * Display personal attendance history.
     */
    public function history(Request $request): Response
    {
        $user = $request->user();
        $now = Carbon::now('Asia/Makassar');

        $userAttendances = Attendance::where('user_id', $user->id);
        $totalHadir = (clone $userAttendances)->whereNotNull('time_in')->count();
        $totalTepatWaktu = (clone $userAttendances)->where('status', 'like', '%Tepat waktu%')->count();
        $totalTerlambat = (clone $userAttendances)->where('status', 'like', '%Terlambat%')->count();
        $totalIzinSakit = (clone $userAttendances)->whereIn('status', ['Izin', 'Sakit'])->count();
        $totalPoin = (int) (clone $userAttendances)->sum('points_earned');

        $query = Attendance::where('user_id', $user->id)
            ->with('schedule')
            ->orderBy('date', 'desc')
            ->orderBy('id', 'desc');

        $selectedStatus = $request->input('status', 'Semua status');
        if ($selectedStatus && $selectedStatus !== 'Semua status') {
            $query->where('status', 'like', '%'.$selectedStatus.'%');
        }

        $selectedPeriod = $request->input('period', 'Semua');
        if ($selectedPeriod === '7 Hari Terakhir') {
            $query->whereDate('date', '>=', $now->copy()->subDays(7)->toDateString());
        } elseif ($selectedPeriod === '30 Hari Terakhir') {
            $query->whereDate('date', '>=', $now->copy()->subDays(30)->toDateString());
        } elseif ($selectedPeriod === 'Bulan Ini') {
            $query->whereMonth('date', $now->month)->whereYear('date', $now->year);
        }

        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('date', 'like', "%{$search}%")
                    ->orWhere('status_note', 'like', "%{$search}%")
                    ->orWhereHas('schedule', fn ($sq) => $sq->where('shift_name', 'like', "%{$search}%"));
            });
        }

        $paginator = $query->paginate(6)->withQueryString();
        $recordsData = $paginator->getCollection()->map(fn ($rec) => [
            'id' => $rec->id,
            'name' => $user->name,
            'date' => $rec->date ? $rec->date->toDateString() : '',
            'shift' => $rec->schedule?->shift_name ?? 'Shift 1',
            'timeIn' => $rec->time_in ? substr($rec->time_in, 0, 5) : '-',
            'timeOut' => $rec->time_out ? substr($rec->time_out, 0, 5) : '-',
            'status' => $rec->status ?? '-',
            'points' => (int) ($rec->points_earned ?? 0),
            'penalty' => (float) ($rec->penalty_amount ?? 0),
            'photo' => $rec->photo_in_url,
            'photoOut' => $rec->photo_out_url,
            'distance' => $rec->distance_in,
            'distanceOut' => $rec->distance_out,
            'lat' => (float) ($rec->lat_in ?? 0),
            'lng' => (float) ($rec->long_in ?? 0),
            'latOut' => (float) ($rec->lat_out ?? 0),
            'lngOut' => (float) ($rec->long_out ?? 0),
        ])->values();

        $factory = FactorySetting::current();

        return Inertia::render('Employee/History', [
            'factory' => [
                'latitude' => (float) $factory->latitude,
                'longitude' => (float) $factory->longitude,
                'radius_meters' => (int) ($factory->radius_meters ?? 100),
            ],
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
                'totalHadir' => $totalHadir,
                'totalTepatWaktu' => $totalTepatWaktu,
                'totalTerlambat' => $totalTerlambat,
                'totalIzinSakit' => $totalIzinSakit,
                'totalPoin' => $totalPoin,
            ],
            'filters' => [
                'search' => $search,
                'period' => (string) $selectedPeriod,
                'status' => (string) $selectedStatus,
            ],
        ]);
    }

    /**
     * Recalculate monthly payroll summary for employee.
     */
    protected function syncPayrollRecord($user, ?Carbon $targetDate = null): void
    {
        $date = $targetDate ?: Carbon::now('Asia/Makassar');
        $month = $date->month;
        $year = $date->year;

        $monthAttendances = Attendance::where('user_id', $user->id)
            ->whereMonth('date', $month)
            ->whereYear('date', $year)
            ->get();

        $daysPresent = $this->attendanceService->countPaidDays($monthAttendances);
        $totalPoints = $monthAttendances->sum('points_earned');
        $attendancePenalties = (float) $monthAttendances->sum('penalty_amount');

        $dailyWage = (float) ($user->employeeProfile?->daily_wage ?? 50000.00);
        $basePay = $daysPresent * $dailyWage;

        // Reward evaluation
        $tierBonus = 0.00;
        if ($totalPoints >= 900) {
            $tierBonus = 250000.00;
        } elseif ($totalPoints >= 750) {
            $tierBonus = 150000.00;
        } elseif ($totalPoints >= 500) {
            $tierBonus = 100000.00;
        }

        $payroll = PayrollRecord::where('user_id', $user->id)
            ->where('period_month', $month)
            ->where('period_year', $year)
            ->first();

        $adjustments = $payroll ? ($payroll->adjustments ?? []) : [];
        $customBonus = collect($adjustments)->where('type', 'bonus')->sum('amount');
        $customTunjangan = collect($adjustments)->where('type', 'tunjangan')->sum('amount');
        $customKasbon = collect($adjustments)->where('type', 'kasbon')->sum('amount');
        $customPotongan = collect($adjustments)->where('type', 'potongan')->sum('amount');

        $rewardBonus = $tierBonus + $customBonus;
        $penaltiesTotal = $attendancePenalties + $customPotongan;
        $netSalary = max(0, $basePay + $rewardBonus + $customTunjangan - $penaltiesTotal - $customKasbon);

        PayrollRecord::updateOrCreate(
            [
                'user_id' => $user->id,
                'period_month' => $month,
                'period_year' => $year,
            ],
            [
                'days_present' => $daysPresent,
                'total_points' => $totalPoints,
                'base_pay' => $basePay,
                'reward_bonus' => $rewardBonus,
                'penalties_total' => $penaltiesTotal,
                'net_salary' => $netSalary,
            ]
        );
    }
}
