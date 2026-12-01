<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Models\Incident;
use App\Models\Tour;
use App\Models\TourPoint;
use App\Models\Zone;
use App\Support\Duration;
use App\Support\Permissions;
use App\Support\RouteMetrics;
use App\Support\ZoneCoverage;
use App\Support\ZoneGeometry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Yajra\DataTables\DataTables;

/**
 * Recorridos que los conductores hacen con la app móvil: la lista con sus filtros, el detalle con la ruta sobre el mapa (con la zona,
 * las pausas y las incidencias) y la vista en vivo de los que siguen en curso. Es solo consulta: el recorrido lo maneja el conductor.
 */
class TourController extends Controller
{
    /** Segundos sin recibir una posición a partir de los cuales el vehículo figura «sin señal». */
    public const SIGNAL_LOST_AFTER = 120;

    /** Máximo de puntos nuevos que entrega el seguimiento en una sola llamada. */
    private const TRACK_LIMIT = 3000;

    private const STATE_LABELS = [
        Tour::STATE_RUNNING => 'En ruta',
        Tour::STATE_PAUSED => 'En pausa',
        Tour::STATE_FINISHED => 'Finalizado',
    ];

    public function index(Request $request)
    {
        if ($request->ajax()) {
            $request->validate([
                'from' => ['nullable', 'date_format:Y-m-d'],
                'to' => ['nullable', 'date_format:Y-m-d'],
                'state' => ['nullable', Rule::in(array_keys(self::STATE_LABELS))],
                'zone' => ['nullable', 'integer'],
            ]);

            $rows = Tour::query()
                ->with(['programming.zone', 'programming.vehicle', 'programming.driver', 'programming.schedule', 'pauses'])
                ->withCount('incidents')
                // Cómo calificaron los vecinos el servicio (app del ciudadano).
                ->withAvg('ratings as ratings_avg', 'stars')->withCount('ratings as ratings_count')
                // Las fechas son las de la programación (un turno de noche que termina de madrugada sigue siendo de ese día).
                ->whereHas('programming', fn (Builder $q) => $q
                    ->when($request->filled('from'), fn (Builder $inner) => $inner->whereDate('date', '>=', $request->input('from')))
                    ->when($request->filled('to'), fn (Builder $inner) => $inner->whereDate('date', '<=', $request->input('to')))
                    ->when($request->filled('zone'), fn (Builder $inner) => $inner->where('zone_id', (int) $request->input('zone'))));

            match ($request->input('state')) {
                Tour::STATE_FINISHED => $rows->whereNotNull('finished_at'),
                Tour::STATE_PAUSED => $rows->whereNull('finished_at')->whereHas('pauses', fn (Builder $q) => $q->whereNull('ended_at')),
                Tour::STATE_RUNNING => $rows->whereNull('finished_at')->whereDoesntHave('pauses', fn (Builder $q) => $q->whereNull('ended_at')),
                default => null,
            };

            return DataTables::of($rows)
                ->editColumn('id', fn (Tour $tour) => '<span class="code-chip">#' . $tour->id . '</span>')
                ->addColumn('date', fn (Tour $tour) => '<span class="when"><b>' . $tour->programming->date->format('d/m/Y') . '</b><small>'
                    . e(mb_strtolower($tour->programming->date->translatedFormat('l')) . ' · ' . $tour->programming->schedule->name) . '</small></span>')
                ->addColumn('zone', fn (Tour $tour) => '<b>' . e($tour->programming->zone->name) . '</b>')
                ->addColumn('driver', fn (Tour $tour) => e($tour->programming->driver?->full_name ?? '—'))
                ->addColumn('vehicle', fn (Tour $tour) => '<span class="when"><b>' . e($tour->programming->vehicle->name) . '</b><small>'
                    . e($tour->programming->vehicle->plate) . '</small></span>')
                ->addColumn('state', fn (Tour $tour) => $this->stateBadge($tour))
                ->editColumn('started_at', fn (Tour $tour) => '<span class="when"><b>' . $tour->started_at->format('H:i') . '</b><small>'
                    . $tour->started_at->format('d/m/Y') . '</small></span>')
                ->addColumn('duration', fn (Tour $tour) => $tour->isFinished()
                    ? '<span class="when"><b>' . Duration::human((int) $tour->durationSeconds()) . '</b><small>en movimiento: ' . Duration::human($tour->movingSeconds()) . '</small></span>'
                    : '<span class="text-muted">En curso</span>')
                ->addColumn('distance', fn (Tour $tour) => $tour->isFinished() ? Duration::km((int) $tour->distance_m) : '<span class="text-muted">—</span>')
                ->addColumn('incidents', fn (Tour $tour) => $tour->incidents_count > 0
                    ? '<span class="tr-incs"><i class="bi bi-exclamation-triangle-fill"></i> ' . $tour->incidents_count . '</span>'
                    : '<span class="text-muted">—</span>')
                ->addColumn('rating', fn (Tour $tour) => $tour->ratings_count > 0
                    ? '<span class="tr-rate"><i class="bi bi-star-fill"></i> ' . number_format((float) $tour->ratings_avg, 1) . ' <small>(' . $tour->ratings_count . ')</small></span>'
                    : '<span class="text-muted">—</span>')
                ->addColumn('actions', fn (Tour $tour) => '<div class="actions"><a href="' . route('admin.tours.show', $tour)
                    . '" class="btn-icon btn-icon-detail" title="Ver el recorrido en el mapa"><i class="bi bi-eye"></i></a></div>')
                // La búsqueda mira el número, la zona, el conductor y el vehículo.
                ->filter(function (Builder $query) use ($request) {
                    $term = trim((string) $request->input('search.value'));

                    if ($term === '') {
                        return;
                    }

                    $query->where(fn (Builder $q) => $q
                        ->when(ctype_digit(ltrim($term, '#')), fn (Builder $inner) => $inner->orWhere('id', (int) ltrim($term, '#')))
                        ->orWhereHas('programming.zone', fn (Builder $z) => $z->where('name', 'like', "%{$term}%"))
                        ->orWhereHas('programming.driver', fn (Builder $u) => $u->where('name', 'like', "%{$term}%")->orWhere('lastname', 'like', "%{$term}%"))
                        ->orWhereHas('programming.vehicle', fn (Builder $v) => $v->where('name', 'like', "%{$term}%")->orWhere('plate', 'like', "%{$term}%")));
                })
                ->rawColumns(['id', 'date', 'zone', 'driver', 'vehicle', 'state', 'started_at', 'duration', 'distance', 'incidents', 'rating', 'actions'])
                ->make(true);
        }

        return view('admin.tours.index', [
            'zones' => Zone::orderBy('name')->pluck('name', 'id'),
            'states' => self::STATE_LABELS,
        ]);
    }

