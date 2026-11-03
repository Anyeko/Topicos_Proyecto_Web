<?php

namespace App\Http\Middleware;

use App\Support\Permissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deja pasar al panel solo a quien tiene permiso para la ruta que pide. Qué permiso abre cada ruta lo dice el
 * catálogo (App\Support\Permissions): el permiso está vinculado a la ruta, no a cada controlador.
 */
class EnsureUserHasPermission
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route()?->getName();

        if ($route === null || Permissions::allows($request->user(), $route)) {
            return $next($request);
        }

        $needed = Permissions::forRoute($route);
        $message = $needed === null
            ? 'Esta sección no tiene permisos definidos y está cerrada.'
            : 'No tiene permiso para esta acción (' . Permissions::describe($needed[0]) . '). Solicítelo a un administrador.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'permissions' => $needed ?? []], 403);
        }

        return response()->view('admin.forbidden', ['message' => $message], 403);
    }
}
