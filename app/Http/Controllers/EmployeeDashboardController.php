<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\FactorySetting;
use App\Models\PayrollRecord;
use App\Models\ShiftSchedule;
use App\Models\User;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeDashboardController extends Controller
{
    public function __construct(protected AttendanceService $attendanceService)
    {
    }

    /**
     * Display employee mobile dashboard.
     */
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $now = Carbon::now('Asia/Makassar');
        $today = $now->toDateString();
        $month = $now->month;
        $year = $now->year;

        $factory = FactorySetting::current();
        $defaultShift1 = $factory->getShiftTimes('Shift 1');

        // Today's schedule
        $todaySchedule = ShiftSchedule::where('user_id', $user->id)
            ->whereDate('date', $today)
            ->first();

        // Today's attendance
        $todayAttendance = Attendance::where('user_id', $user->id)
            ->whereDate('date', $today)
            ->first();

        // Month's attendances for user
        $monthAttendances = Attendance::where('user_id', $user->id)
            ->whereMonth('date', $month)
            ->whereYear('date', $year)
            ->get();

        $totalPoints = $monthAttendances->sum('points_earned');

        // Leaderboard: top 3 employee point earners for current month
        $leaderboard = $this->attendanceService->getMonthlyLeaderboard($month, $year, 3, $user->id);

        $topEmployee = $leaderboard->first();

        $payroll = PayrollRecord::where('user_id', $user->id)
            ->where('period_month', $month)
            ->where('period_year', $year)
            ->first();

        $rewardBonus = $payroll ? (float) $payroll->reward_bonus : 0.00;

        return Inertia::render('Employee/Dashboard', [
            'todaySchedule' => $todaySchedule ? [
                'name' => $todaySchedule->shift_name,
                'time' => $todaySchedule->start_time && $todaySchedule->end_time
                    ? substr($todaySchedule->start_time, 0, 5).' - '.substr($todaySchedule->end_time, 0, 5).' WITA'
                    : 'Libur',
            ] : [
                'name' => 'Shift 1',
                'time' => $defaultShift1['start'].' - '.$defaultShift1['end'].' WITA',
            ],
            'attendanceStatus' => [
                'hasCheckedIn' => (bool) ($todayAttendance && $todayAttendance->time_in),
                'hasCheckedOut' => (bool) ($todayAttendance && $todayAttendance->time_out),
                'timeIn' => $todayAttendance?->time_in ? substr($todayAttendance->time_in, 0, 5) : null,
                'timeOut' => $todayAttendance?->time_out ? substr($todayAttendance->time_out, 0, 5) : null,
                'status' => $todayAttendance?->status,
                'points' => $todayAttendance?->points_earned ?? 0,
            ],
            'pointsSummary' => [
                'totalPoints' => $totalPoints,
                'targetPoints' => 900,
                'tierBonus' => $rewardBonus,
            ],
            'leaderboard' => $leaderboard,
            'topEmployee' => $topEmployee,
        ]);
    }
}
