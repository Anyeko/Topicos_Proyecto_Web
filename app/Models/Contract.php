<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Contrato del personal: nombrado, permanente o eventual. Incide en la programación. */
class Contract extends Model
{
    public const APPOINTED = 'nombrado';
    public const PERMANENT = 'permanente';
    public const TEMPORARY = 'eventual';

    public const TYPES = [
        self::APPOINTED => 'Nombrado',
        self::PERMANENT => 'Contrato permanente',
        self::TEMPORARY => 'Contrato eventual',
    ];

    /** Tipos con derecho a vacaciones. */
    public const VACATION_TYPES = [self::APPOINTED, self::PERMANENT];

    /** Duración máxima (en días, inclusive) de un contrato eventual. */
    public const TEMPORARY_MAX_DAYS = 75;

    protected $fillable = ['user_id', 'type', 'start_date', 'end_date', 'notes'];

    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Contratos vigentes en la fecha indicada. */
    public function scopeActiveOn(Builder $query, CarbonInterface|string $date): Builder
    {
        $date = $date instanceof CarbonInterface ? $date->toDateString() : $date;

        return $query->whereDate('start_date', '<=', $date)
            ->where(fn (Builder $q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $date));
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    /** Por iniciar, Vigente o Vencido según la fecha de hoy. */
    public function getStatusAttribute(): string
    {
        $today = now()->startOfDay();

        if ($this->start_date->gt($today)) {
            return 'Por iniciar';
        }

        return $this->end_date && $this->end_date->lt($today) ? 'Vencido' : 'Vigente';
    }

    /** Días del contrato (inclusive); nulo si es indefinido. */
    public function getDurationDaysAttribute(): ?int
    {
        return $this->end_date ? (int) $this->start_date->diffInDays($this->end_date) + 1 : null;
    }
}
