<?php

use App\Http\Controllers\admin\AdminController;
use App\Http\Controllers\admin\BrandController;
use App\Http\Controllers\admin\BrandModelController;
use App\Http\Controllers\admin\PersonnelController;
use App\Http\Controllers\admin\ScheduleController;
use App\Http\Controllers\admin\UserTypeController;
use App\Http\Controllers\admin\VehicleColorController;
use App\Http\Controllers\admin\VehicleController;
use App\Http\Controllers\admin\VehicleImageController;
use App\Http\Controllers\admin\VehicleTypeController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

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

        // Programación
        Route::resource('schedules', ScheduleController::class)->except('show');
    });
});
