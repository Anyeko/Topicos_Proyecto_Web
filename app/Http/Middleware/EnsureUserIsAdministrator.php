<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * El panel de administración es solo para administradores (cuentas sin tipo de personal).
 * El personal operativo (conductores, ayudantes, ...) solo usa el módulo de marcación.
 */
class EnsureUserIsAdministrator
{
    public const MESSAGE = 'Esta cuenta es de personal operativo y no tiene acceso al panel de administración. '
        . 'Para registrar su asistencia use el módulo de marcación.';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->isPersonnel()) {
            return $next($request);
        }

        // Una sesión de personal que ya estuviera abierta se cierra.
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json(['message' => self::MESSAGE], 403);
        }

        return redirect()->route('login')->withErrors(['email' => self::MESSAGE]);
    }
}
