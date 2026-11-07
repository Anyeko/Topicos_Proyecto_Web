<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\RefusesRequests;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\TourDetailResource;
use App\Http\Resources\Api\TourResource;
use App\Http\Resources\Api\TourSummaryResource;
use App\Models\Tour;
use App\Models\TourPause;
use App\Models\TourPoint;
use App\Models\User;
use App\Support\TourFinisher;
use App\Support\TourRules;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Recorridos del conductor: ruta en vivo, finalización, historial y detalle. */
class TourController extends Controller
{
    use RefusesRequests;

    /** Cuántos puntos acepta la app en una sola solicitud. */
    public const MAX_POINTS_PER_REQUEST = 200;

    /** Recorridos finalizados de un mes (el actual por defecto), del más reciente al más antiguo, con sus totales. */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m']], [], ['month' => 'mes']);

        $month = Carbon::createFromFormat('!Y-m', $request->query('month', now()->format('Y-m')));

        $tours = Tour::finished()
            ->where('driver_id', $request->user()->id)
            // El mes lo da el día de la programación (un turno de noche que termina de madrugada sigue siendo de ese día).
            ->whereHas('programming', fn ($query) => $query
                ->whereDate('date', '>=', $month->copy()->startOfMonth()->toDateString())
                ->whereDate('date', '<=', $month->copy()->endOfMonth()->toDateString()))
            ->with(['programming.zone.district', 'programming.zone.province', 'programming.vehicle'])
            ->orderByDesc('started_at')->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => TourSummaryResource::collection($tours)->resolve($request),
            'summary' => [
                'tours' => $tours->count(),
                'seconds' => (int) $tours->sum(fn (Tour $tour) => $tour->durationSeconds() ?? 0),
                'distance_m' => (int) $tours->sum('distance_m'),
            ],
        ]);
    }

    /** El recorrido iniciado y sin finalizar, o null: la app lo consulta al abrirse para retomarlo. */
    public function active(Request $request): JsonResponse
    {
        $tour = Tour::inProgress()->where('driver_id', $request->user()->id)->latest('started_at')->first();

        return response()->json(['data' => $tour ? (new TourResource($tour))->resolve($request) : null]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $tour = $this->ownTour($request, $id)->load([
            'programming.zone.district', 'programming.zone.province', 'programming.zone.coords', 'programming.schedule', 'programming.vehicle',
            'programming.driver', 'programming.assistants', 'points', 'pauses', 'incidents',
        ]);

        return response()->json(['data' => (new TourDetailResource($tour))->resolve($request)]);
    }

    /**
     * Guarda un lote de coordenadas. La app reintenta los lotes que no llegaron, así que un punto que ya estaba (mismo recorrido
     * e instante) se ignora; «stored» dice cuántos se guardaron de verdad.
     */
    public function points(Request $request, int $id): JsonResponse
    {
        $tour = $this->ownTour($request, $id);

        $data = $request->validate([
            'points' => ['required', 'array', 'min:1', 'max:' . self::MAX_POINTS_PER_REQUEST],
            'points.*.latitude' => ['required', 'numeric', 'between:-90,90'],
            'points.*.longitude' => ['required', 'numeric', 'between:-180,180'],
            'points.*.accuracy' => ['nullable', 'numeric', 'min:0'],
            'points.*.speed' => ['nullable', 'numeric', 'min:0'],
            'points.*.recorded_at' => ['required', 'date'],
        ], [], [
            'points' => 'puntos',
            'points.*.latitude' => 'latitud',
            'points.*.longitude' => 'longitud',
            'points.*.accuracy' => 'precisión',
            'points.*.speed' => 'velocidad',
            'points.*.recorded_at' => 'fecha y hora',
        ]);

        $this->refuseIf($tour->isFinished(), 'El recorrido ya fue finalizado.');

        $rows = array_map(fn (array $point) => [
            'tour_id' => $tour->id,
            'latitude' => $point['latitude'],
            'longitude' => $point['longitude'],
            'accuracy' => $point['accuracy'] ?? null,
            'speed' => $point['speed'] ?? null,
            // En la zona horaria de la aplicación, como el resto de las fechas, y con milisegundos.
            'recorded_at' => Carbon::parse($point['recorded_at'])->timezone(config('app.timezone'))->format('Y-m-d H:i:s.v'),
        ], $data['points']);

        return response()->json(['stored' => TourPoint::insertOrIgnore($rows)], 201);
    }

    /**
     * Pone el recorrido en pausa (almuerzo, avería...): la app deja de registrar la ruta y ese tiempo no cuenta como movimiento.
     * Si ya estaba en pausa devuelve la misma (la app puede reintentar sin abrir otra).
     */
    public function pause(Request $request, int $id): JsonResponse
    {
        $this->ownTour($request, $id);

        $data = $request->validate(['reason' => ['required', Rule::in(array_keys(TourPause::REASONS))]], [], ['reason' => 'motivo']);

        $created = false;

        // Con la fila bloqueada, dos solicitudes a la vez no abren dos pausas.
        $tour = DB::transaction(function () use ($id, $data, &$created) {
            $tour = Tour::whereKey($id)->lockForUpdate()->firstOrFail();

            $this->refuseIf($tour->isFinished(), 'El recorrido ya fue finalizado.');

            if (! $tour->pauses()->whereNull('ended_at')->exists()) {
                $tour->pauses()->create(['reason' => $data['reason'], 'started_at' => now()]);
                $created = true;
            }

            return $tour;
        });

        return response()->json(['data' => (new TourResource($tour->refresh()))->resolve($request)], $created ? 201 : 200);
    }

    /** Reanuda el recorrido. Si no estaba en pausa no pasa nada y devuelve el recorrido tal cual (la app puede reintentar). */
    public function resume(Request $request, int $id): JsonResponse
    {
        $this->ownTour($request, $id);

        $tour = DB::transaction(function () use ($id) {
            $tour = Tour::whereKey($id)->lockForUpdate()->firstOrFail();

            $this->refuseIf($tour->isFinished(), 'El recorrido ya fue finalizado.');

            $tour->pauses()->whereNull('ended_at')->update(['ended_at' => now()]);

            return $tour;
        });

        return response()->json(['data' => (new TourResource($tour->refresh()))->resolve($request)]);
    }

    /** Finaliza el recorrido con su observación y deja la programación como finalizada. */
    public function finish(Request $request, int $id): JsonResponse
    {
        $tour = $this->ownTour($request, $id)->load(['programming.driver', 'programming.assistants']);

        $data = $request->validate(['observation' => ['required', 'string', 'max:500']], [], ['observation' => 'observación']);

        $this->refuseIf($tour->isFinished(), 'El recorrido ya fue finalizado.');

        // La misma regla del panel: todo el personal debe registrar asistencia el día de la programación.
        $missing = TourRules::withoutAttendance($tour->programming);
        $this->refuseIf($missing->isNotEmpty(), 'No se puede finalizar: '
            . $missing->map(fn (User $user) => $user->full_name)->implode(', ')
            . ' no ' . ($missing->count() === 1 ? 'registra' : 'registran') . ' asistencia el ' . $tour->programming->date->format('d/m/Y')
            . '. Avise a la municipalidad.');

        return response()->json(['data' => (new TourResource(TourFinisher::finish($tour, $data['observation'])))->resolve($request)]);
    }

    /** Un recorrido del conductor que tiene la sesión; el de otro conductor responde como si no existiera. */
    private function ownTour(Request $request, int $id): Tour
    {
        return Tour::where('driver_id', $request->user()->id)->findOrFail($id);
    }
}
