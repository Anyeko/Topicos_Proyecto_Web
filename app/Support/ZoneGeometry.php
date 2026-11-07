<?php

namespace App\Support;

/**
 * Cálculos sobre perímetros de zonas. Un polígono es una lista de puntos [latitud, longitud] en grados.
 * Las zonas son pequeñas (unos cuantos km), así que se trabaja en un plano local en metros: es más que
 * suficiente para el área y para detectar cruces.
 */
class ZoneGeometry
{
    private const EARTH_RADIUS = 6371008.8; // metros

    /** Puntos de la malla con que se estima cuánto se cruzan dos zonas (mayor = más preciso y más lento). */
    private const SAMPLES = 90;

    /**
     * Área en metros cuadrados.
     *
     * @param  array<int, array{0: float, 1: float}>  $points
     */
    public static function areaSquareMeters(array $points): float
    {
        if (count($points) < 3) {
            return 0.0;
        }

        $plane = self::toPlane($points);
        $sum = 0.0;

        foreach ($plane as $i => [$x1, $y1]) {
            [$x2, $y2] = $plane[($i + 1) % count($plane)];
            $sum += $x1 * $y2 - $x2 * $y1;
        }

        return abs($sum) / 2;
    }

    public static function areaKm2(array $points): float
    {
        return self::areaSquareMeters($points) / 1_000_000;
    }

