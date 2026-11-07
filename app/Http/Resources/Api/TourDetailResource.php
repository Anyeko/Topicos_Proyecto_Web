<?php

namespace App\Http\Resources\Api;

use App\Models\TourPause;
use App\Support\ZoneCoverage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Detalle de un recorrido: la programación a la que pertenece (con su personal) y todos los puntos de la ruta en el orden en
 * que se capturaron. Necesita cargados la programación (zona con sus coordenadas, vehículo, turno, conductor, ayudantes) y los puntos.
 *
 * @mixin \App\Models\Tour
 */
class TourDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $programming = $this->programming;

        return [
            'id' => $this->id,
            'programming_id' => $this->programming_id,
            'date' => $programming->date->toDateString(),
            'started_at' => ApiParts::instant($this->started_at),
            'finished_at' => ApiParts::instant($this->finished_at),
            'zone' => ApiParts::zone($programming->zone, true),
            'vehicle' => ApiParts::vehicle($programming->vehicle),
            'schedule' => ApiParts::schedule($programming->schedule),
            'crew' => ApiParts::crew($programming, $request->user()?->id),
            'observation' => $this->observation,
            'distance_m' => (int) $this->distance_m,
            'duration_s' => $this->durationSeconds() ?? 0,
            'paused_s' => $this->pausedSeconds(),
            'moving_s' => $this->movingSeconds(),
            // Cuánto del recorrido se hizo dentro de la zona (null si la zona no está dibujada o no hay puntos).
            'inside_zone_pct' => ZoneCoverage::percent($this->resource),
            'pauses' => $this->pauses->map(fn (TourPause $pause) => [
                'reason' => $pause->reason,
                'reason_label' => $pause->reason_label,
                'started_at' => ApiParts::instant($pause->started_at),
                'ended_at' => ApiParts::instant($pause->ended_at),
                'seconds' => $pause->seconds(),
            ])->all(),
            'incidents' => IncidentResource::collection($this->incidents)->resolve($request),
            'status' => $this->isFinished() ? 'completado' : 'en_curso',
            'points' => $this->points->map(fn ($point) => [
                'latitude' => $point->latitude,
                'longitude' => $point->longitude,
                'accuracy' => $point->accuracy,
                'speed' => $point->speed,
                'recorded_at' => ApiParts::instant($point->recorded_at),
            ])->all(),
        ];
    }
}
