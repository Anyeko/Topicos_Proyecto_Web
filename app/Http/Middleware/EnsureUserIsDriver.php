<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Models\UserType;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lo que solo hace el conductor en la app móvil: iniciar, pausar y finalizar el recorrido, enviar la ruta y reportar incidencias.
 * Un ayudante tiene su propia navegación (consulta su programación y sigue el recorrido, ver {@see EnsureUserIsStaff}) pero no puede
 * hacer nada de esto; una cuenta del panel o de un ciudadano con un token válido tampoco. Si la cuenta se desactiva después de iniciar
 * sesión, el siguiente servicio ya la rechaza.
 */
class EnsureUserIsDriver
{
    public const NOT_DRIVER = 'Su cuenta no tiene perfil de conductor.';

    public const ASSISTANT_READ_ONLY = 'Solo el conductor puede hacer esto. Como ayudante usted consulta su programación y sigue el recorrido.';

    public const INACTIVE = 'Su cuenta está inactiva. Consulte con la municipalidad.';

    /** Por qué la cuenta no puede hacer lo del conductor, o null si puede. */
    public static function problemWith(mixed $user): ?string
    {
        return match (true) {
            $user === null => null,
            ! $user instanceof User => self::NOT_DRIVER,
            $user->isPersonnel() && $user->usertype?->name === UserType::ASSISTANT => self::ASSISTANT_READ_ONLY,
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
