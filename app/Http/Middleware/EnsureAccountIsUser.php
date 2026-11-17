<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cierra a los ciudadanos las partes de la API hechas para el personal. Sanctum acepta el token de cualquier tipo de cuenta (usuario o
 * ciudadano) y los identificadores de las dos tablas se pueden confundir: sin esto, un ciudadano con el número 5 vería las
 * programaciones del conductor número 5.
 */
class EnsureAccountIsUser
{
    public const NOT_USER = 'Su cuenta no puede usar esta función.';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        return $user === null || $user instanceof User ? $next($request) : response()->json(['message' => self::NOT_USER], 403);
    }
}
