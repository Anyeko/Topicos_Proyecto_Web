<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Periodo de vacaciones del personal nombrado o con contrato permanente. Incide en la programación. */
class Vacation extends Model
{
    /** Máximo de días de vacaciones por año. */
    public const MAX_DAYS_PER_YEAR = 30;

    protected $fillable = ['user_id', 'year', 'start_date', 'end_date', 'days', 'notes'];

    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Vacaciones que cubren la fecha indicada. */
    public function scopeOn(Builder $query, CarbonInterface|string $date): Builder
    {
        $date = $date instanceof CarbonInterface ? $date->toDateString() : $date;

        return $query->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date);
    }

    /** Días ya programados por el personal en un año. */
    public static function scheduledDays(int $userId, int $year, ?int $exceptId = null): int
    {
        return (int) static::where('user_id', $userId)
            ->where('year', $year)
            ->when($exceptId, fn (Builder $q) => $q->whereKeyNot($exceptId))
            ->sum('days');
    }
}
