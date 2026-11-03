<?php

use App\Http\Middleware\EnsureUserHasPermission;
use App\Http\Middleware\EnsureUserIsAdministrator;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'administrator' => EnsureUserIsAdministrator::class,
            'permission' => EnsureUserHasPermission::class,
        ]);

        // Primero se comprueba la cuenta y el permiso y después se busca el registro de la ruta: quien no tiene permiso
        // recibe 403 aunque el registro no exista, así no puede averiguar qué números de registro hay.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureUserIsAdministrator::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureUserHasPermission::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
