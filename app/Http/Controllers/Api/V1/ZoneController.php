<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\ApiParts;
use App\Models\Zone;
use Illuminate\Http\JsonResponse;

/**
 * Las zonas de recolección que puede elegir un vecino al registrarse (y al cambiar de zona después). Es pública porque el registro ocurre
 * antes de tener sesión. Cada zona trae su perímetro: la app lo dibuja en el mapa y, con la ubicación del teléfono, averigua en cuál de
 * ellas está el vecino (los vecinos que se registran desde otro lugar la eligen a mano de la lista).
 */
class ZoneController extends Controller
{
    public function index(): JsonResponse
    {
        $zones = Zone::query()
            ->where('status', true)
            ->with(['district', 'province', 'coords'])
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $zones->map(fn (Zone $zone) => ApiParts::zone($zone, true, true))->values()]);
    }
}
