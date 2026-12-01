<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** El identificador de Firebase de un teléfono con la app del vecino instalada: sirve para enviarle una notificación. */
class DeviceToken extends Model
{
    protected $fillable = ['citizen_id', 'token', 'platform'];

    public function citizen(): BelongsTo
    {
        return $this->belongsTo(Citizen::class);
    }
}
