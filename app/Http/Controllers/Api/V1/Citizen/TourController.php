<?php

namespace App\Http\Controllers\Api\V1\Citizen;

use App\Http\Controllers\Api\V1\Concerns\RefusesRequests;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\ApiParts;
use App\Http\Resources\Api\TourFollowResource;
use App\Models\Citizen;
use App\Models\Tour;
use App\Models\TourRating;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Los recorridos de la zona del ciudadano: el historial de los que ya terminaron (con cómo los calificaron los vecinos), el seguimiento
 * de uno en vivo o pasado (por dónde pasó el camión) y la calificación del servicio. El ciudadano solo ve los de SU zona.
 */
class TourController extends Controller
{
    use RefusesRequests;

    /**
     * Segundos que se guarda la respuesta de un recorrido EN VIVO: todos los vecinos de la zona que miran el mismo camión comparten una
     * sola consulta a la base de datos cada tantos segundos, en vez de una por vecino y por consulta de la app.
     */
    public const LIVE_CACHE_SECONDS = 5;

    /** Los recorridos finalizados de un mes (el actual por defecto), del más reciente al más antiguo, con su calificación promedio. */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m']], [], ['month' => 'mes']);

        $citizen = $this->citizen($request);
        $month = Carbon::createFromFormat('!Y-m', $request->query('month', now()->format('Y-m')));

        $tours = Tour::finished()
            ->whereHas('programming', fn (Builder $query) => $query
                ->where('zone_id', $citizen->zone_id)
                // El mes lo da el día de la programación (un turno de noche que termina de madrugada sigue siendo de ese día).
                ->whereDate('date', '>=', $month->copy()->startOfMonth()->toDateString())
                ->whereDate('date', '<=', $month->copy()->endOfMonth()->toDateString()))
            ->with(['programming.zone.district', 'programming.zone.province', 'programming.schedule', 'programming.vehicle'])
            ->withAvg('ratings as ratings_avg', 'stars')
            ->withCount('ratings as ratings_count')
            ->orderByDesc('started_at')->orderByDesc('id')
            ->get();

        $mine = TourRating::where('citizen_id', $citizen->id)->whereIn('tour_id', $tours->pluck('id'))->get()->keyBy('tour_id');

        return response()->json(['data' => $tours->map(fn (Tour $tour) => [
            'id' => $tour->id,
            'programming_id' => $tour->programming_id,
            'date' => $tour->programming->date->toDateString(),
            'started_at' => ApiParts::instant($tour->started_at),
            'finished_at' => ApiParts::instant($tour->finished_at),
            'zone' => ApiParts::zone($tour->programming->zone),
            'schedule' => ApiParts::schedule($tour->programming->schedule),
            'vehicle' => ApiParts::vehicle($tour->programming->vehicle),
            'distance_m' => (int) $tour->distance_m,
            'duration_s' => $tour->durationSeconds() ?? 0,
            'rating' => ApiParts::rating(
                $tour->ratings_avg !== null ? (float) $tour->ratings_avg : null,
                (int) $tour->ratings_count,
                $mine->has($tour->id) ? ApiParts::myRating($mine[$tour->id]) : null,
            ),
        ])->values()]);
    }

    /**
     * El recorrido para seguirlo.
     *
     * - **En vivo**: solo la posición actual del camión (la última que guardó la app del conductor), SIN la ruta (`points` va vacío).
     *   Si muchos vecinos miran el mismo recorrido cada pocos segundos, bajarles a todos la ruta completa saturaría el servidor; así la
     *   respuesta es pequeña y, además, se comparte entre todos los de la zona durante unos segundos ({@see self::LIVE_CACHE_SECONDS}).
     * - **Ya terminado** (el historial): la ruta que hizo. Se pide una sola vez al abrirlo, y con `after` (el número del último punto que
     *   la app ya tiene) responde solo con los puntos nuevos.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $request->validate(['after' => ['nullable', 'integer', 'min:0']], [], ['after' => 'último punto']);

        $citizen = $this->citizen($request);

        // Un recorrido en vivo ya consultado hace unos segundos se contesta sin tocar la base de datos (solo si es de SU zona).
        $cached = Cache::get(self::liveKey($id));
        if ($cached !== null && $cached['zone_id'] === $citizen->zone_id) {
            return response()->json(['data' => $cached['data']]);
        }

        $tour = $this->visibleTour($citizen, $id);
        $live = ! $tour->isFinished();

        $data = (new TourFollowResource($tour, (int) $request->query('after', 0), $citizen, withRoute: ! $live))->resolve($request);

        if ($live) {
            Cache::put(self::liveKey($id), ['zone_id' => $tour->programming->zone_id, 'data' => $data], now()->addSeconds(self::LIVE_CACHE_SECONDS));
        }

        return response()->json(['data' => $data]);
    }

    /**
     * Califica el servicio de un recorrido ya finalizado: de 1 a 5 estrellas y un comentario opcional. Una sola calificación por
     * ciudadano y recorrido: si la envía otra vez, se corrige la anterior.
     */
    public function rate(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'stars' => ['required', 'integer', 'between:' . TourRating::MIN_STARS . ',' . TourRating::MAX_STARS],
            'comment' => ['nullable', 'string', 'max:300'],
        ], [
            'stars.required' => 'Elija de 1 a 5 estrellas.',
            'stars.between' => 'Elija de 1 a 5 estrellas.',
            'stars.integer' => 'Elija de 1 a 5 estrellas.',
        ], ['stars' => 'calificación', 'comment' => 'comentario']);

        $citizen = $this->citizen($request);
        $tour = $this->visibleTour($citizen, $id);

        $this->refuseIf(! $tour->isFinished(), 'Solo puede calificar el servicio cuando el recorrido ya terminó.');

        $comment = isset($data['comment']) ? trim($data['comment']) : null;

        $rating = TourRating::updateOrCreate(
            ['tour_id' => $tour->id, 'citizen_id' => $citizen->id],
            ['stars' => $data['stars'], 'comment' => $comment !== '' ? $comment : null],
        );

        return response()->json(['data' => TourFollowResource::ratingOf($tour, $citizen)], $rating->wasRecentlyCreated ? 201 : 200);
    }

    private static function liveKey(int $tourId): string
    {
        return "citizen-tour-live:{$tourId}";
    }

    /** El ciudadano con la sesión abierta; sin zona no hay nada que mostrar. */
    private function citizen(Request $request): Citizen
    {
        /** @var Citizen $citizen */
        $citizen = $request->user();

        $this->refuseIf($citizen->zone_id === null, ProgrammingController::NO_ZONE);

        return $citizen;
    }

    /** Un recorrido de la zona del ciudadano; el de otra zona responde como si no existiera. */
    private function visibleTour(Citizen $citizen, int $id): Tour
    {
        return Tour::query()
            ->whereHas('programming', fn (Builder $query) => $query->where('zone_id', $citizen->zone_id))
            ->with(['programming.zone.district', 'programming.zone.province', 'programming.zone.coords', 'programming.schedule', 'programming.vehicle', 'pauses'])
            ->findOrFail($id);
    }
}
