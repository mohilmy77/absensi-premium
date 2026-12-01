<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\PayrollRecord;
use App\Models\ShiftSchedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeDashboardController extends Controller
{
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
        $daysPresent = $monthAttendances->whereNotNull('time_in')->count();
        $penaltiesTotal = (float) $monthAttendances->sum('penalty_amount');

        // Leaderboard: find top 5 employee point earners for current month
        $leaderboard = User::where('role', 'karyawan')
            ->where('is_active', true)
            ->with('employeeProfile')
            ->withSum(['attendances' => function ($q) use ($month, $year) {
                $q->whereMonth('date', $month)->whereYear('date', $year);
            }], 'points_earned')
            ->orderByDesc('attendances_sum_points_earned')
            ->take(5)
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

        $topEmployee = $leaderboard->first();

        // Current month payroll record
        $payroll = PayrollRecord::where('user_id', $user->id)
            ->where('period_month', $month)
            ->where('period_year', $year)
            ->first();

        $dailyWage = (float) ($user->employeeProfile?->daily_wage ?? 50000.00);
        $basePay = $payroll ? (float) $payroll->base_pay : ($daysPresent * $dailyWage);
        $rewardBonus = $payroll ? (float) $payroll->reward_bonus : 0.00;
        $netSalary = $payroll ? (float) $payroll->net_salary : ($basePay + $rewardBonus - $penaltiesTotal);

        return Inertia::render('Employee/Dashboard', [
            'todaySchedule' => $todaySchedule ? [
                'name' => $todaySchedule->shift_name,
                'time' => $todaySchedule->start_time && $todaySchedule->end_time
                    ? substr($todaySchedule->start_time, 0, 5).' - '.substr($todaySchedule->end_time, 0, 5).' WITA'
                    : 'Libur',
            ] : [
                'name' => 'Shift 1',
                'time' => '08:00 - 17:00 WITA',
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
            'payrollSummary' => [
                'daysPresent' => $daysPresent,
                'dailyWage' => $dailyWage,
                'basePay' => $basePay,
                'rewardBonus' => $rewardBonus,
                'penaltiesTotal' => $penaltiesTotal,
                'netSalary' => $netSalary,
            ],
        ]);
    }
}