    /**
     * El recorrido sobre el mapa: la ruta (en rojo lo que quedó fuera de la zona), la zona, las pausas y las incidencias. Es el de UNA
     * programación (en vivo si sigue en curso). Con `?from=programmings` (el botón del listado de programaciones) «Volver» regresa allá.
     */
    public function show(Request $request, Tour $tour)
    {
        $tour->load([
            'programming.zone.coords', 'programming.zone.district', 'programming.zone.province', 'programming.vehicle',
            'programming.schedule', 'programming.driver', 'programming.assistants', 'pauses', 'incidents', 'ratings.citizen',
        ]);

        $polygon = $tour->programming->zone->points();
        $points = $tour->points()->toBase()->select(['id', 'latitude', 'longitude', 'recorded_at'])->get();
        $outside = ZoneCoverage::outsideIds($polygon, $points);

        $total = $points->count();
        $insidePct = $total > 0 && count($polygon) >= 3 ? (int) round(100 * ($total - count($outside)) / $total) : null;

        $fromProgrammings = $request->query('from') === 'programmings' && Permissions::allows($request->user(), 'admin.programmings.index');

        return view('admin.tours.show', [
            'tour' => $tour,
            'backUrl' => $fromProgrammings ? route('admin.programmings.index') : route('admin.tours.index'),
            'backLabel' => $fromProgrammings ? 'Volver a programaciones' : 'Volver a la lista',
            'programming' => $tour->programming,
            'crew' => $tour->programming->crew(),
            'stateLabel' => self::STATE_LABELS[$tour->state()],
            'distance' => $tour->isFinished() ? (int) $tour->distance_m : RouteMetrics::distanceMeters($tour),
            'pointsCount' => $total,
            'ratings' => $tour->ratings,
            'ratingAvg' => $tour->ratings->isNotEmpty() ? round((float) $tour->ratings->avg('stars'), 1) : null,
            'insidePct' => $insidePct,
            'polygonDrawn' => count($polygon) >= 3,
            'payload' => [
                'live' => ! $tour->isFinished(),
                'state' => $tour->state(),
                'trackUrl' => route('admin.tours.track', $tour),
                'zone' => $polygon,
                'points' => $points->map(fn ($point) => $this->pointRow($point, $outside))->all(),
                'incidents' => $tour->incidents->map(fn (Incident $incident) => $this->incidentRow($incident))->values()->all(),
            ],
        ]);
    }

