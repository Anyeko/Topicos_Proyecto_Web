<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un cambio masivo: un mismo cambio (de turno, vehículo, conductor o ayudante) aplicado de una vez a las programaciones de un
 * rango de fechas y, si se eligieron, de ciertas zonas. Guarda lo que se pidió; el cambio de cada programación afectada es un
 * {@see ProgrammingChange} que apunta a este lote.
 */
class ChangeBatch extends Model
{
    protected $table = 'changebatches';

    protected $fillable = ['user_id', 'type', 'date_from', 'date_to', 'zones', 'old_label', 'new_label', 'reason', 'description', 'affected', 'skipped'];

    protected $casts = ['date_from' => 'date:Y-m-d', 'date_to' => 'date:Y-m-d', 'zones' => 'array'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function changes(): HasMany
    {
        return $this->hasMany(ProgrammingChange::class, 'change_batch_id');
    }

    public function getTypeLabelAttribute(): string
    {
        return ProgrammingChange::TYPES[$this->type] ?? $this->type;
    }

    /** «Zona Norte, Zona Sur» o «Todas las zonas». */
    public function getZonesLabelAttribute(): string
    {
        return $this->zones ? implode(', ', $this->zones) : 'Todas las zonas';
    }
}
