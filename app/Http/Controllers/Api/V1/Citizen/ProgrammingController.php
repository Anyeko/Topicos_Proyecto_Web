<?php

namespace App\Http\Controllers\Api\V1\Citizen;

use App\Http\Controllers\Api\V1\Concerns\RefusesRequests;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\CitizenProgrammingResource;
use App\Models\Citizen;
use App\Models\Programming;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Las programaciones de la zona del ciudadano: cuándo pasa el camión (por turno) y cómo va el recorrido de cada día. */
class ProgrammingController extends Controller
{
    use RefusesRequests;

    public const NO_ZONE = 'Elija la zona donde vive para ver sus programaciones.';

    /** Las programaciones de un mes (el actual por defecto) de la zona del ciudadano, de la más próxima a la más lejana. */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m']], [], ['month' => 'mes']);

        $citizen = $this->citizen($request);
        $month = Carbon::createFromFormat('!Y-m', $request->query('month', now()->format('Y-m')));

        $programmings = Programming::query()
            ->where('zone_id', $citizen->zone_id)
            ->whereDate('date', '>=', $month->copy()->startOfMonth()->toDateString())
            ->whereDate('date', '<=', $month->copy()->endOfMonth()->toDateString())
            ->with(['zone.district', 'zone.province', 'schedule', 'tour.pauses'])
            ->orderBy('date')->orderBy('schedule_id')->orderBy('id')
            ->get();

        return response()->json(['data' => $programmings->map(
            fn (Programming $programming) => (new CitizenProgrammingResource($programming))->resolve($request),
        )->values()]);
    }

    /** El detalle de una programación de su zona (la de otra zona responde como si no existiera). */
    public function show(Request $request, int $id): JsonResponse
    {
        $citizen = $this->citizen($request);

        $programming = Programming::query()
            ->where('zone_id', $citizen->zone_id)
            ->with(['zone.district', 'zone.province', 'zone.coords', 'schedule', 'vehicle', 'driver', 'assistants', 'tour.pauses'])
            ->findOrFail($id);

        return response()->json(['data' => (new CitizenProgrammingResource($programming, detail: true))->resolve($request)]);
    }

    /** El ciudadano con la sesión abierta; sin zona no hay nada que mostrar. */
    private function citizen(Request $request): Citizen
    {
        /** @var Citizen $citizen */
        $citizen = $request->user();

        $this->refuseIf($citizen->zone_id === null, self::NO_ZONE);

        return $citizen;
    }
}