    /**
     * Lo nuevo de un recorrido desde la última vez (JSON): los puntos con id mayor a «after», el estado y las cifras. La vista del
     * recorrido en curso lo consulta cada pocos segundos para mover el vehículo en el mapa.
     */
    public function track(Request $request, Tour $tour): JsonResponse
    {
        $request->validate(['after' => ['nullable', 'integer', 'min:0']]);

        $tour->load(['programming.zone.coords', 'pauses', 'incidents']);

        $polygon = $tour->programming->zone->points();
        $after = (int) $request->query('after', 0);

        $new = $tour->points()->toBase()->reorder()
            ->select(['id', 'latitude', 'longitude', 'recorded_at'])
            ->where('id', '>', $after)
            ->orderBy('recorded_at')->orderBy('id')
            ->limit(self::TRACK_LIMIT)
            ->get();

        $all = $tour->points()->toBase()->select(['id', 'latitude', 'longitude'])->get();
        $outside = ZoneCoverage::outsideIds($polygon, $all);
        $total = $all->count();

        return response()->json([
            'state' => $tour->state(),
            'state_label' => self::STATE_LABELS[$tour->state()],
            'pause_reason' => $tour->openPause()?->reason_label,
            'points' => $new->map(fn ($point) => $this->pointRow($point, $outside))->all(),
            'points_total' => $total,
            'distance_m' => $tour->isFinished() ? (int) $tour->distance_m : RouteMetrics::distanceMeters($tour),
            'inside_pct' => $total > 0 && count($polygon) >= 3 ? (int) round(100 * ($total - count($outside)) / $total) : null,
            'incidents_total' => $tour->incidents->count(),
            'incidents' => $tour->incidents->map(fn (Incident $incident) => $this->incidentRow($incident))->values()->all(),
            'updated_at' => now()->format('H:i:s'),
        ]);
    }

    /** Todos los recorridos en curso sobre un mapa. */
    public function live()
    {
        return view('admin.tours.live', ['dataUrl' => route('admin.tours.live.data')]);
    }

