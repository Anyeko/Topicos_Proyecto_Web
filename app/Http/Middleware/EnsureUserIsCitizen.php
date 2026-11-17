<?php

namespace App\Http\Middleware;

use App\Models\Citizen;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** La parte de la API para ciudadanos: solo la usa un ciudadano registrado y activo (no el personal ni las cuentas del panel). */
class EnsureUserIsCitizen
{
    public const NOT_CITIZEN = 'Esta función es solo para ciudadanos.';

    public const INACTIVE = 'Su cuenta está inactiva. Consulte con la municipalidad.';

    public static function problemWith(mixed $user): ?string
    {
        return match (true) {
            $user === null => null,
            ! $user instanceof Citizen => self::NOT_CITIZEN,
            $user->status === false => self::INACTIVE,
            default => null,
        };
    }

    public function handle(Request $request, Closure $next): Response
    {
        $problem = self::problemWith($request->user());

        return $problem === null ? $next($request) : response()->json(['message' => $problem], 403);
    }
}
