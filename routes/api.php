<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\IncidentController;
use App\Http\Controllers\Api\V1\ProgrammingController;
use App\Http\Controllers\Api\V1\TourController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// API de la app móvil del conductor (ver docs/API_CONTRATO.md en el proyecto de la app).
Route::prefix('v1')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:driver-login');

    Route::middleware(['auth:sanctum', 'driver'])->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);

        Route::get('programmings', [ProgrammingController::class, 'index']);
        Route::get('programmings/today', [ProgrammingController::class, 'today']);
        Route::post('programmings/{id}/tour/start', [ProgrammingController::class, 'startTour'])->whereNumber('id');

        // «active» va antes de «{id}» (y el número se restringe) para que no se tome como un identificador.
        Route::get('tours/active', [TourController::class, 'active']);
        Route::get('tours', [TourController::class, 'index']);
        Route::get('tours/{id}', [TourController::class, 'show'])->whereNumber('id');
        Route::post('tours/{id}/points', [TourController::class, 'points'])->whereNumber('id');
        Route::post('tours/{id}/finish', [TourController::class, 'finish'])->whereNumber('id');
        Route::post('tours/{id}/pause', [TourController::class, 'pause'])->whereNumber('id');
        Route::post('tours/{id}/resume', [TourController::class, 'resume'])->whereNumber('id');
        Route::post('tours/{id}/incidents', [IncidentController::class, 'store'])->whereNumber('id');
    });
});
