<?php

use App\Http\Controllers\admin\AdminController;
use App\Http\Controllers\admin\BrandController;
use App\Http\Controllers\admin\AttendanceController;
use App\Http\Controllers\admin\BrandModelController;
use App\Http\Controllers\admin\ContractController;
use App\Http\Controllers\admin\PersonnelController;
use App\Http\Controllers\admin\ScheduleController;
use App\Http\Controllers\admin\UserTypeController;
use App\Http\Controllers\admin\VehicleColorController;
use App\Http\Controllers\admin\VehicleController;
use App\Http\Controllers\admin\VehicleImageController;
use App\Http\Controllers\admin\VehicleTypeController;
use App\Http\Controllers\AttendanceMarkController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

// Módulo de marcación: lo usa el propio personal con su DNI y contraseña, sin iniciar sesión en el panel.
Route::get('marcacion', [AttendanceMarkController::class, 'show'])->name('attendance.mark');
Route::post('marcacion', [AttendanceMarkController::class, 'store'])->name('attendance.mark.store');

Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
    'administrator', // el personal operativo no entra al panel: solo usa /marcacion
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

        Route::controller(VehicleImageController::class)->group(function () {
            Route::get('vehicles/{vehicle}/images', 'index')->name('vehicles.images.index');
            Route::post('vehicles/{vehicle}/images', 'sync')->name('vehicles.images.sync');
        });

        // Gestión de personal
        Route::get('personnel/search', [PersonnelController::class, 'search'])->name('personnel.search');
        Route::post('personnel/check/{personnel?}', [PersonnelController::class, 'check'])->name('personnel.check');
        Route::resource('personnel', PersonnelController::class)->except('show');
        Route::resource('usertypes', UserTypeController::class)->except('show');

        Route::post('contracts/{contract}/toggle', [ContractController::class, 'toggle'])->name('contracts.toggle');
        Route::post('contracts/check/{contract?}', [ContractController::class, 'check'])->name('contracts.check');
        Route::resource('contracts', ContractController::class)->except(['show', 'destroy']);

        Route::get('attendances/preview', [AttendanceController::class, 'preview'])->name('attendances.preview');
        Route::post('attendances/check/{attendance?}', [AttendanceController::class, 'check'])->name('attendances.check');
        Route::resource('attendances', AttendanceController::class)->except('show');

        // Programación
        Route::resource('schedules', ScheduleController::class)->except('show');
    });
});
