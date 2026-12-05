<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\HrController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (Auth::check()) {
        return redirect()->route(Auth::user()->role === 'hr' ? 'hr.home' : 'employee.home');
    }

    return app(AuthController::class)->form();
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'form'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::middleware('role:employee')->prefix('employee')->group(function () {
        Route::get('/', [AttendanceController::class, 'index'])->name('employee.home');
        Route::get('/attendance', function () {
            return redirect()->route('employee.home');
        })->name('employee.attendance.index');
        Route::get('/history', [AttendanceController::class, 'history'])->name('employee.history');
        Route::get('/corrections', [AttendanceController::class, 'corrections'])->name('employee.corrections.index');
        Route::get('/attendance/{attendance}/photo/{step}', [AttendanceController::class, 'photo'])->name('employee.attendance.photo');
        Route::post('/attendance/{action}', [AttendanceController::class, 'action'])->name('employee.attendance.action');
        Route::post('/corrections', [AttendanceController::class, 'requestCorrection'])->name('employee.corrections.store');
    });

    Route::middleware('role:hr')->prefix('hr')->group(function () {
        Route::get('/reports/export', [HrController::class, 'exportReport'])->name('hr.reports.export');
        Route::get('/corrections/{correction}/decision', function () {
            return redirect()->route('hr.home', ['section' => 'corrections']);
        });
        Route::get('/{section?}', [HrController::class, 'index'])->name('hr.home');
        Route::post('/employees', [HrController::class, 'storeEmployee'])->name('hr.employees.store');
        Route::delete('/employees/{user}', [HrController::class, 'destroyEmployee'])->name('hr.employees.destroy');
        Route::delete('/employees/{user}/face', [HrController::class, 'removeEmployeeFace'])->name('hr.employees.face.destroy');
        Route::patch('/employees/{user}/status', [HrController::class, 'toggleEmployee'])->name('hr.employees.toggle');
        Route::post('/shifts', [HrController::class, 'storeShift'])->name('hr.shifts.store');
        Route::delete('/shifts/{shift}', [HrController::class, 'destroyShift'])->name('hr.shifts.destroy');
        Route::patch('/shifts/{shift}/status', [HrController::class, 'toggleShift'])->name('hr.shifts.toggle');
        Route::put('/shifts/{shift}', [HrController::class, 'updateShift'])->name('hr.shifts.update');
        Route::post('/locations', [HrController::class, 'storeLocation'])->name('hr.locations.store');
        Route::delete('/locations/{location}', [HrController::class, 'destroyLocation'])->name('hr.locations.destroy');
        Route::patch('/locations/{location}/status', [HrController::class, 'toggleLocation'])->name('hr.locations.toggle');
        Route::put('/locations/{location}', [HrController::class, 'updateLocation'])->name('hr.locations.update');
        Route::post('/schedules', [HrController::class, 'storeSchedule'])->name('hr.schedules.store');
        Route::delete('/schedules/{schedule}', [HrController::class, 'destroySchedule'])->name('hr.schedules.destroy');
        Route::put('/schedules/{schedule}', [HrController::class, 'updateSchedule'])->name('hr.schedules.update');
        Route::delete('/corrections/{correction}', [HrController::class, 'destroyCorrection'])->name('hr.corrections.destroy');
        Route::post('/corrections/{correction}/decision', [HrController::class, 'decideCorrection'])->name('hr.corrections.decide');
    });
});