    /** Un polígono válido no repite vértices seguidos ni tiene lados que se crucen entre sí (forma de «moño»). */
    public static function isSimple(array $points): bool
    {
        $plane = self::toPlane($points);
        $n = count($plane);

        for ($i = 0; $i < $n; $i++) {
            $a = $plane[$i];
            $b = $plane[($i + 1) % $n];

            if (abs($a[0] - $b[0]) < 0.01 && abs($a[1] - $b[1]) < 0.01) {
                return false; // vértices repetidos (menos de 1 cm)
            }

            // Se compara con los lados que no son vecinos.
            for ($j = $i + 2; $j < $n; $j++) {
                if ($i === 0 && $j === $n - 1) {
                    continue; // el primero y el último lado comparten el vértice de cierre
                }

                if (self::segmentsCross($a, $b, $plane[$j], $plane[($j + 1) % $n])) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Qué parte de la zona MÁS PEQUEÑA queda cubierta por la otra (0 a 1). Compartir un borde da ~0.
     * Se estima con una malla de puntos sobre la caja que ambas comparten: no hace falta intersectar polígonos.
     */
    public static function overlapRatio(array $a, array $b): float
    {
        $minLat = max(min(array_column($a, 0)), min(array_column($b, 0)));
        $maxLat = min(max(array_column($a, 0)), max(array_column($b, 0)));
        $minLng = max(min(array_column($a, 1)), min(array_column($b, 1)));
        $maxLng = min(max(array_column($a, 1)), max(array_column($b, 1)));

        if ($minLat >= $maxLat || $minLng >= $maxLng) {
            return 0.0; // las cajas ni se tocan
        }

        $both = 0;
        $total = 0;

        for ($i = 0; $i < self::SAMPLES; $i++) {
            for ($j = 0; $j < self::SAMPLES; $j++) {
                $point = [
                    $minLat + ($maxLat - $minLat) * ($i + 0.5) / self::SAMPLES,
                    $minLng + ($maxLng - $minLng) * ($j + 0.5) / self::SAMPLES,
                ];

                $total++;
                $both += (self::contains($a, $point) && self::contains($b, $point)) ? 1 : 0;
            }
        }

        $boxArea = self::areaOfBox($minLat, $maxLat, $minLng, $maxLng);
        $overlapArea = $boxArea * $both / max($total, 1);
        $smaller = min(self::areaSquareMeters($a), self::areaSquareMeters($b));

        return $smaller > 0 ? min(1.0, $overlapArea / $smaller) : 0.0;
    }

    /** ¿El punto [lat, lng] está dentro del polígono? (trazado de rayos) */
    public static function contains(array $polygon, array $point): bool
    {
        $inside = false;
        $n = count($polygon);

        for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
            [$yi, $xi] = $polygon[$i];
            [$yj, $xj] = $polygon[$j];

            if ((($yi > $point[0]) !== ($yj > $point[0]))
                && ($point[1] < ($xj - $xi) * ($point[0] - $yi) / (($yj - $yi) ?: 1e-12) + $xi)) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    /**
     * Distancia en metros del punto [lat, lng] al borde más cercano del polígono (el perímetro, sin importar si el punto está
     * dentro o fuera).
     *
     * @param  array<int, array{0: float, 1: float}>  $polygon
     * @param  array{0: float, 1: float}  $point
     */
    public static function distanceToEdgeMeters(array $polygon, array $point): float
    {
        if (count($polygon) < 2) {
            return INF;
        }

        $lat0 = deg2rad(array_sum(array_column($polygon, 0)) / count($polygon));
        $plane = array_map(fn (array $p) => self::project($p, $lat0), $polygon);
        $target = self::project($point, $lat0);
        $best = INF;

        foreach ($plane as $i => $a) {
            $best = min($best, self::distanceToSegment($target, $a, $plane[($i + 1) % count($plane)]));
        }

        return $best;
    }

    /**
     * ¿El punto está dentro de la zona o a lo sumo a $toleranceMeters de su borde? El perímetro se dibuja a mano y el GPS tiene su
     * error: sin esa holgura, un camión que va por el límite de la zona se marcaría fuera a cada rato.
     */
    public static function isWithin(array $polygon, array $point, float $toleranceMeters = 0.0): bool
    {
        return self::contains($polygon, $point) || self::distanceToEdgeMeters($polygon, $point) <= $toleranceMeters;
    }

    /** Convierte grados a metros alrededor de la latitud media: x hacia el este, y hacia el norte. */
    private static function toPlane(array $points): array
    {
        $lat0 = deg2rad(array_sum(array_column($points, 0)) / count($points));

        return array_map(fn (array $p) => [
            deg2rad($p[1]) * self::EARTH_RADIUS * cos($lat0),
            deg2rad($p[0]) * self::EARTH_RADIUS,
        ], $points);
    }

    /** @return array{0: float, 1: float} metros hacia el este y hacia el norte, con la misma latitud de referencia. */
    private static function project(array $p, float $lat0): array
    {
        return [deg2rad($p[1]) * self::EARTH_RADIUS * cos($lat0), deg2rad($p[0]) * self::EARTH_RADIUS];
    }

    /** Distancia de un punto al segmento AB (todo en metros, en el plano). */
    private static function distanceToSegment(array $p, array $a, array $b): float
    {
        $dx = $b[0] - $a[0];
        $dy = $b[1] - $a[1];
        $length2 = $dx * $dx + $dy * $dy;
        $t = $length2 > 0 ? max(0.0, min(1.0, (($p[0] - $a[0]) * $dx + ($p[1] - $a[1]) * $dy) / $length2)) : 0.0;

        return hypot($p[0] - ($a[0] + $t * $dx), $p[1] - ($a[1] + $t * $dy));
    }

    private static function areaOfBox(float $minLat, float $maxLat, float $minLng, float $maxLng): float
    {
        return self::areaSquareMeters([[$minLat, $minLng], [$minLat, $maxLng], [$maxLat, $maxLng], [$maxLat, $minLng]]);
    }

    /** ¿Los segmentos AB y CD se cruzan de verdad (no solo se tocan en un extremo)? */
    private static function segmentsCross(array $a, array $b, array $c, array $d): bool
    {
        $d1 = self::orientation($c, $d, $a);
        $d2 = self::orientation($c, $d, $b);
        $d3 = self::orientation($a, $b, $c);
        $d4 = self::orientation($a, $b, $d);

        return $d1 * $d2 < 0 && $d3 * $d4 < 0;
    }

    private static function orientation(array $p, array $q, array $r): float
    {
        return ($q[0] - $p[0]) * ($r[1] - $p[1]) - ($q[1] - $p[1]) * ($r[0] - $p[0]);
    }
}