    /** Los recorridos en curso con la última posición de cada vehículo (JSON; la vista en vivo lo consulta cada pocos segundos). */
    public function liveData(): JsonResponse
    {
        $tours = Tour::inProgress()
            ->with(['programming.zone.coords', 'programming.vehicle', 'programming.driver', 'programming.schedule', 'pauses'])
            ->withCount('incidents')
            ->orderBy('started_at')
            ->get();

        $items = $tours->map(function (Tour $tour) {
            $polygon = $tour->programming->zone->points();
            $last = TourPoint::where('tour_id', $tour->id)->orderByDesc('recorded_at')->orderByDesc('id')->first();
            // Un camión detenido ya no genera puntos nuevos (la API solo guarda los que cambian de lugar), pero su app sigue enviando
            // lotes y cada uno se anota en «updated_at» del recorrido: la última señal es lo más reciente de las dos cosas.
            $seenAt = $last ? max($last->recorded_at->getTimestamp(), $tour->updated_at->getTimestamp()) : null;
            $secondsAgo = $seenAt !== null ? max(0, now()->getTimestamp() - $seenAt) : null;
            $pause = $tour->openPause();

            return [
                'id' => $tour->id,
                'url' => route('admin.tours.show', $tour),
                'zone' => $tour->programming->zone->name,
                'driver' => $tour->programming->driver?->full_name,
                'vehicle' => $tour->programming->vehicle->name,
                'plate' => $tour->programming->vehicle->plate,
                'schedule' => $tour->programming->schedule->name,
                'state' => $tour->state(),
                'state_label' => self::STATE_LABELS[$tour->state()],
                'pause_reason' => $pause?->reason_label,
                'started_at' => $tour->started_at->format('H:i'),
                'elapsed' => Duration::human(max(0, now()->getTimestamp() - $tour->started_at->getTimestamp())),
                'paused' => Duration::human($tour->pausedSeconds()),
                'incidents' => $tour->incidents_count,
                'polygon' => $polygon,
                'position' => $last ? [
                    'lat' => $last->latitude,
                    'lng' => $last->longitude,
                    'accuracy' => $last->accuracy !== null ? (int) round($last->accuracy) : null,
                    'speed_kmh' => $last->speed !== null ? (int) round($last->speed * 3.6) : null,
                    'at' => $last->recorded_at->format('H:i:s'),
                    'seen_at' => Carbon::createFromTimestamp($seenAt, config('app.timezone'))->format('H:i:s'),
                    'seconds_ago' => $secondsAgo,
                    // Una pausa explica que no lleguen posiciones: solo se avisa de falta de señal si no está en pausa.
                    'lost' => $secondsAgo > self::SIGNAL_LOST_AFTER && $pause === null,
                    'outside' => count($polygon) >= 3
                        ? ! ZoneGeometry::isWithin($polygon, [$last->latitude, $last->longitude], ZoneCoverage::TOLERANCE_M)
                        : null,
                ] : null,
            ];
        })->values();

        return response()->json([
            'updated_at' => now()->format('H:i:s'),
            'total' => $items->count(),
            'items' => $items->all(),
        ]);
    }

    // ---- Piezas internas ------------------------------------------------------------------------------------------

    private function stateBadge(Tour $tour): string
    {
        $state = $tour->state();
        $detail = $state === Tour::STATE_PAUSED ? '<small>' . e($tour->openPause()->reason_label) . '</small>' : '';

        return '<span class="tr-badge tr-' . $state . '">' . self::STATE_LABELS[$state] . '</span>' . $detail;
    }

    /**
     * Un punto para el mapa: [id, latitud, longitud, fuera (1/0), hora, segundos desde 1970].
     *
     * @param  array<int, bool>  $outside
     */
    private function pointRow(object $point, array $outside): array
    {
        $at = Carbon::parse($point->recorded_at);

        return [(int) $point->id, (float) $point->latitude, (float) $point->longitude, isset($outside[(int) $point->id]) ? 1 : 0, $at->format('H:i:s'), $at->getTimestamp()];
    }

    private function incidentRow(Incident $incident): array
    {
        return [
            'id' => $incident->id,
            'type' => $incident->type,
            'label' => $incident->type_label,
            'note' => $incident->note,
            'lat' => $incident->latitude,
            'lng' => $incident->longitude,
            'time' => $incident->reported_at->format('H:i'),
            'photo' => $incident->hasPhoto() ? route('admin.incidents.photo', $incident) : null,
        ];
    }
}
