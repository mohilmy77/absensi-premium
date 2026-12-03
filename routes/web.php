<?php

use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeeDashboardController;
use App\Http\Controllers\GeofencingController;
use App\Http\Controllers\ManualAttendanceController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ScheduleController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (auth()->check()) {
        return auth()->user()->isAdmin()
            ? redirect()->route('admin.dashboard')
            : redirect()->route('employee.dashboard');
    }

    return redirect()->route('login');
});

Route::get('/dashboard', function () {
    if (auth()->check()) {
        return auth()->user()->isAdmin()
            ? redirect()->route('admin.dashboard')
            : redirect()->route('employee.dashboard');
    }

    return redirect()->route('login');
})->middleware(['auth'])->name('dashboard');

// Employee Portal Routes
Route::middleware(['auth', 'role:karyawan'])->prefix('employee')->name('employee.')->group(function () {
    Route::get('/', EmployeeDashboardController::class)->name('dashboard');

    Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance');
    Route::post('/attendance', [AttendanceController::class, 'store'])->name('attendance.store');
    Route::post('/attendance/checkout', [AttendanceController::class, 'checkout'])->name('attendance.checkout');
    Route::get('/history', [AttendanceController::class, 'history'])->name('history');

    Route::get('/schedule', [ScheduleController::class, 'employeeView'])->name('schedule');
    Route::get('/payroll', [PayrollController::class, 'employeeView'])->name('payroll');

    Route::get('/password', [ProfileController::class, 'employeePassword'])->name('password');
    Route::put('/password', [ProfileController::class, 'updatePassword'])->name('password.update');
});

// Administrator Portal Routes
Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', AdminDashboardController::class)->name('dashboard');

    Route::get('/employees', [EmployeeController::class, 'index'])->name('employees');
    Route::post('/employees', [EmployeeController::class, 'store'])->name('employees.store');
    Route::put('/employees/{id}', [EmployeeController::class, 'update'])->name('employees.update');
    Route::delete('/employees/{id}', [EmployeeController::class, 'destroy'])->name('employees.destroy');
    Route::patch('/employees/{id}/toggle-active', [EmployeeController::class, 'toggleActive'])->name('employees.toggle-active');
    Route::post('/employees/{id}/reset-password', [EmployeeController::class, 'resetPassword'])->name('employees.reset-password');

    Route::get('/schedule', [ScheduleController::class, 'adminView'])->name('schedule');
    Route::get('/schedule/export', [ScheduleController::class, 'export'])->name('schedule.export');
    Route::post('/schedule', [ScheduleController::class, 'update'])->name('schedule.update');
    Route::post('/schedule/bulk-employee', [ScheduleController::class, 'bulkAssignEmployee'])->name('schedule.bulk-employee');
    Route::post('/schedule/copy-previous', [ScheduleController::class, 'copyPreviousWeek'])->name('schedule.copy-previous');

    Route::get('/geofencing', [GeofencingController::class, 'index'])->name('geofencing');
    Route::post('/geofencing', [GeofencingController::class, 'update'])->name('geofencing.update');

    Route::get('/manual-attendance', [ManualAttendanceController::class, 'index'])->name('manual');
    Route::get('/manual-attendance/export', [ManualAttendanceController::class, 'export'])->name('manual.export');
    Route::post('/manual-attendance', [ManualAttendanceController::class, 'store'])->name('manual.store');
    Route::delete('/manual-attendance/{id}', [ManualAttendanceController::class, 'destroy'])->name('manual.destroy');

    Route::get('/payroll', [PayrollController::class, 'adminView'])->name('payroll');
    Route::get('/payroll/export', [PayrollController::class, 'export'])->name('payroll.export');
    Route::get('/payroll/export-slips', [PayrollController::class, 'exportSlips'])->name('payroll.export-slips');
    Route::post('/payroll/adjustment', [PayrollController::class, 'addAdjustment'])->name('payroll.adjustment');
    Route::delete('/payroll/adjustment/{recordId}/{adjId}', [PayrollController::class, 'removeAdjustment'])->name('payroll.adjustment.destroy');

    Route::get('/profile', [ProfileController::class, 'adminProfile'])->name('profile');
    Route::put('/profile', [ProfileController::class, 'updateAdminProfile'])->name('profile.update');
    Route::put('/password', [ProfileController::class, 'updatePassword'])->name('password.update');
});

require __DIR__.'/auth.php';
