<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Turno de trabajo (mañana, tarde, noche). */
class Schedule extends Model
{
    protected $table = 'schedules';

    protected $fillable = ['name', 'time_start', 'time_end', 'description'];

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function getTimeStartShortAttribute(): string
    {
        return substr($this->time_start, 0, 5);
    }

    public function getTimeEndShortAttribute(): string
    {
        return substr($this->time_end, 0, 5);
    }

    /** "Mañana (04:00 - 12:00)" */
    public function getLabelAttribute(): string
    {
        return "{$this->name} ({$this->time_start_short} - {$this->time_end_short})";
    }

    /** ¿La hora (H:i) cae dentro del turno? Un turno de noche puede terminar al día siguiente. */
    public function covers(string $time): bool
    {
        $time = substr($time, 0, 5);
        $start = $this->time_start_short;
        $end = $this->time_end_short;

        return $start < $end
            ? $time >= $start && $time < $end
            : $time >= $start || $time < $end;
    }

    /**
     * Turno que se cruza con el horario indicado, o null. Los turnos son cíclicos (de 24 h) y pueden cruzar la
     * medianoche; que dos turnos terminen y empiecen a la misma hora NO es un cruce.
     */
    public static function conflictFor(string $start, string $end, ?int $ignoreId = null): ?self
    {
        $mine = self::segments($start, $end);

        return static::query()
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->orderBy('time_start')->get()
            ->first(function (self $other) use ($mine) {
                foreach (self::segments($other->time_start_short, $other->time_end_short) as [$from, $to]) {
                    foreach ($mine as [$mineFrom, $mineTo]) {
                        if ($from < $mineTo && $mineFrom < $to) {
                            return true;
                        }
                    }
                }

                return false;
            });
    }

    /**
     * El horario como tramos en minutos desde las 00:00: uno solo, o dos si el turno cruza la medianoche.
     *
     * @return array<int, array{0: int, 1: int}>
     */
    private static function segments(string $start, string $end): array
    {
        $from = (int) substr($start, 0, 2) * 60 + (int) substr($start, 3, 2);
        $to = (int) substr($end, 0, 2) * 60 + (int) substr($end, 3, 2);

        return $from < $to ? [[$from, $to]] : [[$from, 1440], [0, $to]];
    }

    /**
     * Desde cuándo valen las marcaciones de este turno en un día: {@see Attendance::EARLY_MINUTES} minutos antes de que
     * empiece. Una marcación anterior (por ejemplo a las 13:00 para un turno de las 18:00) no cuenta para este turno.
     */
    public function attendanceOpensAt(CarbonInterface $day): Carbon
    {
        return Carbon::parse($day->toDateString() . ' ' . $this->time_start_short)->subMinutes(Attendance::EARLY_MINUTES);
    }

    /** Turno que corresponde a una hora, o null si ningún turno la cubre. */
    public static function forTime(CarbonInterface|string $time): ?self
    {
        $time = $time instanceof CarbonInterface ? $time->format('H:i') : $time;

        return static::query()->orderBy('time_start')->get()->first(fn (self $schedule) => $schedule->covers($time));
    }
}
