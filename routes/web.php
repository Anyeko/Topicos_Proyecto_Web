<?php

use App\Http\Controllers\admin\AdminController;
use App\Http\Controllers\admin\BrandController;
use App\Http\Controllers\admin\AttendanceController;
use App\Http\Controllers\admin\BrandModelController;
use App\Http\Controllers\admin\ChangeController;
use App\Http\Controllers\admin\ChangeReasonController;
use App\Http\Controllers\admin\CommentController;
use App\Http\Controllers\admin\ContractController;
use App\Http\Controllers\admin\DashboardController;
use App\Http\Controllers\admin\HolidayController;
use App\Http\Controllers\admin\IncidentController;
use App\Http\Controllers\admin\PersonnelController;
use App\Http\Controllers\admin\ProfileController;
use App\Http\Controllers\admin\ProgrammingController;
use App\Http\Controllers\admin\ScheduleController;
use App\Http\Controllers\admin\StaffGroupController;
use App\Http\Controllers\admin\TourController;
use App\Http\Controllers\admin\UserController;
use App\Http\Controllers\admin\UserTypeController;
use App\Http\Controllers\admin\VehicleColorController;
use App\Http\Controllers\admin\VehicleController;
use App\Http\Controllers\admin\VehicleImageController;
use App\Http\Controllers\admin\VacationController;
use App\Http\Controllers\admin\VehicleTypeController;
use App\Http\Controllers\admin\ZoneController;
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

    // Cada ruta del panel pide el permiso que el catálogo (App\Support\Permissions) le asigna.
    Route::prefix('admin')->name('admin.')->middleware('permission')->group(function () {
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

        Route::post('vacations/{vacation}/approve', [VacationController::class, 'approve'])->name('vacations.approve');
        Route::post('vacations/{vacation}/reject', [VacationController::class, 'reject'])->name('vacations.reject');
        Route::get('vacations/preview', [VacationController::class, 'preview'])->name('vacations.preview');
        Route::post('vacations/check/{vacation?}', [VacationController::class, 'check'])->name('vacations.check');
        Route::resource('vacations', VacationController::class)->except('show');

        // Programación
        Route::post('schedules/check/{schedule?}', [ScheduleController::class, 'check'])->name('schedules.check');
        Route::resource('schedules', ScheduleController::class)->except('show');

        Route::get('ubigeo/provinces', [ZoneController::class, 'provinces'])->name('ubigeo.provinces');
        Route::get('ubigeo/districts', [ZoneController::class, 'districts'])->name('ubigeo.districts');
        Route::post('zones/check/{zone?}', [ZoneController::class, 'check'])->name('zones.check');
        Route::get('zones/map', [ZoneController::class, 'map'])->name('zones.map'); // antes del resource: «map» no es una zona
        Route::resource('zones', ZoneController::class);

        Route::post('holidays/load', [HolidayController::class, 'load'])->name('holidays.load');
        Route::post('holidays/check/{holiday?}', [HolidayController::class, 'check'])->name('holidays.check');
        Route::post('holidays/{holiday}/toggle', [HolidayController::class, 'toggle'])->name('holidays.toggle');
        Route::resource('holidays', HolidayController::class)->except('show');

        Route::post('staffgroups/check/{staffgroup?}', [StaffGroupController::class, 'check'])->name('staffgroups.check');
        Route::resource('staffgroups', StaffGroupController::class); // «show» es el detalle del grupo con su historial de cambios

        // Gestión de cambios: los motivos y la lista de cambios hechos a las programaciones (con el cambio masivo)
        Route::post('changereasons/check/{changereason?}', [ChangeReasonController::class, 'check'])->name('changereasons.check');
        Route::resource('changereasons', ChangeReasonController::class)->except('show');

        Route::controller(ChangeController::class)->group(function () {
            Route::post('changes/validate', 'validatePreview')->name('changes.validate');
            Route::delete('changes/batch/{batch}', 'destroyBatch')->name('changes.batch.destroy');
        });
        Route::resource('changes', ChangeController::class)->only(['index', 'create', 'store', 'show', 'destroy']);

        // Dashboard: el monitoreo del día (quién asistió y qué zonas pueden iniciar su recorrido)
        Route::controller(DashboardController::class)->group(function () {
            Route::get('dashboard', 'index')->name('dashboard');
            Route::get('dashboard/data', 'data')->name('dashboard.data'); // antes de {programming}: «data» no es una programación
            Route::get('dashboard/{programming}', 'show')->name('dashboard.show');
            Route::post('dashboard/{programming}/attendance', 'mark')->name('dashboard.mark'); // atajo de Asistencias (pide «Crear asistencias»)
        });

        // Recorridos de los conductores: en vivo, historial con la ruta y las incidencias que reportan desde la app.
        Route::controller(TourController::class)->group(function () {
            Route::get('tours/live', 'live')->name('tours.live'); // antes de {tour}: «live» no es un recorrido
            Route::get('tours/live/data', 'liveData')->name('tours.live.data');
            Route::get('tours/{tour}/track', 'track')->name('tours.track')->whereNumber('tour');
            Route::get('tours/{tour}', 'show')->name('tours.show')->whereNumber('tour');
            Route::get('tours', 'index')->name('tours.index');
        });
        Route::get('incidents/{incident}/photo', [IncidentController::class, 'photo'])->name('incidents.photo')->whereNumber('incident');
        Route::get('incidents', [IncidentController::class, 'index'])->name('incidents.index');

        // Comentarios de los vecinos (desde la app): seguimiento por zona, sus fotos y el cambio de estado.
        Route::get('comments', [CommentController::class, 'index'])->name('comments.index');
        Route::get('comments/{comment}/images/{image}', [CommentController::class, 'image'])->name('comments.image')->whereNumber(['comment', 'image']);
        Route::post('comments/{comment}/status', [CommentController::class, 'status'])->name('comments.status')->whereNumber('comment');

        Route::controller(ProgrammingController::class)->group(function () {
            Route::get('programmings/mass', 'massCreate')->name('programmings.mass');
            Route::post('programmings/mass', 'massStore')->name('programmings.mass.store');
            Route::get('programmings/mass/holidays', 'massHolidays')->name('programmings.mass.holidays');
            Route::post('programmings/mass/validate', 'massValidate')->name('programmings.mass.validate');
            Route::post('programmings/validate/{programming?}', 'validatePlan')->name('programmings.validate');
            Route::post('programmings/{programming}/finish', 'finish')->name('programmings.finish');
        });
        Route::resource('programmings', ProgrammingController::class);

        // Gestión de usuarios: las cuentas del panel, sus perfiles (tipos de usuario) y los permisos de cada una
        Route::post('users/check/{user?}', [UserController::class, 'check'])->name('users.check');
        Route::get('users/{user}/permissions', [UserController::class, 'permissions'])->name('users.permissions');
        Route::put('users/{user}/permissions', [UserController::class, 'updatePermissions'])->name('users.permissions.update');
        Route::resource('users', UserController::class)->except('show');
        Route::resource('profiles', ProfileController::class)->except('show');
    });
});
