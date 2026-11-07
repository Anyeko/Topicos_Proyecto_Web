<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Tour */
class TourResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'programming_id' => $this->programming_id,
            'started_at' => ApiParts::instant($this->started_at),
            'finished_at' => ApiParts::instant($this->finished_at),
            'observation' => $this->observation,
            'distance_m' => (int) $this->distance_m,
        ];
    }
}
