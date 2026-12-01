<?php

namespace App\Support;

use App\Models\Programming;
use App\Models\ProgrammingChange;
use App\Models\Tour;
use App\Support\Push\PushNotifier;
use Illuminate\Support\Facades\DB;

/** Cierra un recorrido y, con él, la programación (lo hace el conductor desde la app o el panel si no pudo). */
class TourFinisher
{
    /**
     * Anota la hora de fin y la observación, calcula la distancia con los puntos que envió la app, pasa la programación a
     * «finalizado» y lo deja en su historial.
     */
    public static function finish(Tour $tour, string $observation): Tour
    {
        $finished = DB::transaction(function () use ($tour, $observation) {
            $now = now();

            // Antes de medir: los saltos sueltos del GPS (una primera lectura de otro lugar, por ejemplo) no son parte de la ruta.
            RouteMetrics::removeGlitches($tour);

            // Si el recorrido terminó en pausa (el conductor olvidó reanudar, o lo cierra el panel), la pausa termina con él.
            $tour->pauses()->whereNull('ended_at')->update(['ended_at' => $now]);
            $tour->unsetRelation('pauses');

            $tour->update([
                'finished_at' => $now,
                'observation' => $observation,
                'distance_m' => RouteMetrics::distanceMeters($tour),
            ]);

            $programming = $tour->programming;
            $programming->update(['status' => Programming::FINISHED, 'finished_at' => $now]);
            $programming->logChange(ProgrammingChange::FINISHED);

            return $tour->refresh();
        });

        // Los vecinos de la zona reciben «recorrido terminado» (después de responder y solo si Firebase está configurado).
        PushNotifier::tourFinished($finished);

        return $finished;
    }
}
