<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/** Turno de trabajo (mañana, tarde, noche). */
class Schedule extends Model
{
    protected $table = 'schedules';

    protected $fillable = ['name', 'time_start', 'time_end', 'description'];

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

    /** Turno que corresponde a una hora, o null si ningún turno la cubre. */
    public static function forTime(CarbonInterface|string $time): ?self
    {
        $time = $time instanceof CarbonInterface ? $time->format('H:i') : $time;

        return static::query()->orderBy('time_start')->get()->first(fn (self $schedule) => $schedule->covers($time));
    }
}
