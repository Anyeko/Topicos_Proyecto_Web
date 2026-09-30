<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Marcación pública de asistencia con DNI y clave. La primera marcación del
 * turno registra la entrada y la siguiente la salida (incluye turnos que
 * terminan de madrugada).
 */
class AttendanceMarkController extends Controller
{
    /** Intentos fallidos permitidos por DNI e IP antes de bloquear un minuto. */
    private const MAX_ATTEMPTS = 5;

    /** Un turno abierto más antiguo que esto se considera olvidado y no admite salida. */
    private const MAX_SHIFT_HOURS = 16;

    /** Minutos mínimos entre entrada y salida (evita marcar dos veces por accidente). */
    private const MIN_MINUTES_BETWEEN = 5;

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

        // Mismo mensaje si el DNI no existe o la clave es incorrecta.
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($key, 60);

            return response()->json(['message' => 'DNI o clave incorrectos.'], 422);
        }

        RateLimiter::clear($key);

        return $this->mark($user);
    }

    private function mark(User $user): JsonResponse
    {
        $now = now();

        $open = Attendance::where('user_id', $user->id)
            ->whereNull('check_out')
            ->whereDate('date', '>=', $now->copy()->subDay()->toDateString())
            ->orderByDesc('date')->orderByDesc('check_in')
            ->first();

        $openSince = $open ? Carbon::parse($open->date->toDateString() . ' ' . $open->check_in) : null;

        // Hay una entrada abierta reciente: esta marcación es la salida.
        if ($openSince && $openSince->diffInHours($now) <= self::MAX_SHIFT_HOURS) {
            if ($openSince->diffInMinutes($now) < self::MIN_MINUTES_BETWEEN) {
                return response()->json([
                    'message' => 'Su entrada ya fue registrada a las ' . $open->check_in_short . '.',
                    'name' => $user->name,
                ], 409);
            }

            $open->update(['check_out' => $now->format('H:i:s')]);

            return response()->json([
                'message' => 'Salida registrada',
                'type' => 'check_out',
                'name' => $user->name,
                'time' => $now->format('H:i'),
            ]);
        }

        $today = Attendance::where('user_id', $user->id)->whereDate('date', $now->toDateString())->first();

        if ($today) {
            return response()->json([
                'message' => 'Ya registró su asistencia de hoy (entrada ' . $today->check_in_short . '). '
                    . 'Si falta su salida, consulte con su supervisor.',
                'name' => $user->name,
            ], 409);
        }

        Attendance::create([
            'user_id' => $user->id,
            'date' => $now->toDateString(),
            'check_in' => $now->format('H:i:s'),
            'source' => Attendance::SOURCE_WEB,
        ]);

        return response()->json([
            'message' => 'Entrada registrada',
            'type' => 'check_in',
            'name' => $user->name,
            'time' => $now->format('H:i'),
        ]);
    }
}
