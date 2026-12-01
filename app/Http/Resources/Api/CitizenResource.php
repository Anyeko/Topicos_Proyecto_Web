<?php

namespace App\Http\Resources\Api;

use App\Support\Push\PushNotifier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * El ciudadano que tiene la sesión abierta en la app. Con la zona cargada (con distrito y provincia) trae sus datos; sin zona
 * («zone» null) la app le pide elegir una.
 *
 * @mixin \App\Models\Citizen
 */
class CitizenResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'dni' => $this->dni,
            'name' => $this->name,
            'lastname' => $this->lastname,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'zone' => $this->zone ? ApiParts::zone($this->zone, false, true) : null,
            // El tema de Firebase de su zona (la app lo suscribe para recibir los avisos de la zona); null si todavía no tiene zona.
            'push_topic' => $this->zone_id ? PushNotifier::zoneTopic($this->zone_id) : null,
        ];
    }
}
