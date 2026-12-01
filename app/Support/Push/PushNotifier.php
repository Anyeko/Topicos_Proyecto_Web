<?php

namespace App\Support\Push;

use App\Models\DeviceToken;
use App\Models\Programming;
use App\Models\Tour;
use App\Models\TruckAlert;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Las notificaciones push del sistema a la app del vecino. Hay dos formas de avisar:
 *
 * - **Por zona** (tema de Firebase «zona-N»): el camión salió, el recorrido terminó, cambió el horario. Llegan a todos los vecinos de la
 *   zona sin que el servidor guarde nada de ellos: la app se suscribe al tema.
 * - **Por cercanía** ({@see TruckProximity}): «el camión se acerca a su casa», solo a quien lo pidió.
 *
 * Todo se envía DESPUÉS de responder ({@see self::later()}): ni el conductor ni quien reprograma esperan a Google. Sin credenciales de
 * Firebase no se envía nada ({@see FcmClient::configured()}).
 */
class PushNotifier
{
    public const TOUR_STARTED = 'tour_started';
    public const TOUR_FINISHED = 'tour_finished';
    public const SCHEDULE_CHANGED = 'schedule_changed';
    public const TRUCK_NEAR = 'truck_near';

    /** Un cambio masivo toca decenas de programaciones: se avisa a la zona una sola vez en este tiempo (segundos). */
    public const SCHEDULE_NOTICE_COOLDOWN = 600;

    /** El tema de Firebase de una zona. Es lo que la app del vecino debe suscribir (el servidor se lo dice al registrar el teléfono). */
    public static function zoneTopic(int $zoneId): string
    {
        $prefix = config('services.fcm.topic_prefix');

        // En producción el tema va sin prefijo; en otro entorno lleva su nombre, para que una prueba local no avise a vecinos reales.
        if ($prefix === null) {
            $prefix = app()->isProduction() ? '' : app()->environment() . '-';
        }

        return $prefix . 'zona-' . $zoneId;
    }

    /** El camión de la zona inició su recorrido. */
    public static function tourStarted(Tour $tour): void
    {
        self::later(function () use ($tour) {
            $zone = self::zoneOf($tour->programming);

            self::toZone($zone->id, self::TOUR_STARTED, 'El camión salió', "El camión de {$zone->name} inició su recorrido. Vaya preparando la basura.", [
                'tour_id' => $tour->id,
            ]);
        });
    }

    /** El recorrido de la zona terminó. */
    public static function tourFinished(Tour $tour): void
    {
        self::later(function () use ($tour) {
            $zone = self::zoneOf($tour->programming);

            self::toZone($zone->id, self::TOUR_FINISHED, 'Recorrido terminado', "El camión de {$zone->name} terminó su recorrido de hoy. Ya puede calificar el servicio en la app.", [
                'tour_id' => $tour->id,
            ]);
        });
    }

    /** Se cambió el turno de una programación de la zona (una vez cada {@see self::SCHEDULE_NOTICE_COOLDOWN} segundos por zona). */
    public static function scheduleChanged(Programming $programming): void
    {
        if (! Cache::add("push:schedule-changed:zone:{$programming->zone_id}", true, now()->addSeconds(self::SCHEDULE_NOTICE_COOLDOWN))) {
            return;
        }

        self::later(function () use ($programming) {
            $zone = self::zoneOf($programming);

            self::toZone($zone->id, self::SCHEDULE_CHANGED, 'Cambió el horario de su zona', "La municipalidad modificó el horario de recojo de {$zone->name}. Revise el calendario en la app.");
        });
    }

    /**
     * «El camión se acerca» a un vecino que lo pidió. Va a todos sus teléfonos y se olvidan los que Firebase ya no reconoce.
     * Se llama ya dentro de {@see self::later()}, por eso envía de inmediato. Devuelve si salió a algún teléfono.
     */
    public static function truckNear(TruckAlert $alert, float $distanceM): bool
    {
        // La casa se guarda con un margen de unos 100 m: se dice la distancia a la decena de metros, sin aparentar precisión.
        $meters = max(10, (int) (round($distanceM / 10) * 10));
        $fcm = app(FcmClient::class);
        $sent = false;

        foreach (DeviceToken::where('citizen_id', $alert->citizen_id)->get() as $device) {
            $result = $fcm->toToken($device->token, [
                'type' => self::TRUCK_NEAR,
                'title' => 'El camión se acerca',
                'body' => "El camión de su zona está a unos {$meters} m de su casa y se acerca. Vaya sacando la basura.",
                'zone_id' => $alert->zone_id,
                'distance_m' => $meters,
            ]);

            if ($result === FcmClient::INVALID_TOKEN) {
                $device->delete();
            }

            $sent = $sent || $result === FcmClient::SENT;
        }

        return $sent;
    }

    /** Ejecuta $callback cuando ya se respondió al usuario. Un fallo aquí se anota pero no afecta a nadie. */
    public static function later(callable $callback): void
    {
        defer(function () use ($callback) {
            try {
                $callback();
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    /** Envía el aviso al tema de la zona (si Firebase está configurado). */
    private static function toZone(int $zoneId, string $type, string $title, string $body, array $extra = []): void
    {
        app(FcmClient::class)->toTopic(self::zoneTopic($zoneId), [
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'zone_id' => $zoneId,
        ] + $extra);
    }

    private static function zoneOf(Programming $programming): \App\Models\Zone
    {
        return $programming->zone()->firstOrFail();
    }
}
