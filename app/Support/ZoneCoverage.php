<?php

namespace App\Support;

use App\Models\Tour;
use App\Models\TourPoint;

/**
 * Cuánto de un recorrido se hizo dentro de la zona asignada. Un punto cuenta como «dentro» si está en la zona o a lo sumo a
 * {@see self::TOLERANCE_M} de su borde (el perímetro se dibuja a mano y el GPS tiene su error); la app usa la misma holgura para
 * avisar al conductor que salió de la zona.
 */
class ZoneCoverage
{
    /** Holgura en metros alrededor del borde de la zona. */
    public const TOLERANCE_M = 50.0;

    /**
     * Qué puntos están fuera de la zona: id del punto => true. Con una zona sin dibujar no se puede saber: lista vacía.
     *
     * @param  array<int, array{0: float, 1: float}>  $polygon
     * @param  iterable<TourPoint|object{id: int, latitude: float, longitude: float}>  $points
     * @return array<int, bool>
     */
    public static function outsideIds(array $polygon, iterable $points): array
    {
        if (count($polygon) < 3) {
            return [];
        }

        $outside = [];

        foreach ($points as $point) {
            if (! ZoneGeometry::isWithin($polygon, [(float) $point->latitude, (float) $point->longitude], self::TOLERANCE_M)) {
                $outside[(int) $point->id] = true;
            }
        }

        return $outside;
    }

    /**
     * Porcentaje (0 a 100) de los puntos del recorrido que están dentro de la zona; null si la zona no está dibujada o todavía no
     * hay puntos.
     */
    public static function percent(Tour $tour): ?int
    {
        $polygon = $tour->programming->zone->points();

        if (count($polygon) < 3) {
            return null;
        }

        $points = $tour->points()->toBase()->select(['id', 'latitude', 'longitude'])->get();

        if ($points->isEmpty()) {
            return null;
        }

        $outside = count(self::outsideIds($polygon, $points));

        return (int) round(100 * ($points->count() - $outside) / $points->count());
    }
}
