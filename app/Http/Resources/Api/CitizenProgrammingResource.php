<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una programación de la zona del ciudadano. En el listado solo trae la fecha, el turno y cómo va el recorrido; el detalle suma el
 * vehículo y el perímetro de la zona (nunca el nombre del conductor ni de los ayudantes: son datos del personal). Necesita cargados la
 * zona (con distrito y provincia), el turno y el recorrido con sus pausas; el detalle, además, el vehículo y las coordenadas de la zona.
 *
 * El turno se muestra como un rango («de 06:00 a 14:00») y no como una hora de paso: el camión no pasa a una hora exacta y no se le puede
 * prometer al vecino algo que probablemente no se cumpla.
 *
 * @mixin \App\Models\Programming
 */
class CitizenProgrammingResource extends JsonResource
{
    public function __construct($resource, private readonly bool $detail = false)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $tour = $this->tour;

        $data = [
            'id' => $this->id,
            'date' => $this->date->toDateString(),
            'status' => $this->status,
            'schedule' => ApiParts::schedule($this->schedule),
            'zone' => ApiParts::zone($this->zone, $this->detail, $this->detail),
            // Cómo va el recorrido de ese día: running (en ruta), paused, finished; sin «tour» todavía no salió.
            'tour' => $tour ? [
                'id' => $tour->id,
                'state' => $tour->state(),
                'started_at' => ApiParts::instant($tour->started_at),
                'finished_at' => ApiParts::instant($tour->finished_at),
            ] : null,
        ];

        if ($this->detail) {
            $data['vehicle'] = ApiParts::vehicle($this->vehicle);
        }

        return $data;
    }
}
