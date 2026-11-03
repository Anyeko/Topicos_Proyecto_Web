<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Módulo de marcación: el propio personal registra su asistencia con su DNI y su contraseña.
 * La fecha y la hora son las del momento; el turno y el tipo (entrada o salida) los calcula el sistema.
 */
class AttendanceMarkController extends Controller
{
    /** Intentos fallidos permitidos por DNI e IP antes de bloquear un minuto. */
    private const MAX_ATTEMPTS = 5;

    /** Segundos mínimos entre dos marcaciones de la misma persona (evita marcar dos veces por accidente). */
    private const MIN_SECONDS_BETWEEN = 60;

    public function show()
    {
        return view('attendance.mark');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'dni' => ['required', 'digits:8'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $key = 'attendance-mark:' . $data['dni'] . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            return response()->json([
                'message' => 'Demasiados intentos. Espere ' . RateLimiter::availableIn($key) . ' segundos.',
            ], 429);
        }

        $user = User::personnel()->where('dni', $data['dni'])->first();

        // Mismo mensaje si el DNI no existe o la contraseña es incorrecta.
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($key, 60);

            return response()->json(['message' => 'DNI o contraseña incorrectos.'], 422);
        }

        RateLimiter::clear($key);

        if (! $user->status) {
            return response()->json(['message' => 'Su usuario está inactivo. Consulte con su supervisor.'], 403);
        }

        // Solo marca quien tiene un contrato vigente y en curso hoy.
        if (! $user->contractOn(now())) {
            return response()->json([
                'message' => 'No tiene un contrato vigente: no puede marcar asistencia. Consulte con su supervisor.',
                'name' => $user->full_name,
            ], 403);
        }

        return $this->mark($user);
    }

    private function mark(User $user): JsonResponse
    {
        $now = now();

        $recent = Attendance::query()->where('user_id', $user->id)
            ->where('marked_at', '>', $now->copy()->subSeconds(self::MIN_SECONDS_BETWEEN))
            ->exists();

        if ($recent) {
            return response()->json([
                'message' => 'Ya registró su marcación hace un momento.',
                'name' => $user->full_name,
            ], 409);
        }

        $schedule = Schedule::forTime($now);
        $type = Attendance::resolveType($user->id, $now);

        Attendance::create([
            'user_id' => $user->id,
            'schedule_id' => $schedule?->id,
            'marked_at' => $now,
            'type' => $type,
            'status' => Attendance::PRESENT,
            'source' => Attendance::SOURCE_MARK,
        ]);

        return response()->json([
            'message' => $type === Attendance::OUT ? 'Salida registrada' : 'Entrada registrada',
            'type' => $type,
            'name' => $user->full_name,
            'time' => $now->format('H:i'),
            'schedule' => $schedule?->name,
            'warning' => $schedule ? null : 'No hay un turno configurado para esta hora: la asistencia se registró sin turno. Avise a su supervisor.',
        ]);
    }
}
