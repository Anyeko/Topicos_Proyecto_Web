<?php

namespace App\Support;

use App\Models\Tour;
use App\Models\TourPoint;

/**
 * Medidas de la ruta que registró la app durante un recorrido. El GPS a veces entrega una posición equivocada (la primera
 * lectura guardada de otro lugar, un salto aislado): un tramo que obligaría al camión a ir a más de {@see self::MAX_SPEED_MS}
 * no cuenta como distancia recorrida y, al finalizar, esos puntos sueltos se descartan para que el mapa no se estire hasta
 * ellos.
 */
class RouteMetrics
{
    private const EARTH_RADIUS_M = 6_371_000.0;

    /** Velocidad que un camión recolector no puede superar: 45 m/s (162 km/h). */
    public const MAX_SPEED_MS = 45.0;

    /** Hasta esta distancia un tramo nunca es un salto (el GPS «tiembla» unos metros aun parado). */
    public const JITTER_M = 100.0;

    /**
     * Lo mínimo que debe alejarse el vehículo del último punto guardado para que se registre otro (sin dato de precisión, es el umbral).
     * Con 0 solo se descartarían las coordenadas idénticas.
     */
    public const MIN_MOVE_M = 3.0;

    /**
     * El GPS de un teléfono parado «camina» varios metros alrededor de su posición real (el error típico en la calle es de 5 a 15 m) y
     * cada lectura cae a una distancia distinta de la anterior: con un umbral fijo de 3 m casi todas parecían movimiento. Por eso el
     * umbral crece con el error que la propia lectura declara («accuracy»): la distancia entre dos lecturas independientes con error
     * «a» pasa de {@see self::ACCURACY_FACTOR}·«a» en menos del 5 % de los casos, así que lo que quede por encima ya es movimiento.
     */
    public const ACCURACY_FACTOR = 2.5;

    /** Tope del umbral por precisión: con un error enorme igual hay que registrar que el camión avanza. */
    public const MAX_THRESHOLD_M = 30.0;

    /**
     * El teléfono mide la velocidad con el efecto Doppler del GPS, que es mucho más fiable que la posición: parado marca casi 0 aunque la
     * posición «tiemble». Una lectura que dice ir por debajo de esta velocidad (m/s, unos 1,8 km/h) no es movimiento...
     */
    public const STOP_SPEED_MS = 0.5;

    /** ...salvo que la posición esté a más de esta distancia del último punto guardado (un salto tan grande no es ruido). */
    public const STOP_MAX_JUMP_M = 50.0;

    /**
     * Deja solo los puntos en que el vehículo cambió de lugar de verdad. Cada uno se compara con el último que SÍ se conserva (no con el
     * anterior recibido), así que un avance lento acaba registrándose cuando suma el umbral ({@see self::threshold()}) y no se pierde.
     *
     * @param  array<int, array{latitude: float|int|string, longitude: float|int|string, recorded_at: string, accuracy?: float|int|string|null, speed?: float|int|string|null}>  $rows  filas listas para guardar
     * @param  object|null  $previous  el último punto ya guardado antes del primero del lote (con «latitude» y «longitude»), si lo hay
     * @return array<int, array{latitude: float|int|string, longitude: float|int|string, recorded_at: string}> en orden cronológico
     */
    public static function onlyMoved(array $rows, ?object $previous = null): array
    {
        // «recorded_at» va como «Y-m-d H:i:s.v»: ordenar el texto es ordenar el tiempo.
        usort($rows, fn (array $a, array $b) => strcmp($a['recorded_at'], $b['recorded_at']));

        $kept = [];
        $anchor = $previous !== null ? [(float) $previous->latitude, (float) $previous->longitude] : null;

        foreach ($rows as $row) {
            $here = [(float) $row['latitude'], (float) $row['longitude']];

            if ($anchor !== null && ! self::hasMoved(self::distance($anchor[0], $anchor[1], $here[0], $here[1]), $row)) {
                continue;
            }

            $kept[] = $row;
            $anchor = $here;
        }

        return $kept;
    }

    /** Cuánto debe alejarse un punto del último guardado para contar como movimiento, según el error que declara la lectura. */
    public static function threshold(array $row): float
    {
        $accuracy = isset($row['accuracy']) ? (float) $row['accuracy'] : 0.0;

        return max(self::MIN_MOVE_M, min($accuracy * self::ACCURACY_FACTOR, self::MAX_THRESHOLD_M));
    }

