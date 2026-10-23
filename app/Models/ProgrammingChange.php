<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un movimiento del historial de una programación: creada, modificada o finalizada. */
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

    protected $table = 'programmingchanges';

    protected $fillable = ['programming_id', 'user_id', 'action', 'changes'];

    /** @var array<string, string> «changes» es una lista de {label, from, to}. */
    protected $casts = ['changes' => 'array'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getActionLabelAttribute(): string
    {
        return self::ACTIONS[$this->action] ?? $this->action;
    }
}
