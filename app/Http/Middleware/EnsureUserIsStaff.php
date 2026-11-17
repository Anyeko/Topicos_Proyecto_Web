<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Models\UserType;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lo que puede consultar el personal que sale a la calle: el conductor y el ayudante ven sus programaciones, su historial y el
 * recorrido en vivo de su cuadrilla. Una cuenta del panel o de un ciudadano con un token válido no entra, y si la cuenta se
 * desactiva después de iniciar sesión, el siguiente servicio ya la rechaza.
 */
class EnsureUserIsStaff
{
    public const NOT_STAFF = 'Su cuenta no tiene perfil de conductor ni de ayudante.';

    public const INACTIVE = EnsureUserIsDriver::INACTIVE;

    public const DRIVER = 'driver';

    public const ASSISTANT = 'assistant';

    /** El papel de la cuenta en la app (conductor o ayudante), o null si no es del personal de calle. */
    public static function roleOf(mixed $user): ?string
    {
        if (! $user instanceof User || ! $user->isPersonnel()) {
            return null;
        }

        return match ($user->usertype?->name) {
            UserType::DRIVER => self::DRIVER,
            UserType::ASSISTANT => self::ASSISTANT,
            default => null,
        };
    }

    /** Por qué la cuenta no puede usar la app del personal, o null si puede. */
    public static function problemWith(mixed $user): ?string
    {
        return match (true) {
            $user === null => null,
            self::roleOf($user) === null => self::NOT_STAFF,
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
