<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Programming;
use App\Models\RoutePoint;
use App\Models\RouteSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RouteController extends Controller
{
    public function start(Request $request, Programming $programming): JsonResponse
    {
        abort_unless($programming->driver_id === $request->user()->id, 404);
        if ($programming->date->toDateString() !== now()->toDateString()) return response()->json(['message' => 'Solo se puede iniciar el recorrido de hoy.'], 422);
        if ($programming->status === Programming::FINISHED) return response()->json(['message' => 'La programación ya fue finalizada.'], 422);
        $crew = $programming->load(['driver', 'assistants', 'schedule'])->crew();
        $presence = Attendance::presenceOn($programming->date, $crew->pluck('id')->all(), $programming->schedule);
        if (! $crew->every(fn ($p) => ($presence[$p->id]['state'] ?? 'none') === 'in')) return response()->json(['message' => 'Todo el personal debe estar presente antes de iniciar el recorrido.'], 422);
        $route = RouteSession::where('programming_id', $programming->id)->first();
        if ($route?->status === RouteSession::IN_PROGRESS) return response()->json(['data' => $route->load('points'), 'message' => 'El recorrido ya está en curso.']);
        if ($route?->status === RouteSession::COMPLETED) return response()->json(['message' => 'La programación ya tiene un recorrido finalizado.'], 422);
        $data = $request->validate(['latitude' => ['nullable', 'numeric', 'between:-90,90'], 'longitude' => ['nullable', 'numeric', 'between:-180,180']]);
        $route = RouteSession::create(['programming_id' => $programming->id, 'status' => RouteSession::IN_PROGRESS, 'started_at' => now(), 'start_latitude' => $data['latitude'] ?? null, 'start_longitude' => $data['longitude'] ?? null]);
        return response()->json(['data' => $route->load('points')], 201);
    }

    public function current(Request $request): JsonResponse
    {
        $route = RouteSession::with(['programming.zone', 'programming.vehicle', 'programming.schedule', 'points'])->whereHas('programming', fn ($q) => $q->where('driver_id', $request->user()->id))->where('status', RouteSession::IN_PROGRESS)->latest('started_at')->first();
        return response()->json(['data' => $route]);
    }

    public function points(Request $request, RouteSession $route): JsonResponse
    {
        $this->authorizeRoute($request, $route);
        abort_if($route->status !== RouteSession::IN_PROGRESS, 422, 'El recorrido ya está finalizado.');
        $data = $request->validate(['points' => ['required', 'array', 'max:500'], 'points.*.recorded_at' => ['required', 'date'], 'points.*.latitude' => ['required', 'numeric', 'between:-90,90'], 'points.*.longitude' => ['required', 'numeric', 'between:-180,180'], 'points.*.accuracy' => ['nullable', 'numeric', 'min:0'], 'points.*.speed' => ['nullable', 'numeric', 'min:0'], 'points.*.heading' => ['nullable', 'numeric', 'between:0,360'], 'points.*.sequence' => ['required', 'integer', 'min:0']]);
        DB::transaction(fn () => collect($data['points'])->each(fn ($point) => RoutePoint::updateOrCreate(['route_session_id' => $route->id, 'sequence' => $point['sequence']], ['recorded_at' => $point['recorded_at'], 'latitude' => $point['latitude'], 'longitude' => $point['longitude'], 'accuracy' => $point['accuracy'] ?? null, 'speed' => $point['speed'] ?? null, 'heading' => $point['heading'] ?? null])));
        return response()->json(['data' => ['accepted' => count($data['points']), 'last_sequence' => $route->points()->max('sequence')] ]);
    }

    public function finish(Request $request, RouteSession $route): JsonResponse
    {
        $this->authorizeRoute($request, $route);
        abort_if($route->status !== RouteSession::IN_PROGRESS, 422, 'El recorrido ya está finalizado.');
        $data = $request->validate(['observation' => ['required', 'string', 'max:500'], 'latitude' => ['nullable', 'numeric', 'between:-90,90'], 'longitude' => ['nullable', 'numeric', 'between:-180,180']]);
        DB::transaction(function () use ($route, $data) {
            $route->update(['status' => RouteSession::COMPLETED, 'finished_at' => now(), 'observation' => $data['observation'], 'end_latitude' => $data['latitude'] ?? null, 'end_longitude' => $data['longitude'] ?? null]);
            $route->programming()->update(['status' => Programming::FINISHED, 'finished_at' => now(), 'notes' => $data['observation']]);
        });
        return response()->json(['data' => $route->fresh()->load('points')]);
    }

    public function index(Request $request): JsonResponse
    {
        $routes = RouteSession::with(['programming.zone', 'programming.vehicle', 'programming.schedule'])->whereHas('programming', fn ($q) => $q->where('driver_id', $request->user()->id))->where('status', RouteSession::COMPLETED)->latest('finished_at')->paginate(min($request->integer('per_page', 20), 50));
        return response()->json(['data' => $routes->getCollection(), 'meta' => ['current_page' => $routes->currentPage(), 'last_page' => $routes->lastPage(), 'total' => $routes->total()]]);
    }

    public function show(Request $request, RouteSession $route): JsonResponse { $this->authorizeRoute($request, $route); return response()->json(['data' => $route->load(['programming.zone', 'programming.vehicle', 'programming.schedule', 'points'])]); }
    private function authorizeRoute(Request $request, RouteSession $route): void { abort_unless($route->load('programming')->programming->driver_id === $request->user()->id, 404); }
}
