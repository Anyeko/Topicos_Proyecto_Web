<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Marcación de asistencia de una persona. La programación usará estos registros para
 * saber si el personal asignado ya asistió y puede iniciar el recorrido.
 */
class Attendance extends Model
{
    public const IN = 'entrada';
    public const OUT = 'salida';

    public const PRESENT = 'presente';
    public const ABSENT = 'ausente';

    public const SOURCE_ADMIN = 'admin';
    public const SOURCE_MARK = 'marcacion';

    /**
     * Una entrada sin salida de hace más horas que esto se considera olvidada: la siguiente
     * marcación vuelve a ser entrada (cubre los turnos que cruzan la medianoche).
     */
    public const MAX_SHIFT_HOURS = 16;

    protected $fillable = ['user_id', 'schedule_id', 'marked_at', 'type', 'status', 'notes', 'source'];

    protected $casts = ['marked_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    public function scopePresent(Builder $query): Builder
    {
        return $query->where('status', self::PRESENT);
    }

    /**
     * Tipo que le corresponde a una marcación según el orden de las marcaciones de la persona:
     * si antes hay una entrada abierta es la salida; en cualquier otro caso es una entrada.
     * Así se va alternando (entrada, salida, entrada, salida...) aunque se marque varias veces al día.
     */
    public static function resolveType(int $userId, CarbonInterface $at, ?int $ignoreId = null): string
    {
        return static::followsOpenEntry(static::previousMark($userId, $at, $ignoreId), $at) ? self::OUT : self::IN;
    }

    /** Última marcación presente de la persona anterior a un instante. */
    public static function previousMark(int $userId, CarbonInterface $at, ?int $ignoreId = null): ?self
    {
        return static::query()->present()
            ->where('user_id', $userId)
            ->where('marked_at', '<', $at)
            ->when($ignoreId, fn (Builder $q) => $q->whereKeyNot($ignoreId))
            ->orderByDesc('marked_at')->orderByDesc('id')
            ->first();
    }

    /**
     * Vuelve a calcular el tipo de las marcaciones presentes de la persona desde cierta fecha.
     * Se usa al registrar con fecha pasada, editar o eliminar, para que siempre se alternen bien.
     */
    public static function resequence(int $userId, CarbonInterface $from): void
    {
        $start = $from->copy()->subHours(self::MAX_SHIFT_HOURS);

        $previous = static::query()->present()
            ->where('user_id', $userId)
            ->where('marked_at', '<', $start)
            ->orderByDesc('marked_at')->orderByDesc('id')
            ->first();

        $marks = static::query()->present()
            ->where('user_id', $userId)
            ->where('marked_at', '>=', $start)
            ->orderBy('marked_at')->orderBy('id')
            ->get();

        foreach ($marks as $mark) {
            $type = static::followsOpenEntry($previous, $mark->marked_at) ? self::OUT : self::IN;

            if ($mark->type !== $type) {
                // Directo a la tabla: corregir el tipo no cuenta como una modificación del registro.
                DB::table($mark->getTable())->where('id', $mark->id)->update(['type' => $type]);
                $mark->type = $type;
            }

            $previous = $mark;
        }
    }

    private static function followsOpenEntry(?self $previous, CarbonInterface $at): bool
    {
        return $previous
            && $previous->type === self::IN
            && abs($previous->marked_at->diffInMinutes($at)) <= self::MAX_SHIFT_HOURS * 60;
    }

    public function getTypeLabelAttribute(): ?string
    {
        return match ($this->type) {
            self::IN => 'Entrada',
            self::OUT => 'Salida',
            default => null,
        };
    }
}
