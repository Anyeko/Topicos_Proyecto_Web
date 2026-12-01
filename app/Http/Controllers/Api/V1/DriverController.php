<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Programming;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DriverController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Programming::with(['zone.coords', 'schedule', 'vehicle', 'driver', 'assistants.usertype'])
            ->where('driver_id', $request->user()->id);
        $query->when($request->filled('from'), fn ($q) => $q->whereDate('date', '>=', $request->date('from')));
        $query->when($request->filled('to'), fn ($q) => $q->whereDate('date', '<=', $request->date('to')));
        $query->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')));
        $rows = $query->orderByDesc('date')->orderBy('id')->paginate(min($request->integer('per_page', 20), 50));
        return response()->json(['data' => $rows->getCollection()->map(fn (Programming $p) => $this->programming($p)), 'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()]]);
    }

    public function today(Request $request): JsonResponse
    {
        $p = Programming::with(['zone.coords', 'schedule', 'vehicle', 'driver', 'assistants.usertype'])
            ->where('driver_id', $request->user()->id)->whereDate('date', now()->toDateString())->first();
        return response()->json(['data' => $p ? $this->programming($p) : null]);
    }

    public function show(Request $request, Programming $programming): JsonResponse
    {
        abort_unless($programming->driver_id === $request->user()->id, 404);
        return response()->json(['data' => $this->programming($programming->load(['zone.coords', 'schedule', 'vehicle', 'driver', 'assistants.usertype']))]);
    }

    public function attendance(Request $request, Programming $programming): JsonResponse
    {
        abort_unless($programming->driver_id === $request->user()->id, 404);
        $programming->load(['driver.usertype', 'assistants.usertype', 'schedule']);
        $crew = $programming->crew();
        $presence = Attendance::presenceOn($programming->date, $crew->pluck('id')->all(), $programming->schedule);
        $people = $crew->values()->map(fn ($person, $i) => ['id' => $person->id, 'name' => $person->full_name, 'role' => $i === 0 ? 'Conductor' : 'Ayudante', 'presence' => $presence[$person->id] ?? ['state' => 'none', 'time' => null, 'since' => null]])->all();
        return response()->json(['data' => ['can_start' => collect($people)->every(fn ($p) => $p['presence']['state'] === 'in'), 'crew' => $people]]);
    }

    private function programming(Programming $p): array
    {
        return ['id' => $p->id, 'date' => $p->date->toDateString(), 'status' => $p->status, 'zone' => ['id' => $p->zone->id, 'name' => $p->zone->name, 'points' => $p->zone->points()], 'schedule' => ['id' => $p->schedule->id, 'name' => $p->schedule->name, 'start' => $p->schedule->time_start, 'end' => $p->schedule->time_end], 'vehicle' => ['id' => $p->vehicle->id, 'name' => $p->vehicle->name, 'plate' => $p->vehicle->plate], 'driver' => ['id' => $p->driver->id, 'name' => $p->driver->full_name], 'assistants' => $p->assistants->map(fn ($a) => ['id' => $a->id, 'name' => $a->full_name])->values(), 'notes' => $p->notes];
    }
}
