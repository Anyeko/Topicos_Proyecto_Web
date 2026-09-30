<?php

use App\Http\Controllers\admin\AdminController;
use App\Http\Controllers\admin\AttendanceController;
use App\Http\Controllers\admin\BrandController;
use App\Http\Controllers\admin\BrandModelController;
use App\Http\Controllers\admin\ContractController;
use App\Http\Controllers\admin\PersonnelController;
use App\Http\Controllers\admin\ScheduleController;
use App\Http\Controllers\admin\UserTypeController;
use App\Http\Controllers\admin\VacationController;
use App\Http\Controllers\admin\VehicleColorController;
use App\Http\Controllers\admin\VehicleController;
use App\Http\Controllers\admin\VehicleImageController;
use App\Http\Controllers\admin\VehicleTypeController;
use App\Http\Controllers\AttendanceMarkController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

// Marcación pública de asistencia con DNI y clave (sin sesión).
Route::get('marcacion', [AttendanceMarkController::class, 'show'])->name('attendance.mark');
Route::post('marcacion', [AttendanceMarkController::class, 'store'])->middleware('throttle:60,1')->name('attendance.mark.store');

Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
])->group(function () {
    Route::redirect('/dashboard', '/admin')->name('dashboard');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('/', [AdminController::class, 'index'])->name('index');

        // Gestión de vehículos
        Route::resource('brands', BrandController::class)->except('show');
        Route::get('brands/{brand}/models', [BrandController::class, 'models'])->name('brands.models');
        Route::resource('brandmodels', BrandModelController::class)->except('show');
        Route::resource('vehicletypes', VehicleTypeController::class)->except('show');
        Route::resource('vehiclecolors', VehicleColorController::class)->except('show');
        Route::resource('vehicles', VehicleController::class)->except('show');

        Route::controller(VehicleImageController::class)->scopeBindings()->group(function () {
            Route::get('vehicles/{vehicle}/images', 'index')->name('vehicles.images.index');
            Route::post('vehicles/{vehicle}/images', 'store')->name('vehicles.images.store');
            Route::put('vehicles/{vehicle}/images/{image}/profile', 'setProfile')->name('vehicles.images.profile');
            Route::delete('vehicles/{vehicle}/images/{image}', 'destroy')->name('vehicles.images.destroy');
        });

        // Gestión de personal
        Route::resource('personnel', PersonnelController::class)->except('show');
        Route::resource('usertypes', UserTypeController::class)->except('show');
        Route::resource('contracts', ContractController::class)->except('show');
        Route::get('vacations/balance', [VacationController::class, 'balance'])->name('vacations.balance');
        Route::resource('vacations', VacationController::class)->except('show');
        Route::resource('attendances', AttendanceController::class)->except('show');

        // Programación
        Route::resource('schedules', ScheduleController::class)->except('show');
    });
});
