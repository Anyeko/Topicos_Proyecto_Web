<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Motivo de cambio predefinido («Imprevistos», «Inasistencia del personal»…). Al modificar una programación cada cambio lleva
 * un motivo: uno de esta lista y/o un texto libre. El historial guarda el nombre tal como era en ese momento.
 */
class ChangeReason extends Model
{
    protected $table = 'changereasons';

    protected $fillable = ['name', 'description', 'status'];

    protected $casts = ['status' => 'boolean'];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', true);
    }
}
