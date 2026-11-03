<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * El panel es solo para cuentas de sistema activas. El personal operativo (conductores, ayudantes, ...) solo usa el
 * módulo de marcación, y una cuenta inactiva no puede entrar ni seguir con la sesión abierta. Qué puede hacer cada
 * cuenta dentro del panel lo decide el middleware «permission».
 */
class EnsureUserIsAdministrator
{
    public const MESSAGE = 'Esta cuenta es de personal operativo y no tiene acceso al panel de administración. '
        . 'Para registrar su asistencia use el módulo de marcación.';

    public const INACTIVE_MESSAGE = 'Esta cuenta está inactiva. Consulte con un administrador.';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        $message = match (true) {
            $user === null => null,
            $user->isPersonnel() => self::MESSAGE,
            $user->status === false => self::INACTIVE_MESSAGE,
            default => null,
        };

        if ($message === null) {
            return $next($request);
        }

        // Una sesión que ya estuviera abierta se cierra.
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        return redirect()->route('login')->withErrors(['email' => $message]);
    }
}
