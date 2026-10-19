<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Solicitud de vacaciones. Nace pendiente; al aprobarla se descuentan sus días del año (máximo 30 por año)
 * y la persona deja de estar disponible para la programación en esas fechas.
 */
class Vacation extends Model
{
    public const PENDING = 'pendiente';
    public const APPROVED = 'aprobada';
    public const REJECTED = 'rechazada';

    public const STATUSES = [
        self::PENDING => 'Pendiente',
        self::APPROVED => 'Aprobada',
        self::REJECTED => 'Rechazada',
    ];

    /** Días de vacaciones que tiene derecho a tomar cada persona por año. */
    public const YEARLY_DAYS = 30;

    protected $fillable = ['user_id', 'start_date', 'end_date', 'days', 'status', 'notes'];

    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'days' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', self::APPROVED);
    }

    /** Pendientes y aprobadas: las que ocupan fechas (las rechazadas no cuentan). */
    public function scopeBlocking(Builder $query): Builder
    {
        return $query->whereIn('status', [self::PENDING, self::APPROVED]);
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** "del 16/10/2026 al 31/10/2026" */
    public function getPeriodLabelAttribute(): string
    {
        return 'del ' . $this->start_date->format('d/m/Y') . ' al ' . $this->end_date->format('d/m/Y');
    }

    /** Último día de las vacaciones: el inicio cuenta como día 1 (15 días desde el 13/04 terminan el 27/04). */
    public static function endDateFor(CarbonInterface $start, int $days): CarbonInterface
    {
        return $start->copy()->startOfDay()->addDays($days - 1);
    }

    /** Días ya aprobados de la persona en el año (el año de una solicitud es el de su fecha de inicio). */
    public static function daysTaken(int $userId, int $year): int
    {
        return (int) static::query()->approved()->where('user_id', $userId)->whereYear('start_date', $year)->sum('days');
    }

    /** Días que le quedan en el año: 30 menos los aprobados. */
    public static function daysAvailable(int $userId, int $year): int
    {
        return max(0, self::YEARLY_DAYS - self::daysTaken($userId, $year));
    }

    /** Solicitudes pendientes o aprobadas de la persona que se cruzan con el rango (la que se edita no cuenta). */
    public static function overlapping(int $userId, CarbonInterface $start, CarbonInterface $end, ?int $ignoreId = null): Collection
    {
        return static::query()->blocking()
            ->where('user_id', $userId)
            ->whereDate('start_date', '<=', $end->toDateString())
            ->whereDate('end_date', '>=', $start->toDateString())
            ->when($ignoreId, fn (Builder $q) => $q->whereKeyNot($ignoreId))
            ->orderBy('start_date')
            ->get();
    }

    /** Contrato nombrado o permanente vigente en la fecha: es lo que da derecho a vacaciones. */
    public static function entitlingContract(int $userId, CarbonInterface|string $date): ?Contract
    {
        return Contract::query()->activeOn($date)
            ->where('user_id', $userId)
            ->whereIn('type', Contract::VACATION_TYPES)
            ->latest('start_date')
            ->first();
    }
}
