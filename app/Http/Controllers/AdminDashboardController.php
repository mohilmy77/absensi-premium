<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\FactorySetting;
use App\Models\ShiftSchedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminDashboardController extends Controller
{
    /**
     * Display admin main dashboard.
     */
    public function __invoke(Request $request): Response
    {
        $now = Carbon::now('Asia/Makassar');
        $today = $now->toDateString();
        $month = $now->month;
        $year = $now->year;

        $factory = FactorySetting::current();

        $totalEmployees = User::where('role', 'karyawan')->count();
        $activeEmployees = User::where('role', 'karyawan')->where('is_active', true)->count();

        // Today's attendances
        $todayAttendances = Attendance::with(['user.employeeProfile', 'schedule'])
            ->whereDate('date', $today)
            ->get();

        $hadirCount = $todayAttendances->whereNotNull('time_in')->count();
        $tepatWaktuCount = $todayAttendances->filter(fn ($a) => str_contains($a->status, 'Tepat waktu'))->count();
        $terlambatCount = $todayAttendances->filter(fn ($a) => str_contains($a->status, 'Terlambat'))->count();
        $izinSakitCount = $todayAttendances->filter(fn ($a) => in_array($a->status, ['Izin', 'Sakit']))->count();
        $rotasiShiftCount = $todayAttendances->filter(fn ($a) => $a->status === 'Rotasi Shift')->count();
        $alpaCount = max(0, $activeEmployees - $hadirCount - $izinSakitCount - $rotasiShiftCount);

        // Audit records for today
        $auditRecords = $todayAttendances->map(function ($att) {
            return [
                'id' => $att->id,
                'employeeId' => $att->user->nik,
                'username' => $att->user->username,
                'name' => $att->user->name,
                'division' => $att->user->employeeProfile?->division ?? 'Produksi',
                'shift' => $att->schedule?->shift_name ?? 'Shift 1',
                'timeIn' => $att->time_in ? substr($att->time_in, 0, 5) : '-',
                'timeOut' => $att->time_out ? substr($att->time_out, 0, 5) : '-',
                'photo' => $att->photo_in_url,
                'photoOut' => $att->photo_out_url,
                'status' => $att->status,
                'points' => $att->points_earned,
                'distance' => $att->distance_in,
                'distanceOut' => $att->distance_out,
                'lat' => (float) $att->lat_in,
                'lng' => (float) $att->long_in,
                'latOut' => (float) $att->lat_out,
                'lngOut' => (float) $att->long_out,
                'date' => $att->date->toDateString(),
            ];
        });

        // 7-day Trend Data
        $daysMap = ['Sun' => 'Min', 'Mon' => 'Sen', 'Tue' => 'Sel', 'Wed' => 'Rab', 'Thu' => 'Kam', 'Fri' => 'Jum', 'Sat' => 'Sab'];
        $weeklyTrend = [];
        $maxDailyAttendance = 1;
        for ($i = 6; $i >= 0; $i--) {
            $curDate = $now->copy()->subDays($i);
            $dateStr = $curDate->toDateString();
            $dayName = ($daysMap[$curDate->format('D')] ?? $curDate->format('D')).', '.$curDate->format('j');

            $dayAtts = Attendance::whereDate('date', $dateStr)->get();
            $tepat = $dayAtts->filter(fn ($a) => str_contains($a->status, 'Tepat waktu'))->count();
            $terlambat = $dayAtts->filter(fn ($a) => str_contains($a->status, 'Terlambat'))->count();
            $alpa = $dayAtts->filter(fn ($a) => $a->status === 'Alpa')->count();
            $total = $tepat + $terlambat + $alpa;

            if ($total > $maxDailyAttendance) {
                $maxDailyAttendance = $total;
            }

            $weeklyTrend[] = [
                'date' => $dateStr,
                'dayLabel' => $dayName,
                'tepatWaktu' => $tepat,
                'terlambat' => $terlambat,
                'alpa' => $alpa,
                'total' => $total,
                'isToday' => $i === 0,
            ];
        }

        $startDate = $now->copy()->subDays(6);
        $trendRangeLabel = $startDate->format('j').' - '.$now->format('j M Y');

        // Shift Operations Overview (Dynamic)
        $nowHM = $now->format('H:i');
        $activeEmployeeIds = User::where('role', 'karyawan')->where('is_active', true)->pluck('id');
        $todaySchedules = ShiftSchedule::whereDate('date', $today)
            ->whereIn('user_id', $activeEmployeeIds)
            ->get()
            ->keyBy('user_id');

        $scheduledByShift = [
            'Shift 1' => 0,
            'Shift 2' => 0,
            'Shift 3' => 0,
        ];
        foreach ($activeEmployeeIds as $empId) {
            $shiftName = $todaySchedules->get($empId)?->shift_name ?? 'Shift 1';
            if (isset($scheduledByShift[$shiftName])) {
                $scheduledByShift[$shiftName]++;
            }
        }

        $attendedByShift = [
            'Shift 1' => 0,
            'Shift 2' => 0,
            'Shift 3' => 0,
        ];
        foreach ($todayAttendances->whereNotNull('time_in') as $att) {
            $shiftName = $att->schedule?->shift_name ?? ($todaySchedules->get($att->user_id)?->shift_name ?? 'Shift 1');
            if (isset($attendedByShift[$shiftName])) {
                $attendedByShift[$shiftName]++;
            }
        }

        $resolveShiftStatus = function (string $start, string $end) use ($nowHM): string {
            $isActive = false;
            if ($end === '00:00' && $start > '00:00') {
                $isActive = $nowHM >= $start;
            } elseif ($start <= $end) {
                $isActive = $nowHM >= $start && $nowHM < $end;
            } else {
                $isActive = $nowHM >= $start || $nowHM < $end;
            }

            if ($isActive) {
                return 'Berlangsung';
            }

            if ($start === '00:00') {
                return $nowHM >= '12:00' ? 'Berikutnya' : 'Selesai';
            }

            return $nowHM < $start ? 'Berikutnya' : 'Selesai';
        };

        $shiftColors = [
            'Shift 1' => 'blue',
            'Shift 2' => 'amber',
            'Shift 3' => 'indigo',
        ];

        $shiftOperations = [];
        foreach (['Shift 1', 'Shift 2', 'Shift 3'] as $shiftName) {
            $times = $factory->getShiftTimes($shiftName);
            $scheduledCount = $scheduledByShift[$shiftName];
            $attendedCount = $attendedByShift[$shiftName];
            $percent = $scheduledCount > 0 ? min(100, (int) round(($attendedCount / $scheduledCount) * 100)) : 0;

            $shiftOperations[] = [
                'name' => $shiftName,
                'time' => str_replace(':', '.', $times['start']).' - '.str_replace(':', '.', $times['end']).' WITA',
                'status' => $resolveShiftStatus($times['start'], $times['end']),
                'color' => $shiftColors[$shiftName],
                'scheduledCount' => $scheduledCount,
                'attendedCount' => $attendedCount,
                'percent' => $percent,
            ];
        }

        // Leaderboard Top 3 for current month (Revision 5)
        $leaderboard = User::where('role', 'karyawan')
            ->where('is_active', true)
            ->with('employeeProfile')
            ->withSum(['attendances' => function ($q) use ($month, $year) {
                $q->whereMonth('date', $month)->whereYear('date', $year);
            }], 'points_earned')
            ->orderByDesc('attendances_sum_points_earned')
            ->take(3)
            ->get()
            ->map(function ($u, $idx) {
                return [
                    'rank' => $idx + 1,
                    'name' => $u->name,
                    'nik' => $u->nik,
                    'username' => $u->username,
                    'division' => $u->employeeProfile?->division ?? 'Produksi',
                    'points' => (int) ($u->attendances_sum_points_earned ?? 0),
                    'avatar' => $u->avatar ?? 'EM',
                ];
            });

        // Recent Activities from today's attendance logs
        $recentActivities = Attendance::with(['user.employeeProfile'])
            ->whereDate('date', $today)
            ->orderByDesc('updated_at')
            ->take(6)
            ->get()
            ->map(function ($att) {
                $type = 'info';
                $timeStr = '-';
                if ($att->time_out) {
                    $text = "{$att->user->name} melakukan absen pulang";
                    $timeStr = substr($att->time_out, 0, 5);
                    $type = 'success';
                } elseif ($att->time_in) {
                    $statusText = str_contains($att->status, 'Terlambat') ? ' (Terlambat)' : '';
                    $text = "{$att->user->name} melakukan absen masuk{$statusText}";
                    $timeStr = substr($att->time_in, 0, 5);
                    $type = str_contains($att->status, 'Terlambat') ? 'warning' : 'success';
                } else {
                    $text = "Pencatatan status {$att->status} untuk {$att->user->name}";
                    $timeStr = $att->created_at ? $att->created_at->setTimezone('Asia/Makassar')->format('H:i') : '-';
                    $type = in_array($att->status, ['Izin', 'Sakit', 'Rotasi Shift']) ? 'info' : 'danger';
                }

                return [
                    'text' => $text,
                    'time' => $timeStr,
                    'type' => $type,
                ];
            });

        return Inertia::render('Admin/Dashboard', [
            'factory' => $factory,
            'stats' => [
                'totalEmployees' => $totalEmployees,
                'activeEmployees' => $activeEmployees,
                'hadirToday' => $hadirCount,
                'tepatWaktu' => $tepatWaktuCount,
                'terlambat' => $terlambatCount,
                'izinSakit' => $izinSakitCount,
                'alpa' => $alpaCount,
            ],
            'todayRecords' => $auditRecords,
            'weeklyTrend' => $weeklyTrend,
            'trendRangeLabel' => $trendRangeLabel,
            'maxDailyAttendance' => $maxDailyAttendance,
            'shiftOperations' => $shiftOperations,
            'leaderboard' => $leaderboard,
            'recentActivities' => $recentActivities,
        ]);
    }
}
