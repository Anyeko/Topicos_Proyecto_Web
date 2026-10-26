<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un movimiento del historial de una programación: creada, modificada o finalizada. Una «modificada» agrupa los cambios que
 * se registraron juntos; cada uno lleva su tipo (turno, vehículo, conductor o ayudante), el valor anterior, el nuevo y el motivo.
 */
class ProgrammingChange extends Model
{
    public const CREATED = 'creada';
    public const UPDATED = 'modificada';
    public const FINISHED = 'finalizada';

    public const ACTIONS = [
        self::CREATED => 'Programación creada',
        self::UPDATED => 'Programación modificada',
        self::FINISHED => 'Programación finalizada',
    ];

    /** De dónde vino el movimiento. */
    public const INDIVIDUAL = 'individual';
    public const MASS = 'masiva';

    public const ORIGINS = [
        self::INDIVIDUAL => 'Individual',
        self::MASS => 'Masiva',
    ];

    /** Tipos de cambio de una modificación. */
    public const TYPE_SCHEDULE = 'schedule';
    public const TYPE_VEHICLE = 'vehicle';
    public const TYPE_DRIVER = 'driver';
    public const TYPE_ASSISTANT = 'assistant';

    public const TYPES = [
        self::TYPE_SCHEDULE => 'Turno',
        self::TYPE_VEHICLE => 'Vehículo',
        self::TYPE_DRIVER => 'Conductor',
        self::TYPE_ASSISTANT => 'Ayudante',
    ];

    protected $table = 'programmingchanges';

    protected $fillable = ['programming_id', 'user_id', 'action', 'origin', 'changes'];

    /**
     * «changes» es una lista de {label, from, to}; en una modificación cada elemento trae además {type, reason, description}.
     *
     * @var array<string, string>
     */
    protected $casts = ['changes' => 'array'];

    public function programming(): BelongsTo
    {
        return $this->belongsTo(Programming::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getActionLabelAttribute(): string
    {
        return self::ACTIONS[$this->action] ?? $this->action;
    }

    public function getOriginLabelAttribute(): string
    {
        return self::ORIGINS[$this->origin] ?? $this->origin;
    }
}
