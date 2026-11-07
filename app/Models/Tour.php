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
