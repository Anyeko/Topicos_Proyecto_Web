<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\Citizen\ProfileController as CitizenProfileController;
use App\Http\Controllers\Api\V1\Citizen\ProgrammingController as CitizenProgrammingController;
use App\Http\Controllers\Api\V1\Citizen\TourController as CitizenTourController;
use App\Http\Controllers\Api\V1\CitizenAuthController;
use App\Http\Controllers\Api\V1\DriverController;
use App\Http\Controllers\Api\V1\IncidentController;
use App\Http\Controllers\Api\V1\MobileAuthController;
use App\Http\Controllers\Api\V1\ProgrammingController;
use App\Http\Controllers\Api\V1\RouteController;
use App\Http\Controllers\Api\V1\TourController;
use App\Http\Controllers\Api\V1\ZoneController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// API de la app móvil nativa (Android, Kotlin): una sola app con tres tipos de cuenta. El ingreso es uno (/login) y dice cuál es la
// cuenta («role»): el conductor y el ayudante (personal) usan /programmings y /tours; el ciudadano se registra solo (/register) y usa
// /citizen/*. Ver docs/API_CONTRATO.md en el proyecto de la app.
Route::prefix('v1')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:driver-login');
    Route::post('register', [CitizenAuthController::class, 'register'])->middleware('throttle:citizen-register');
    // Pública: el registro la necesita antes de tener sesión.
    Route::get('zones', [ZoneController::class, 'index'])->middleware('throttle:60,1');

    // Cualquier cuenta con sesión.
    Route::post('logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');

    // Personal de calle (conductor y ayudante): consultan sus programaciones y sus recorridos. El ayudante solo mira.
    Route::middleware(['auth:sanctum', 'staff'])->group(function () {
        Route::get('programmings', [ProgrammingController::class, 'index']);
        Route::get('programmings/today', [ProgrammingController::class, 'today']);
        Route::get('tours', [TourController::class, 'index']);
        Route::get('tours/{id}', [TourController::class, 'show'])->whereNumber('id');
        Route::get('tours/{id}/track', [TourController::class, 'track'])->whereNumber('id');
    });

    // Lo que solo hace el conductor: iniciar, enviar la ruta, pausar, reportar incidencias y finalizar.
    Route::middleware(['auth:sanctum', 'driver'])->group(function () {
        Route::post('programmings/{id}/tour/start', [ProgrammingController::class, 'startTour'])->whereNumber('id');

        // «active» va antes de «{id}» (y el número se restringe) para que no se tome como un identificador.
        Route::get('tours/active', [TourController::class, 'active']);
        Route::post('tours/{id}/points', [TourController::class, 'points'])->whereNumber('id');
        Route::post('tours/{id}/finish', [TourController::class, 'finish'])->whereNumber('id');
        Route::post('tours/{id}/pause', [TourController::class, 'pause'])->whereNumber('id');
        Route::post('tours/{id}/resume', [TourController::class, 'resume'])->whereNumber('id');
        Route::post('tours/{id}/incidents', [IncidentController::class, 'store'])->whereNumber('id');
    });

    // Ciudadano: la zona donde vive, las programaciones y recorridos de esa zona (en vivo y pasados) y la calificación del servicio.
    Route::prefix('citizen')->middleware(['auth:sanctum', 'citizen'])->group(function () {
        Route::get('me', [CitizenProfileController::class, 'show']);
        Route::patch('me', [CitizenProfileController::class, 'update']);
        Route::get('programmings', [CitizenProgrammingController::class, 'index']);
        Route::get('programmings/{id}', [CitizenProgrammingController::class, 'show'])->whereNumber('id');
        Route::get('tours', [CitizenTourController::class, 'index']);
        Route::get('tours/{id}', [CitizenTourController::class, 'show'])->whereNumber('id');
        Route::post('tours/{id}/rating', [CitizenTourController::class, 'rate'])->whereNumber('id');
    });
});

// API de la app móvil Flutter del conductor: ingreso en /auth, programaciones en /driver y /programming, recorridos en /routes
// (tablas route_sessions y route_points). No comparte rutas ni tablas con la de arriba.
Route::prefix('v1')->group(function () {
    Route::post('auth/login', [MobileAuthController::class, 'login'])->middleware('throttle:5,1');
    // Solo cuentas de usuario: el token de un ciudadano no la abre (sus números de cuenta se podrían confundir con los del personal).
    Route::middleware(['auth:sanctum', 'account.user'])->group(function () {
        Route::get('auth/me', [MobileAuthController::class, 'me']);
        Route::post('auth/logout', [MobileAuthController::class, 'logout']);
        Route::get('driver/programming', [DriverController::class, 'index']);
        Route::get('driver/programming/today', [DriverController::class, 'today']);
        Route::get('driver/programming/{programming}', [DriverController::class, 'show']);
        Route::get('programming/{programming}/attendance', [DriverController::class, 'attendance']);
        Route::post('programming/{programming}/route/start', [RouteController::class, 'start']);
        Route::get('routes/current', [RouteController::class, 'current']);
        Route::get('routes', [RouteController::class, 'index']);
        Route::get('routes/{route}', [RouteController::class, 'show']);
        Route::post('routes/{route}/points', [RouteController::class, 'points']);
        Route::post('routes/{route}/finish', [RouteController::class, 'finish']);
    });
});
