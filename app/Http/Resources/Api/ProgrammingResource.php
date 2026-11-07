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
    /** @param  array<int, array{state: string, time: string|null}>|null  $presence */
    public function __construct($resource, private readonly ?array $presence = null)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $state = TourRules::startState($this->resource, $this->presence ?? [], $this->tour);

        return [
            'id' => $this->id,
            'date' => $this->date->toDateString(),
            'status' => $this->status,
            'zone' => ApiParts::zone($this->zone),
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
