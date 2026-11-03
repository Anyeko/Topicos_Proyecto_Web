<?php

namespace App\Providers;

use App\Support\Permissions;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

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
    }
}