    /** ¿Esa distancia desde el último punto guardado es movimiento real y no el «temblor» del GPS? */
    public static function hasMoved(float $meters, array $row): bool
    {
        if ($meters <= self::threshold($row)) {
            return false;
        }

        $speed = $row['speed'] ?? null;

        return ! ($speed !== null && (float) $speed < self::STOP_SPEED_MS && $meters < self::STOP_MAX_JUMP_M);
    }

    /** Distancia en metros entre dos coordenadas (fórmula de haversine, la misma que usa la app). */
    public static function distance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * self::EARTH_RADIUS_M * asin(min(1.0, sqrt($a)));
    }

    /**
     * ¿Es imposible ir de un punto al otro en el tiempo que pasó entre los dos? Cada punto es [id, lat, lng, t] con «t» en
     * segundos (con decimales).
     *
     * @param  array{0: int, 1: float, 2: float, 3: float}  $a
     * @param  array{0: int, 1: float, 2: float, 3: float}  $b
     */
    public static function isJump(array $a, array $b): bool
    {
        $meters = self::distance($a[1], $a[2], $b[1], $b[2]);

        return $meters > self::JITTER_M && $meters / max($b[3] - $a[3], 0.001) > self::MAX_SPEED_MS;
    }

    /**
     * Ids de los puntos que son un salto aislado del GPS: llegan de un salto imposible y vuelven (o, si es el primero o el
     * último, el siguiente o el anterior sí encajan con el resto de la ruta).
     *
     * @param  array<int, array{0: int, 1: float, 2: float, 3: float}>  $points  en orden cronológico
     * @return array<int, int>
     */
    public static function glitchIds(array $points): array
    {
        $points = array_values($points);
        $last = count($points) - 1;
        $glitches = [];

        if ($last < 2) {
            return [];
        }

        // El primero: no encaja con el segundo, pero el segundo sí con el tercero.
        if (self::isJump($points[0], $points[1]) && ! self::isJump($points[1], $points[2])) {
            $glitches[] = $points[0][0];
        }

        // Los de en medio: el salto de ida y el de vuelta, y sin ese punto la ruta sigue siendo posible.
        for ($i = 1; $i < $last; $i++) {
            if (self::isJump($points[$i - 1], $points[$i]) && self::isJump($points[$i], $points[$i + 1]) && ! self::isJump($points[$i - 1], $points[$i + 1])) {
                $glitches[] = $points[$i][0];
            }
        }

        // El último.
        if (self::isJump($points[$last - 1], $points[$last]) && ! self::isJump($points[$last - 2], $points[$last - 1])) {
            $glitches[] = $points[$last][0];
        }

        return $glitches;
    }

    /**
     * Metros recorridos: suma de los tramos entre puntos consecutivos, en el orden en que se capturaron, sin contar los
     * tramos imposibles.
     */
    public static function distanceMeters(Tour $tour): int
    {
        $meters = 0.0;
        $previous = null;

        foreach (self::points($tour) as $point) {
            if ($previous !== null && ! self::isJump($previous, $point)) {
                $meters += self::distance($previous[1], $previous[2], $point[1], $point[2]);
            }

            $previous = $point;
        }

        return (int) round($meters);
    }

    /** Borra los puntos sueltos que son un salto del GPS y devuelve cuántos eran. */
    public static function removeGlitches(Tour $tour): int
    {
        $ids = self::glitchIds(iterator_to_array(self::points($tour), false));

        foreach (array_chunk($ids, 500) as $chunk) {
            TourPoint::whereIn('id', $chunk)->delete();
        }

        return count($ids);
    }

    /** Los puntos del recorrido en orden cronológico, de uno en uno para no cargar miles de modelos. */
    private static function points(Tour $tour): \Generator
    {
        $rows = $tour->points()->toBase()->select(['id', 'latitude', 'longitude', 'recorded_at'])->cursor();

        foreach ($rows as $row) {
            yield [(int) $row->id, (float) $row->latitude, (float) $row->longitude, (float) date_create($row->recorded_at)->format('U.u')];
        }
    }
}
