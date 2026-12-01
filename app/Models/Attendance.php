<?php

namespace App\Models;

use Carbon\Carbon;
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

    /**
     * Ventana de tolerancia: la asistencia de un turno vale desde estos minutos antes de su hora de inicio. Una marcación
     * más temprana no cuenta como presente para ese turno (sigue registrada, solo que es de otro momento del día).
     */
    public const EARLY_MINUTES = 30;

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
     * Cómo está cada persona ese día según sus marcaciones presentes: «in» si la última fue una entrada (está trabajando),
     * «out» si fue una salida (ya se fue) y «none» si no marcó. Las ausencias no cuentan. De aquí sale lo que muestra el
     * dashboard (quien marcó su salida deja de estar presente). «time» es la hora de su última marcación y «since» la de su
     * primera entrada del día.
     *
     * Con un turno, solo valen las marcaciones desde {@see self::EARLY_MINUTES} minutos antes de que empiece (hasta el final
     * del día): quien marcó a las 13:00 no está presente para un turno de las 18:00. Sin turno cuenta todo el día.
     *
     * @param  array<int, int>  $userIds
     * @return array<int, array{state: string, time: string|null, since: string|null}> indexado por persona
     */
    public static function presenceOn(CarbonInterface|string $date, array $userIds, ?Schedule $schedule = null): array
    {
        $day = Carbon::parse($date instanceof CarbonInterface ? $date->toDateString() : $date)->startOfDay();
        $result = array_fill_keys(array_unique($userIds), ['state' => 'none', 'time' => null, 'since' => null]);

        if ($result === []) {
            return [];
        }

        $from = $schedule ? $schedule->attendanceOpensAt($day) : $day->copy();

        $marks = static::query()->present()
            ->whereBetween('marked_at', [$from, $day->copy()->endOfDay()])->whereIn('user_id', array_keys($result))
            ->orderBy('marked_at')->orderBy('id')
            ->get(['user_id', 'type', 'marked_at'])
            ->groupBy('user_id');

        foreach ($marks as $userId => $list) {
            $last = $list->last();

            $result[$userId] = [
                'state' => $last->type === self::OUT ? 'out' : 'in',
                'time' => $last->marked_at->format('H:i'),
                'since' => ($list->firstWhere('type', self::IN) ?? $list->first())->marked_at->format('H:i'),
            ];
        }

        return $result;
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
            && abs($previous->marked_at->diffInMinutes($at)) <= self::MAX_SHIFT_HOURS * 60
            && ! static::turnOpenedBetween($previous->user_id, $previous->marked_at, $at);
    }

    /**
     * ¿Se abrió, después de una entrada y antes de esta marcación, la ventana de asistencia de una programación de la persona?
     * Entonces esta marcación es su llegada a ese turno (una entrada nueva) y no la salida de la entrada anterior: así, quien
     * marcó a las 13:11 por error y vuelve a marcar a las 17:50 para su turno de las 18:00 no queda con una «salida».
     */
    private static function turnOpenedBetween(int $userId, CarbonInterface $entry, CarbonInterface $at): bool
    {
        $programmings = Programming::query()->with('schedule')
            ->whereDate('date', '>=', $entry->toDateString())->whereDate('date', '<=', $at->toDateString())
            ->where(fn (Builder $query) => $query->where('driver_id', $userId)
                ->orWhereHas('assistants', fn (Builder $assistants) => $assistants->where('users.id', $userId)))
            ->get();

        return $programmings->contains(function (Programming $programming) use ($entry, $at) {
            $opens = $programming->schedule->attendanceOpensAt($programming->date);

            return $opens->gt($entry) && $opens->lte($at);
        });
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
