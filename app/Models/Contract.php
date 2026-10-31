<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Contrato del personal. No es una planilla: solo sirve para saber quién puede ser
 * asignado en la programación (conductor o ayudante) en una fecha dada.
 *
 * Permanente y nombrado son indefinidos (solo fecha de inicio); el temporal tiene inicio y fin.
 */
class Contract extends Model
{
    public const PERMANENT = 'permanente';
    public const APPOINTED = 'nombrado';
    public const TEMPORARY = 'temporal';

    public const TYPES = [
        self::PERMANENT => 'Permanente',
        self::APPOINTED => 'Nombrado',
        self::TEMPORARY => 'Temporal',
    ];

    /** Tipos de contrato con derecho a vacaciones (el temporal no tiene). */
    public const VACATION_TYPES = [self::PERMANENT, self::APPOINTED];

    /** Duración máxima (en días, inclusive) de un contrato temporal. */
    public const TEMPORARY_MAX_DAYS = 75;

    /** Meses que deben pasar entre el fin de un contrato temporal y el inicio del siguiente. */
    public const TEMPORARY_REST_MONTHS = 2;

    protected $fillable = ['user_id', 'type', 'start_date', 'end_date', 'salary', 'is_active'];

    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'salary' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Contratos activos que cubren la fecha indicada. */
    public function scopeActiveOn(Builder $query, CarbonInterface|string $date): Builder
    {
        $date = $date instanceof CarbonInterface ? $date->toDateString() : $date;

        return $query->where('is_active', true)
            ->whereDate('start_date', '<=', $date)
            ->where(fn (Builder $q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $date));
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    /** "desde 01/10/2026" (indefinido) o "del 01/10/2026 al 31/10/2026" (temporal). */
    public function getPeriodLabelAttribute(): string
    {
        return $this->end_date
            ? 'del ' . $this->start_date->format('d/m/Y') . ' al ' . $this->end_date->format('d/m/Y')
            : 'desde el ' . $this->start_date->format('d/m/Y');
    }

    /** Situación del contrato en una fecha: inactive, upcoming, current o expired. */
    public function phase(?CarbonInterface $on = null): string
    {
        $on = ($on ?? now())->copy()->startOfDay();

        return match (true) {
            ! $this->is_active => 'inactive',
            $this->start_date->gt($on) => 'upcoming',
            $this->end_date && $this->end_date->lt($on) => 'expired',
            default => 'current',
        };
    }

    /**
     * Motivo por el que NO se puede registrar (o activar) un contrato con esas fechas, o null si es válido.
     * Primero se revisa el inicio y, solo si está bien, el fin (ver {@see self::startConflictFor()}).
     */
    public static function conflictFor(
        int $userId,
        string $type,
        CarbonInterface $start,
        ?CarbonInterface $end,
        ?int $ignoreId = null,
    ): ?string {
        return static::startConflictFor($userId, $type, $start, $ignoreId)
            ?? static::endConflictFor($userId, $type, $start, $end, $ignoreId);
    }

    /**
     * Conflictos que dependen SOLO de la fecha de inicio (y del tipo): ninguna fecha de fin los arregla, por eso
     * son lo primero que el usuario debe corregir. Se aplican aunque el contrato que se registra quede inactivo, y se
     * comparan con los demás contratos activos de la persona (los inactivos son historial y no cuentan):
     *  - el inicio no puede caer dentro de otro contrato (no hay dos contratos activos a la vez);
     *  - un permanente o nombrado no tiene fin, así que tampoco puede haber otro contrato que empiece después;
     *  - entre dos temporales deben pasar al menos {@see self::TEMPORARY_REST_MONTHS} meses.
     */
    public static function startConflictFor(int $userId, string $type, CarbonInterface $start, ?int $ignoreId = null): ?string
    {
        foreach (static::activeOf($userId, $ignoreId) as $other) {
            if ($start->gte($other->start_date) && (! $other->end_date || $start->lte($other->end_date))) {
                return 'La fecha de inicio cae dentro de un contrato ' . mb_strtolower($other->type_label)
                    . ' activo de la persona (' . $other->period_label . '). Los contratos de una persona no pueden cruzarse.';
            }

            if ($type !== self::TEMPORARY) {
                if ($other->start_date->gt($start)) {
                    return 'La persona ya tiene un contrato ' . mb_strtolower($other->type_label) . ' activo ' . $other->period_label
                        . '. Un contrato ' . mb_strtolower(self::TYPES[$type] ?? $type) . ' no tiene fecha de fin y se cruzaría con él.';
                }

                continue;
            }

            if ($other->type === self::TEMPORARY && $other->end_date->lt($start)) {
                $from = $other->end_date->copy()->addMonthsNoOverflow(self::TEMPORARY_REST_MONTHS);

                if ($start->lt($from)) {
                    return 'Entre dos contratos temporales deben pasar al menos ' . self::TEMPORARY_REST_MONTHS
                        . ' meses. El anterior terminó el ' . $other->end_date->format('d/m/Y')
                        . '; puede volver a contratarse desde el ' . $from->format('d/m/Y') . '.';
                }
            }
        }

        return null;
    }

    /**
     * Conflictos que dependen de la fecha de fin de un contrato temporal (se revisan cuando el inicio ya es válido):
     * no cruzarse con un contrato que empieza después ni terminar a menos de 2 meses de que empiece otro temporal.
     */
    public static function endConflictFor(
        int $userId,
        string $type,
        CarbonInterface $start,
        ?CarbonInterface $end,
        ?int $ignoreId = null,
    ): ?string {
        if ($type !== self::TEMPORARY || ! $end) {
            return null;
        }

        foreach (static::activeOf($userId, $ignoreId) as $other) {
            if (! $other->start_date->gt($start)) {
                continue; // los que empiezan antes ya se revisaron con el inicio
            }

            if ($end->gte($other->start_date)) {
                return 'La fecha de fin se cruza con un contrato ' . mb_strtolower($other->type_label) . ' activo de la persona ('
                    . $other->period_label . '). Debe terminar antes del ' . $other->start_date->copy()->subDay()->format('d/m/Y') . '.';
            }

            $until = $end->copy()->addMonthsNoOverflow(self::TEMPORARY_REST_MONTHS);

            if ($other->type === self::TEMPORARY && $other->start_date->lt($until)) {
                return 'Entre dos contratos temporales deben pasar al menos ' . self::TEMPORARY_REST_MONTHS
                    . ' meses. Ya existe uno temporal que inicia el ' . $other->start_date->format('d/m/Y')
                    . '; este debe terminar antes del ' . $other->start_date->copy()
                        ->subMonthsNoOverflow(self::TEMPORARY_REST_MONTHS)->format('d/m/Y') . '.';
            }
        }

        return null;
    }

    /** Los otros contratos activos de la persona (el que se está editando no cuenta contra sí mismo). */
    private static function activeOf(int $userId, ?int $ignoreId): Collection
    {
        return static::query()
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->when($ignoreId, fn (Builder $q) => $q->whereKeyNot($ignoreId))
            ->get();
    }
}
