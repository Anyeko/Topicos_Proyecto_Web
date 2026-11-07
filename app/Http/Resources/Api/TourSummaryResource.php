<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un recorrido finalizado en el historial. Necesita cargada la programación con su zona y su vehículo.
 *
 * @mixin \App\Models\Tour
 */
class TourSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'programming_id' => $this->programming_id,
            'date' => $this->programming->date->toDateString(),
            'started_at' => ApiParts::instant($this->started_at),
            'finished_at' => ApiParts::instant($this->finished_at),
            'zone' => ApiParts::zone($this->programming->zone),
            'vehicle' => ApiParts::vehicle($this->programming->vehicle),
            'distance_m' => (int) $this->distance_m,
            'duration_s' => $this->durationSeconds() ?? 0,
            'status' => 'completado',
        ];
    }
}
