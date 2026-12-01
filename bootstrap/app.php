<?php

use App\Http\Middleware\EnsureAccountIsUser;
use App\Http\Middleware\EnsureUserHasPermission;
use App\Http\Middleware\EnsureUserIsAdministrator;
use App\Http\Middleware\EnsureUserIsCitizen;
use App\Http\Middleware\EnsureUserIsDriver;
use App\Http\Middleware\EnsureUserIsStaff;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Symfony\Component\HttpKernel\Exception\HttpException;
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
            // App móvil: «driver» = lo que solo hace el conductor; «staff» = lo que consulta también el ayudante; «citizen» = el
            // ciudadano; «account.user» = cierra a los ciudadanos las partes del personal.
            'driver' => EnsureUserIsDriver::class,
            'staff' => EnsureUserIsStaff::class,
            'citizen' => EnsureUserIsCitizen::class,
            'account.user' => EnsureAccountIsUser::class,
        ]);

        // Primero se comprueba la cuenta y el permiso y después se busca el registro de la ruta: quien no tiene permiso
        // recibe 403 aunque el registro no exista, así no puede averiguar qué números de registro hay.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureUserIsAdministrator::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureUserHasPermission::class);

        // Detrás de un proxy inverso (Caddy o Nginx delante, como en el despliegue con Docker) hay que creerle la cabecera
        // «X-Forwarded-Proto»; si no, con HTTPS las direcciones salen en http y el navegador bloquea los estilos. Solo se activa con
        // TRUSTED_PROXIES en el entorno («*» o una lista de IP separadas por comas): con el servidor expuesto directamente (IIS) debe
        // quedar vacío, porque confiar en esas cabeceras permitiría falsear la IP de quien consulta.
        if (is_string($proxies = env('TRUSTED_PROXIES')) && trim($proxies) !== '') {
            $middleware->trustProxies(at: trim($proxies) === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }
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

        // 419 «Page Expired»: el token de seguridad del formulario ya no vale. Pasa si la pantalla estuvo abierta más de 120 minutos
        // (lo que dura la sesión), si se ingresó o se salió desde otra pestaña, o si dos servidores del mismo equipo (el de desarrollo
        // y el de Docker) se pisaron la cookie de sesión. En vez de la pantalla de error, se vuelve al ingreso con un aviso.
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 419) {
                return null;
            }

            $message = 'Su sesión expiró. Ingrese de nuevo para continuar.';

            // Los formularios del panel por AJAX y la pantalla de asistencia siguen recibiendo 419 (esa pantalla lo usa para pedir un
            // token nuevo y reintentar), pero con el mensaje en español.
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 419);
            }

            // Quien tiene la sesión abierta y no está ingresando no va al login por un formulario viejo: ve el error de siempre.
            if ($request->user() !== null && ! $request->is('login')) {
                return null;
            }

            $redirect = redirect()->route('login')->with('status', $message);

            // Al ingresar, el correo que escribió se conserva (nunca la contraseña).
            return $request->is('login') ? $redirect->withInput($request->only('email')) : $redirect;
        });

        // También cubre los registros que no existen o son de otro conductor (la API responde igual en los dos casos).
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'No se encontró lo que busca.'], 404);
            }
        });
    })->create();
