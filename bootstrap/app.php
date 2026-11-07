<?php

use App\Http\Middleware\EnsureUserHasPermission;
use App\Http\Middleware\EnsureUserIsAdministrator;
use App\Http\Middleware\EnsureUserIsDriver;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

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
            'driver' => EnsureUserIsDriver::class,
        ]);

        // Primero se comprueba la cuenta y el permiso y después se busca el registro de la ruta: quien no tiene permiso
        // recibe 403 aunque el registro no exista, así no puede averiguar qué números de registro hay.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureUserIsAdministrator::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureUserHasPermission::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // La API siempre responde JSON (aunque el cliente no mande «Accept: application/json») y con mensajes en español, que la
        // app muestra tal cual.
        $exceptions->shouldRenderJsonWhen(fn (Request $request, Throwable $e) => $request->is('api/*') || $request->expectsJson());

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Su sesión terminó. Ingrese de nuevo.'], 401);
            }
        });

        // También cubre los registros que no existen o son de otro conductor (la API responde igual en los dos casos).
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'No se encontró lo que busca.'], 404);
            }
        });
    })->create();
