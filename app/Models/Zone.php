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

    protected $fillable = ['name', 'department_id', 'province_id', 'district_id', 'description', 'avg_waste', 'area_km2', 'status'];

    protected $casts = ['avg_waste' => 'float', 'area_km2' => 'float', 'status' => 'boolean'];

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

    /** Los vecinos que se registraron en la app diciendo que viven en esta zona. */
    public function citizens(): HasMany
    {
        return $this->hasMany(Citizen::class);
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

    /** Área calculada a partir de las coordenadas (km²). */
    public function areaKm2(): float
    {
        return self::calculatedAreaKm2($this->points());
    }

    /**
     * Área de un perímetro, redondeada como se guarda (km², 4 decimales). El formulario calcula lo mismo en JavaScript
     * mientras se dibuja; si el usuario no escribe otro valor, el servidor usa este.
     *
     * @param  array<int, array{0: float|int|string, 1: float|int|string}>  $points
     */
    public static function calculatedAreaKm2(array $points): float
    {
        return round(ZoneGeometry::areaKm2(array_map(fn (array $p) => [(float) $p[0], (float) $p[1]], $points)), 4);
    }

    /** Área que se muestra: la guardada (puede haberla ajustado el usuario) o, si falta, la calculada. */
    public function displayAreaKm2(): float
    {
        return $this->area_km2 ?? $this->areaKm2();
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
