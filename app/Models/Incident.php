<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Algo que el conductor reporta desde la app durante un recorrido: qué fue, una nota opcional, dónde estaba y, si pudo, una foto.
 */
class Incident extends Model
{
    /** Tipos que ofrece la app, con el texto que se muestra. */
    public const TYPES = [
        'via_bloqueada' => 'Vía bloqueada',
        'falla_vehiculo' => 'Falla del vehículo',
        'residuos_acumulados' => 'Residuos acumulados',
        'accidente' => 'Accidente',
        'otro' => 'Otro',
    ];

    protected $fillable = ['tour_id', 'type', 'note', 'latitude', 'longitude', 'photo_path', 'client_uuid', 'reported_at'];

    protected $casts = ['latitude' => 'float', 'longitude' => 'float', 'reported_at' => 'datetime'];

    public function tour(): BelongsTo
    {
        return $this->belongsTo(Tour::class);
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function hasPhoto(): bool
    {
        return $this->photo_path !== null && $this->photo_path !== '';
    }

    public function hasLocation(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }
}
