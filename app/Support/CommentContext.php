<?php

namespace App\Support;

use App\Models\Programming;
use App\Models\Schedule;
use App\Models\Tour;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Qué estaba pasando en una zona cuando un vecino escribió su comentario: el recorrido que seguía en curso o, si no hay ninguno, la
 * programación de la zona del turno que cubría esa hora (un turno de noche sigue siendo del día anterior después de la medianoche).
 */
final class CommentContext
{
    /** @return array{0: Programming|null, 1: Tour|null} */
    public static function at(int $zoneId, CarbonInterface $moment): array
    {
        $running = Tour::inProgress()
            ->whereHas('programming', fn (Builder $query) => $query->where('zone_id', $zoneId))
            ->with('programming')->orderByDesc('started_at')->first();

        if ($running) {
            return [$running->programming, $running];
        }

        $schedule = Schedule::forTime($moment);

        if (! $schedule) {
            return [null, null];
        }

        $crossesMidnight = $schedule->time_start_short > $schedule->time_end_short;
        $date = $crossesMidnight && $moment->format('H:i') < $schedule->time_end_short ? $moment->copy()->subDay() : $moment->copy();

        $programming = Programming::query()->where('zone_id', $zoneId)->where('schedule_id', $schedule->id)
            ->whereDate('date', $date->toDateString())->with('tour')->first();

        return [$programming, $programming?->tour];
    }

    /**
     * Copia de lo que había en ese momento (para el seguimiento del panel): si la programación se cambia después, el comentario sigue
     * mostrando el conductor, el vehículo y el turno de cuando se escribió.
     *
     * @return array<string, mixed>|null
     */
    public static function snapshot(?Programming $programming, ?Tour $tour): ?array
    {
        if (! $programming) {
            return null;
        }

        $programming->loadMissing(['schedule', 'vehicle', 'driver', 'assistants']);

        return [
            'date' => $programming->date->toDateString(),
            'schedule' => $programming->schedule->label,
            'vehicle' => ['name' => $programming->vehicle->name, 'plate' => $programming->vehicle->plate],
            'driver' => $programming->driver?->full_name,
            'assistants' => $programming->assistants->map(fn ($user) => $user->full_name)->values()->all(),
            'status' => $programming->status,
            'tour_state' => $tour?->state(),
            'tour_started_at' => $tour?->started_at?->toIso8601String(),
        ];
    }
}
