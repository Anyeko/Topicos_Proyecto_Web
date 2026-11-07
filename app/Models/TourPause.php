<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un alto en el recorrido (almuerzo, avería...): mientras dura, la app no registra la ruta y ese tiempo no cuenta como movimiento. */
class TourPause extends Model
{
    protected $table = 'tourpauses';

    /** Motivos que ofrece la app, con el texto que se muestra. */
    public const REASONS = [
        'almuerzo' => 'Almuerzo o descanso',
        'averia' => 'Avería del vehículo',
        'combustible' => 'Carga de combustible',
        'otro' => 'Otro motivo',
    ];

    protected $fillable = ['tour_id', 'reason', 'started_at', 'ended_at'];

    protected $casts = ['started_at' => 'datetime', 'ended_at' => 'datetime'];

    public function tour(): BelongsTo
    {
        return $this->belongsTo(Tour::class);
    }

    /** La que sigue en curso. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('ended_at');
    }

    public function isOpen(): bool
    {
        return $this->ended_at === null;
    }

    public function getReasonLabelAttribute(): string
    {
        return self::REASONS[$this->reason] ?? $this->reason;
    }

    /** Segundos que duró (hasta ahora si sigue abierta). */
    public function seconds(): int
    {
        return max(0, ($this->ended_at ?? now())->getTimestamp() - $this->started_at->getTimestamp());
    }
}
