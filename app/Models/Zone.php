<?php

namespace App\Models;

use App\Support\ZoneGeometry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Zona de recolección: un perímetro dibujado en el mapa (varias coordenadas) dentro de un distrito. */
class Zone extends Model
{
    /** Cuánto puede cubrir una zona nueva a otra (de la más pequeña) antes de considerarse «encima». */
    public const MAX_OVERLAP = 0.05;

    protected $fillable = ['name', 'department_id', 'province_id', 'district_id', 'description', 'avg_waste', 'status'];

    protected $casts = ['avg_waste' => 'float', 'status' => 'boolean'];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function coords(): HasMany
    {
        return $this->hasMany(ZoneCoord::class)->orderBy('position');
    }

    /**
     * Perímetro como lista de [latitud, longitud].
     *
     * @return array<int, array{0: float, 1: float}>
     */
    public function points(): array
    {
        return $this->coords->map(fn (ZoneCoord $c) => [(float) $c->latitude, (float) $c->longitude])->all();
    }

    public function areaKm2(): float
    {
        return ZoneGeometry::areaKm2($this->points());
    }

    /** Reemplaza el perímetro por los puntos indicados ([latitud, longitud] en orden). */
    public function syncPoints(array $points): void
    {
        $this->coords()->delete();

        $this->coords()->createMany(array_map(fn (array $p, int $i) => [
            'latitude' => $p[0],
            'longitude' => $p[1],
            'position' => $i + 1,
        ], $points, array_keys($points)));

        $this->unsetRelation('coords');
    }
}
