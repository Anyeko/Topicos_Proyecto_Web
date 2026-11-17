<?php

namespace App\Providers;

use App\Support\Permissions;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Cada permiso del catálogo es una habilidad del Gate: @can('colors.view'), $user->can('colors.view') y la
        // clave «can» de los ítems del menú.
        Permissions::registerGates();

        // @routecan('admin.brands.create') ... @endroutecan: muestra el contenido solo si el usuario puede abrir esa ruta.
        Blade::if('routecan', fn (string $route) => Permissions::allows(auth()->user(), $route));

        // Ingreso de la app móvil: 5 intentos por minuto por correo y dirección, como el ingreso del panel.
        RateLimiter::for('driver-login', fn (Request $request) => Limit::perMinute(5)
            ->by(Str::lower((string) $request->input('email')) . '|' . $request->ip())
            ->response(fn () => response()->json(['message' => 'Demasiados intentos. Espere un minuto e intente de nuevo.'], 429)));

        // Registro de ciudadanos desde la app: 30 por hora desde una misma dirección (en una sala de clases varios teléfonos comparten la
        // dirección, pero nadie se registra tantas veces seguidas).
        RateLimiter::for('citizen-register', fn (Request $request) => Limit::perHour(30)
            ->by((string) $request->ip())
            ->response(fn () => response()->json(['message' => 'Demasiados registros desde este equipo. Intente más tarde.'], 429)));
    }
}
