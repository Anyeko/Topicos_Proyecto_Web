<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Models\UserType;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * La API de la app móvil es solo para conductores activos. Una cuenta del panel (o un ayudante) con un token válido no la
 * puede usar, y si la cuenta se desactiva después de iniciar sesión, el siguiente servicio ya la rechaza.
 */
class EnsureUserIsDriver
{
    public const NOT_DRIVER = 'Su cuenta no tiene perfil de conductor.';

    public const INACTIVE = 'Su cuenta está inactiva. Consulte con la municipalidad.';

    /** Por qué la cuenta no puede usar la app, o null si puede. */
    public static function problemWith(?User $user): ?string
    {
        return match (true) {
            $user === null => null,
            ! $user->isPersonnel() || $user->usertype?->name !== UserType::DRIVER => self::NOT_DRIVER,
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
