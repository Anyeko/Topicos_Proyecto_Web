<?php

namespace App\Http\Resources\Api;

use App\Models\Citizen;
use App\Models\Tour;
use App\Models\TourPoint;
use App\Models\TourRating;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * El recorrido para seguirlo desde el teléfono, en vivo o ya terminado: dónde está el camión (la última coordenada que registró la app
 * del conductor), la ruta que hizo y sus datos. La app lo consulta cada pocos segundos pidiendo solo lo nuevo con `after` (el número
 * del último punto que ya tiene): no es una ubicación en tiempo real, es la última posición guardada.
 *
 * Lo usan el ciudadano (el de su zona; de un recorrido en vivo solo ve la posición actual del camión, sin la ruta) y el ayudante (el de su
 * cuadrilla, que sí ve la ruta). El ciudadano además ve cómo se calificó el servicio, pero NO
 * recibe el nombre del conductor ni de los ayudantes (el personal sí los ve). Necesita cargados la programación con su zona (y coordenadas),
 * turno y vehículo, las pausas del recorrido y, para el personal, el conductor y los ayudantes.
 *
 * @mixin \App\Models\Tour
 */
class TourFollowResource extends JsonResource
{
    /** Puntos que entrega una sola respuesta; si hay más, «has_more» avisa y la app pide el resto de inmediato. */
    public const POINTS_PER_RESPONSE = 5000;

    /**
     * @param  bool  $withRoute  false: no entrega la ruta (los puntos), solo la posición actual. Es lo que ve el ciudadano de un
     *                           recorrido en vivo: mil vecinos mirando el mismo camión no deben leer toda su ruta cada pocos segundos.
     */
    public function __construct($resource, private readonly int $after = 0, private readonly ?Citizen $citizen = null, private readonly bool $withRoute = true)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        /** @var Tour $tour */
        $tour = $this->resource;
        $programming = $tour->programming;

        $points = ! $this->withRoute ? collect() : $tour->points()->toBase()->reorder()
            ->select(['id', 'latitude', 'longitude', 'recorded_at'])
            ->where('id', '>', $this->after)
            ->orderBy('recorded_at')->orderBy('id')
            ->limit(self::POINTS_PER_RESPONSE + 1)
            ->get();

        $hasMore = $points->count() > self::POINTS_PER_RESPONSE;
        $points = $points->take(self::POINTS_PER_RESPONSE);

        $last = TourPoint::where('tour_id', $tour->id)->orderByDesc('recorded_at')->orderByDesc('id')->first();

        // La API solo guarda los puntos en que el camión cambió de lugar, pero su app sigue enviando lotes: esa actividad queda en
        // «updated_at» del recorrido y es la última señal (un camión parado en el mismo sitio no está «sin señal»).
        $signal = $last ? max($last->recorded_at->getTimestamp(), $tour->updated_at->getTimestamp()) : null;

        $data = [
            'id' => $tour->id,
            'programming_id' => $tour->programming_id,
            'date' => $programming->date->toDateString(),
            'state' => $tour->state(),
            'started_at' => ApiParts::instant($tour->started_at),
            'finished_at' => ApiParts::instant($tour->finished_at),
            // Segundos desde que salió (el reloj de «En curso»); en un recorrido terminado, lo que duró.
            'elapsed_s' => $tour->durationSeconds() ?? max(0, now()->getTimestamp() - $tour->started_at->getTimestamp()),
            'zone' => ApiParts::zone($programming->zone, true, true),
            'vehicle' => ApiParts::vehicle($programming->vehicle),
            'schedule' => ApiParts::schedule($programming->schedule),
            // La distancia solo se conoce cuando termina (mientras tanto habría que recorrer todos los puntos en cada consulta).
            'distance_m' => $tour->isFinished() ? (int) $tour->distance_m : null,
            'position' => $last ? [
                'latitude' => (float) $last->latitude,
                'longitude' => (float) $last->longitude,
                'recorded_at' => ApiParts::instant($last->recorded_at),
                'speed_kmh' => $last->speed !== null ? (int) round($last->speed * 3.6) : null,
            ] : null,
            'signal_at' => $signal !== null ? ApiParts::instant(Carbon::createFromTimestamp($signal, config('app.timezone'))) : null,
            'points' => $points->map(fn ($point) => [
                'id' => (int) $point->id,
                'latitude' => (float) $point->latitude,
                'longitude' => (float) $point->longitude,
                'recorded_at' => ApiParts::instant(Carbon::parse($point->recorded_at)),
            ])->values()->all(),
            'has_more' => $hasMore,
        ];

        if ($this->citizen === null) {
            $data['driver'] = $programming->driver ? ['name' => $programming->driver->full_name] : null;
            $data['assistants'] = $programming->assistants->map(fn ($user) => ['name' => $user->full_name])->values()->all();
        } else {
            // Solo se califica un recorrido terminado (y una sola vez; después se puede corregir): mientras sigue en curso no hay nada
            // que consultar, así que no se toca la base de datos.
            $data['rating'] = $tour->isFinished() ? self::ratingOf($tour, $this->citizen) : ApiParts::rating(null, 0, null);
            $data['can_rate'] = $tour->isFinished();
        }

        return $data;
    }

    /** El promedio y la cantidad de calificaciones del recorrido, con la del ciudadano si ya calificó. */
    public static function ratingOf(Tour $tour, Citizen $citizen): array
    {
        $summary = TourRating::where('tour_id', $tour->id)->selectRaw('avg(stars) as average, count(*) as total')->first();
        $mine = TourRating::where('tour_id', $tour->id)->where('citizen_id', $citizen->id)->first();

        return ApiParts::rating(
            $summary?->average !== null ? (float) $summary->average : null,
            (int) ($summary?->total ?? 0),
            $mine ? ApiParts::myRating($mine) : null,
        );
    }
}
