<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Grupo de personal: plantilla para crear programaciones más rápido. Trae precargados el turno, la zona, el vehículo,
 * los días de la semana y, de forma opcional, el conductor y los ayudantes.
 */
class StaffGroup extends Model
{
    /** Días de la semana (ISO: 1 = lunes ... 7 = domingo). */
    public const DAYS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];

    public const DAYS_SHORT = [1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb', 7 => 'Dom'];

    protected $table = 'staffgroups';

    protected $fillable = ['name', 'schedule_id', 'zone_id', 'vehicle_id', 'days', 'driver_id', 'status'];

    protected $casts = ['days' => 'array', 'status' => 'boolean'];

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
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
        return $this->belongsToMany(User::class, 'staffgroupassistants', 'staffgroup_id', 'user_id')
            ->withPivot('position')->orderByPivot('position');
    }

    public function programmings(): HasMany
    {
        return $this->hasMany(Programming::class, 'staffgroup_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', true);
    }

    /** Reemplaza los ayudantes (la posición es el orden en que se indican). */
    public function syncAssistants(array $ids): void
    {
        $this->assistants()->sync(collect($ids)->values()->mapWithKeys(fn ($id, int $i) => [$id => ['position' => $i + 1]])->all());
        $this->unsetRelation('assistants');
    }

    /** «Lun, Mié, Vie» */
    public function getDaysLabelAttribute(): string
    {
        return self::daysLabel($this->days ?? []);
    }

    /** «Lunes, Miércoles, Viernes» */
    public function getDaysFullLabelAttribute(): string
    {
        return collect($this->days ?? [])->sort()->map(fn ($day) => self::DAYS[$day] ?? $day)->implode(', ');
    }

    /** @param  array<int, int>  $days */
    public static function daysLabel(array $days): string
    {
        return collect($days)->sort()->map(fn ($day) => self::DAYS_SHORT[$day] ?? $day)->implode(', ');
    }

    /**
     * Otros grupos activos del mismo turno que comparten al menos un día: dos de ellos para una misma zona se cruzarían
     * al programar (y una persona o un vehículo no puede estar en dos a la vez).
     *
     * @param  array<int, int>  $days
     * @return Collection<int, StaffGroup>
     */
    public static function competing(array $days, int $scheduleId, ?int $ignoreId = null): Collection
    {
        return static::query()->active()->with(['assistants', 'schedule'])
            ->where('schedule_id', $scheduleId)
            ->when($ignoreId, fn (Builder $q) => $q->whereKeyNot($ignoreId))
            ->get()
            ->filter(fn (StaffGroup $group) => array_intersect($group->days ?? [], $days) !== [])
            ->values();
    }
}
