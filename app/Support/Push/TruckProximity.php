<?php

namespace App\Support\Push;

use App\Models\Tour;
use App\Models\TruckAlert;
use App\Support\RouteMetrics;

/**
 * «Avísame cuando el camión se acerque». Con cada lote de puntos que envía el conductor se mide, en línea recta, la distancia del
 * camión a la casa de cada vecino de la zona que pidió el aviso, y se le avisa UNA vez cuando el camión:
 *
 * 1. está a la distancia que eligió o menos, y
 * 2. se está ACERCANDO: hoy está más cerca de su casa que en el punto anterior. Si pasa por una calle paralela y se aleja, o termina de
 *    pasar, no avisa.
 *
 * No considera las calles, solo la distancia en línea recta. La casa se guarda redondeada a unos 100 m, por eso la distancia más corta
 * que se puede pedir es de 200 m ({@see TruckAlert::RADIUS_OPTIONS}).
 */
class TruckProximity
{
    /** Cuánto más cerca debe estar que en el punto anterior para contar como «se acerca» (el GPS tiembla unos metros). */
    public const APPROACH_MIN_DELTA_M = 5;

    /**
     * Solo se miden los avisos de casas dentro de este cuadro alrededor del camión (grados: 0,015 son unos 1,6 km, más que el mayor
     * aviso posible). Así cada lote de puntos no recorre a todos los vecinos de la zona. Un aviso fuera del cuadro no necesita
     * actualizar su distancia: cuando el camión entra, su primer punto queda muy lejos del límite y todavía no avisa.
     */
    private const BOX_DEGREES = 0.015;

    /** Revisa los avisos DESPUÉS de responder al conductor (con el último punto que se guardó del lote). */
    public static function watch(Tour $tour, float $latitude, float $longitude): void
    {
        PushNotifier::later(fn () => self::check($tour, $latitude, $longitude));
    }

    /**
     * Mide los avisos de hoy de la zona del recorrido, actualiza su última distancia y avisa a quien corresponda.
     *
     * @return int a cuántos vecinos se les avisó
     */
    public static function check(Tour $tour, float $latitude, float $longitude): int
    {
        $tour->loadMissing('programming');

        $alerts = TruckAlert::query()
            ->where('zone_id', $tour->programming->zone_id)
            ->whereDate('valid_on', now()->toDateString())
            ->whereNull('notified_at')
            ->whereBetween('latitude', [$latitude - self::BOX_DEGREES, $latitude + self::BOX_DEGREES])
            ->whereBetween('longitude', [$longitude - self::BOX_DEGREES, $longitude + self::BOX_DEGREES])
            ->get();

        $notified = 0;

        foreach ($alerts as $alert) {
            $distance = RouteMetrics::distance($latitude, $longitude, $alert->latitude, $alert->longitude);
            $notify = self::shouldNotify($alert->last_distance_m, $distance, $alert->radius_m);

            $alert->last_distance_m = (int) round($distance);
            $alert->save();

            // Solo se da por avisado si la notificación salió de verdad: si Firebase falló un momento, se vuelve a intentar con el
            // siguiente lote de puntos (mientras el camión siga acercándose dentro de la distancia elegida).
            if ($notify && PushNotifier::truckNear($alert, $distance)) {
                $alert->update(['notified_at' => now()]);
                $notified++;
            }
        }

        return $notified;
    }

    /**
     * ¿Se avisa? Cuando está dentro de la distancia elegida y más cerca que la vez anterior. La primera medición (sin distancia
     * anterior) solo sirve de referencia.
     */
    public static function shouldNotify(?int $previousM, float $distanceM, int $radiusM): bool
    {
        return $previousM !== null
            && $distanceM <= $radiusM
            && $distanceM < $previousM - self::APPROACH_MIN_DELTA_M;
    }
}
