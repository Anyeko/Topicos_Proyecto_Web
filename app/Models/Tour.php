<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Recorrido que el conductor hace con la app móvil para una programación: empieza cuando todo el personal ya asistió y termina
 * cuando el conductor lo finaliza con su observación. Mientras dura, la app envía las coordenadas del vehículo.
 */
class Tour extends Model
{
    protected $fillable = ['programming_id', 'driver_id', 'started_at', 'finished_at', 'observation', 'distance_m'];

    protected $casts = ['started_at' => 'datetime', 'finished_at' => 'datetime', 'distance_m' => 'integer'];

    public function programming(): BelongsTo
    {
        return $this->belongsTo(Programming::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function points(): HasMany
    {
        return $this->hasMany(TourPoint::class)->orderBy('recorded_at')->orderBy('id');
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(Incident::class)->orderBy('reported_at')->orderBy('id');
    }

    public function pauses(): HasMany
    {
        return $this->hasMany(TourPause::class)->orderBy('started_at')->orderBy('id');
    }

    /** Las calificaciones que los ciudadanos de la zona le pusieron al terminar (de 1 a 5 estrellas). */
    public function ratings(): HasMany
    {
        return $this->hasMany(TourRating::class)->latest('updated_at')->latest('id');
    }

    /** La pausa en curso, si el conductor tiene el recorrido en pausa. */
    public function openPause(): ?TourPause
    {
        return $this->pauses->first(fn (TourPause $pause) => $pause->isOpen());
    }

    public function isPaused(): bool
    {
        return $this->openPause() !== null;
    }

    /** Segundos en pausa (cerradas y, si hay una abierta, lo que lleva). */
    public function pausedSeconds(): int
    {
        return (int) $this->pauses->sum(fn (TourPause $pause) => $pause->seconds());
    }

    /** Segundos en movimiento: el tiempo del recorrido sin las pausas (hasta ahora si sigue en curso). */
    public function movingSeconds(): int
    {
        $total = ($this->finished_at ?? now())->getTimestamp() - $this->started_at->getTimestamp();

        return max(0, $total - $this->pausedSeconds());
    }

    public const STATE_RUNNING = 'running';
    public const STATE_PAUSED = 'paused';
    public const STATE_FINISHED = 'finished';

    /** Cómo está el recorrido ahora: en marcha, en pausa o finalizado. */
    public function state(): string
    {
        return match (true) {
            $this->isFinished() => self::STATE_FINISHED,
            $this->isPaused() => self::STATE_PAUSED,
            default => self::STATE_RUNNING,
        };
    }

    /** Los que se iniciaron y todavía no se finalizaron. */
    public function scopeInProgress(Builder $query): Builder
    {
        return $query->whereNull('finished_at');
    }

    public function scopeFinished(Builder $query): Builder
    {
        return $query->whereNotNull('finished_at');
    }

    public function isFinished(): bool
    {
        return $this->finished_at !== null;
    }

    /** Segundos entre el inicio y el final; null mientras sigue en curso. */
    public function durationSeconds(): ?int
    {
        return $this->finished_at ? max(0, $this->finished_at->getTimestamp() - $this->started_at->getTimestamp()) : null;
    }
}
