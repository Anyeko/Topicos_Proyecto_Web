<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

/**
 * Programación de un día: qué zona se recorre, en qué turno, con qué vehículo y con qué personal. Una programación
 * «por rango» crea una fila por cada día que corresponde. Nace «programado»; si se le cambia el turno, el vehículo o el
 * personal pasa a «reprogramado» y termina «finalizado».
 */
class Programming extends Model
{
    public const SCHEDULED = 'programado';
    public const RESCHEDULED = 'reprogramado';
    public const FINISHED = 'finalizado';

    public const STATUSES = [
        self::SCHEDULED => 'Programado',
        self::RESCHEDULED => 'Reprogramado',
        self::FINISHED => 'Finalizado',
    ];

    protected $fillable = ['date', 'staffgroup_id', 'zone_id', 'schedule_id', 'vehicle_id', 'driver_id', 'status', 'notes', 'finished_at'];

    protected $casts = ['date' => 'date:Y-m-d', 'finished_at' => 'datetime'];

    public function staffGroup(): BelongsTo
    {
        return $this->belongsTo(StaffGroup::class, 'staffgroup_id');
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function assistants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'programmingassistants', 'programming_id', 'user_id')
            ->withPivot('position')->orderByPivot('position');
    }

    /** El recorrido que el conductor hizo (o está haciendo) con la app móvil; no hay hasta que lo inicia. */
    public function tour(): HasOne
    {
        return $this->hasOne(Tour::class);
    }

    public function changes(): HasMany
    {
        // Del más reciente al más antiguo: por fecha y, si coinciden, por número (los cambios que salieron de separar un movimiento
        // antiguo conservan su fecha pero tienen números nuevos).
        return $this->hasMany(ProgrammingChange::class)->latest('created_at')->latest('id');
    }

    /** Las que todavía no se hicieron: programadas o reprogramadas. */
    public function scopeScheduled(Builder $query): Builder
    {
        return $query->whereIn('status', [self::SCHEDULED, self::RESCHEDULED]);
    }

    public function isFinished(): bool
    {
        return $this->status === self::FINISHED;
    }

    public function isRescheduled(): bool
    {
        return $this->status === self::RESCHEDULED;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** Reemplaza los ayudantes (la posición es el orden en que se indican). */
    public function syncAssistants(array $ids): void
    {
        $this->assistants()->sync(collect($ids)->values()->mapWithKeys(fn ($id, int $i) => [$id => ['position' => $i + 1]])->all());
        $this->unsetRelation('assistants');
    }

    /**
     * El personal que sale ese día: el conductor y luego los ayudantes.
     *
     * @return Collection<int, User>
     */
    public function crew(): Collection
    {
        return collect([$this->driver])->filter()->merge($this->assistants)->values();
    }

    /** Anota un movimiento en el historial de cambios (lo hace la persona que tiene la sesión abierta). */
    public function logChange(string $action, array $changes = [], string $origin = ProgrammingChange::INDIVIDUAL, ?int $batchId = null): ProgrammingChange
    {
        return $this->changes()->create([
            'user_id' => auth()->id(),
            'action' => $action,
            'origin' => $origin,
            // El tipo del cambio (turno, vehículo...) va aparte para poder filtrar la lista de cambios.
            'type' => count($changes) === 1 ? ($changes[0]['type'] ?? null) : null,
            'change_batch_id' => $batchId,
            'changes' => $changes === [] ? null : $changes,
        ]);
    }
}
