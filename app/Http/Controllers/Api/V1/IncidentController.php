<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\RefusesRequests;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\IncidentResource;
use App\Models\Incident;
use App\Models\Tour;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Incidencias que el conductor reporta durante su recorrido (con ubicación y, si quiere, una foto). */
class IncidentController extends Controller
{
    use RefusesRequests;

    /** Tamaño máximo de la foto: la app la reduce antes de enviarla (unos 300 KB), esto es solo un tope. */
    public const MAX_PHOTO_KB = 6144;

    /**
     * Guarda una incidencia del recorrido. Llega como formulario con archivo (multipart). La app genera un `client_uuid` por
     * reporte: si reintenta el envío porque se cortó la conexión, no se duplica (responde 200 con la que ya estaba).
     */
    public function store(Request $request, int $id): JsonResponse
    {
        $tour = Tour::where('driver_id', $request->user()->id)->findOrFail($id);

        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Incident::TYPES))],
            'note' => ['nullable', 'string', 'max:300'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'reported_at' => ['nullable', 'date'],
            'client_uuid' => ['nullable', 'uuid'],
            'photo' => ['nullable', 'image', 'mimes:jpeg,jpg,png', 'max:' . self::MAX_PHOTO_KB],
        ], [], [
            'type' => 'tipo',
            'note' => 'nota',
            'latitude' => 'latitud',
            'longitude' => 'longitud',
            'reported_at' => 'fecha y hora',
            'photo' => 'foto',
        ]);

        $this->refuseIf($tour->isFinished(), 'El recorrido ya fue finalizado.');

        if (! empty($data['client_uuid'])
            && ($existing = $tour->incidents()->where('client_uuid', $data['client_uuid'])->first())) {
            return response()->json(['data' => (new IncidentResource($existing))->resolve($request)]);
        }

        $incident = $tour->incidents()->create([
            'type' => $data['type'],
            'note' => isset($data['note']) ? (trim($data['note']) ?: null) : null,
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
            'client_uuid' => $data['client_uuid'] ?? null,
            'reported_at' => isset($data['reported_at'])
                ? Carbon::parse($data['reported_at'])->timezone(config('app.timezone'))
                : now(),
            // Disco privado: la foto no tiene dirección pública; el panel la entrega solo a quien tiene permiso.
            'photo_path' => $request->file('photo')?->store("incidents/{$tour->id}", 'local'),
        ]);

        return response()->json(['data' => (new IncidentResource($incident))->resolve($request)], 201);
    }
}
