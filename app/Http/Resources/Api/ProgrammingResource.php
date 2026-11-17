<?php

namespace App\Http\Resources\Api;

use App\Support\TourRules;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Programación del conductor. Necesita cargados la zona (con distrito y provincia), el turno, el vehículo, el conductor, los
 * ayudantes y el recorrido. Con $presence trae la asistencia de cada persona; sin ella (día futuro) todos figuran sin asistencia.
 *
 * @mixin \App\Models\Programming
 */
class ProgrammingResource extends JsonResource
{
    /**
     * @param  array<int, array{state: string, time: string|null}>|null  $presence
     * @param  bool  $withPolygon  Incluye el perímetro de la zona (necesita `zone.coords` cargado); solo la programación de hoy lo pide.
     */
    public function __construct($resource, private readonly ?array $presence = null, private readonly bool $withPolygon = false)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $state = TourRules::startState($this->resource, $this->presence ?? [], $this->tour);

        // Solo el conductor de la programación la inicia: para un ayudante nunca se puede (la app no le ofrece el botón).
        if ($request->user()?->id !== $this->driver_id && $state['can_start']) {
            $state['can_start'] = false;
            $state['blocked_reason'] = 'Solo el conductor inicia el recorrido.';
        }

        return [
            'id' => $this->id,
            'date' => $this->date->toDateString(),
            'status' => $this->status,
            'zone' => ApiParts::zone($this->zone, $this->withPolygon),
            'vehicle' => ApiParts::vehicle($this->vehicle),
            'schedule' => ApiParts::schedule($this->schedule),
            'crew' => ApiParts::crew($this->resource, $request->user()?->id, $this->presence ?? []),
            'all_present' => $state['all_present'],
            'can_start' => $state['can_start'],
            'blocked_reason' => $state['blocked_reason'],
            'tour' => $this->tour ? new TourResource($this->tour) : null,
        ];
    }
}
