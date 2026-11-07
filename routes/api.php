<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\V1\DriverController;
use App\Http\Controllers\Api\V1\MobileAuthController;
use App\Http\Controllers\Api\V1\RouteController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('v1')->group(function () {
    Route::post('auth/login', [MobileAuthController::class, 'login'])->middleware('throttle:5,1');
    Route::middleware('auth:sanctum')->group(function () {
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
