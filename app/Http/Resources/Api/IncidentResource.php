<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Incident */
class IncidentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'type_label' => $this->type_label,
            'note' => $this->note,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'reported_at' => ApiParts::instant($this->reported_at),
            // La foto no se baja desde la app: solo se dice si hay una (la ve quien administra, desde el panel).
            'has_photo' => $this->hasPhoto(),
        ];
    }
}
