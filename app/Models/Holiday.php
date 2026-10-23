<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Día feriado. Los feriados activos afectan la programación: en esas fechas no se generan recorridos.
 * Los inactivos no se consideran en ninguna validación.
 */
class Holiday extends Model
{
    /** Días que abarca «Próximos feriados» en el resumen del listado. */
    public const UPCOMING_DAYS = 30;

    protected $fillable = ['date', 'description', 'status'];

    protected $casts = ['date' => 'date:Y-m-d', 'status' => 'boolean'];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', true);
    }

    /** Día de la semana en minúsculas («domingo»). */
    public function getWeekdayAttribute(): string
    {
        return mb_strtolower($this->date->translatedFormat('l'));
    }

    /**
     * Feriados activos entre dos fechas (inclusive), indexados por fecha (Y-m-d).
     *
     * @return Collection<string, Holiday>
     */
    public static function activeBetween(CarbonInterface|string $from, CarbonInterface|string $to): Collection
    {
        $from = $from instanceof CarbonInterface ? $from->toDateString() : $from;
        $to = $to instanceof CarbonInterface ? $to->toDateString() : $to;

        return static::query()->active()
            ->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)
            ->orderBy('date')->get()
            ->keyBy(fn (Holiday $holiday) => $holiday->date->toDateString());
    }
}
