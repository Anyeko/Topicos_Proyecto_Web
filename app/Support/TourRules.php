<?php

namespace App\Support;

use App\Models\Attendance;
use App\Models\Programming;
use App\Models\Tour;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Reglas del recorrido que hace el conductor con la app: quién está presente, si ya puede iniciarlo y qué se exige para
 * finalizarlo. Reutiliza las del panel (asistencia del día en `Attendance::presenceOn` y la regla de
 * `ProgrammingController::finish`).
 */
class TourRules
{
    /**
     * Estado de cada integrante del personal el día de la programación: «in» (su última marcación es una entrada: está
     * presente), «out» (ya marcó su salida) o «none» (sin asistencia).
     *
     * @return array<int, array{state: string, time: string|null, since: string|null}> indexado por persona
     */
    public static function presence(Programming $programming): array
    {
        // Solo valen las marcaciones desde 30 minutos antes de que empiece el turno de la programación.
        return Attendance::presenceOn($programming->date, $programming->crew()->pluck('id')->all(), $programming->schedule);
    }

    /**
     * Si el recorrido ya se puede iniciar y, si no, por qué. Solo se inicia el día programado, con todo el personal presente,
     * una sola vez y mientras la programación no esté finalizada.
     *
     * @param  array<int, array{state: string}>  $presence  lo que devuelve {@see self::presence()}
     * @return array{all_present: bool, can_start: bool, blocked_reason: string|null}
     */
    public static function startState(Programming $programming, array $presence, ?Tour $tour = null): array
    {
        $tour ??= $programming->tour;
        $missing = $programming->crew()->filter(fn (User $user) => ($presence[$user->id]['state'] ?? 'none') !== 'in');
        $today = now()->toDateString();
        $date = $programming->date->toDateString();

        $reason = match (true) {
            $programming->isFinished() => 'Esta programación ya fue finalizada.',
            $tour !== null => 'El recorrido ya fue iniciado.',
            $date > $today => 'Todavía no se puede iniciar: la programación es del ' . $programming->date->format('d/m/Y') . '.',
            $date < $today => 'La fecha de esta programación ya pasó.',
            $missing->isNotEmpty() => 'Falta marcar asistencia: ' . $missing->map(fn (User $user) => $user->full_name)->implode(', ') . '.',
            default => null,
        };

        return ['all_present' => $missing->isEmpty(), 'can_start' => $reason === null, 'blocked_reason' => $reason];
    }

    /**
     * Personal que no registra ninguna asistencia presente el día de la programación (misma regla que usa el panel para
     * finalizarla: de eso depende que el vehículo pueda iniciar el recorrido).
     *
     * @return Collection<int, User>
     */
    public static function withoutAttendance(Programming $programming): Collection
    {
        return $programming->crew()->reject(fn (User $user) => $user->hasAttendedOn($programming->date))->values();
    }
}
