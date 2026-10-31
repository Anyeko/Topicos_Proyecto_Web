<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un movimiento del historial de una programación: creada, modificada, finalizada o un cambio revertido. Una «modificada» es UN
 * cambio (de turno, vehículo, conductor o ayudante) con su valor anterior, el nuevo y el motivo; es lo que lista el módulo
 * «Cambios», donde se ve en detalle y se puede eliminar (lo que revierte la programación a su valor anterior).
 */
class ProgrammingChange extends Model
{
    public const CREATED = 'creada';
    public const UPDATED = 'modificada';
    public const FINISHED = 'finalizada';
    public const REVERTED = 'revertida';

    public const ACTIONS = [
        self::CREATED => 'Programación creada',
        self::UPDATED => 'Programación modificada',
        self::FINISHED => 'Programación finalizada',
        self::REVERTED => 'Cambio revertido',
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

    protected $fillable = ['programming_id', 'user_id', 'action', 'origin', 'type', 'change_batch_id', 'changes'];

    /**
     * «changes» es una lista de {label, from, to}; en una modificación es un solo elemento con además {type, from_id, to_id,
     * reason_id, reason, description} (los ids permiten revertirla).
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

    /** El cambio masivo del que viene, si viene de uno. */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ChangeBatch::class, 'change_batch_id');
    }

    /** El cambio en sí (turno, vehículo, conductor o ayudante), con su valor anterior y el nuevo. */
    public function getItemAttribute(): array
    {
        // «$this->changes» sería la propiedad interna de Eloquent (los atributos modificados al guardar), no la columna.
        return $this->getAttribute('changes')[0] ?? [];
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? ($this->item['label'] ?? '—');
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
