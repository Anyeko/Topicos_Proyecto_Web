<?php

namespace App\Http\Controllers\Api\V1\Citizen;

use App\Http\Controllers\Api\V1\Concerns\RefusesRequests;
use App\Http\Controllers\Controller;
use App\Models\Citizen;
use App\Models\DeviceToken;
use App\Models\TruckAlert;
use App\Support\Push\FcmClient;
use App\Support\Push\PushNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Notificaciones push del vecino (Firebase): registrar el teléfono donde recibirlas y el aviso «avísame cuando el camión se acerque».
 *
 * El servidor en línea (IIS) solo deja pasar GET, HEAD y POST a PHP, por eso «quitar» también se hace con POST.
 */
class PushController extends Controller
{
    use RefusesRequests;

    /**
     * Registra el identificador de Firebase del teléfono (la app lo envía al iniciar sesión y cada vez que Firebase lo renueva). Si ese
     * teléfono tenía la sesión de otra persona, pasa a esta. Responde el tema de su zona, que la app debe suscribir para recibir los
     * avisos de la zona (salió el camión, terminó el recorrido, cambió el horario).
     */
    public function register(Request $request): JsonResponse
    {
        /** @var Citizen $citizen */
        $citizen = $request->user();

        $data = $request->validate(['token' => ['required', 'string', 'min:20', 'max:512']], [], ['token' => 'identificador del teléfono']);

        DeviceToken::updateOrCreate(['token' => $data['token']], ['citizen_id' => $citizen->id, 'platform' => 'android']);

        return response()->json(['data' => [
            'topic' => $citizen->zone_id ? PushNotifier::zoneTopic($citizen->zone_id) : null,
            'enabled' => $this->enabled(),
        ]]);
    }

    /**
     * El vecino cerró sesión en ese teléfono: se olvida su identificador. Si no le queda ningún teléfono, también se borra su aviso de
     * cercanía (la casa no debe quedar guardada en el servidor sin una sesión que la use).
     */
    public function unregister(Request $request): JsonResponse
    {
        /** @var Citizen $citizen */
        $citizen = $request->user();

        $data = $request->validate(['token' => ['required', 'string', 'max:512']], [], ['token' => 'identificador del teléfono']);

        DeviceToken::where('citizen_id', $citizen->id)->where('token', $data['token'])->delete();

        if (! $citizen->deviceTokens()->exists()) {
            $citizen->truckAlert()->delete();
        }

        return response()->json(null, 204);
    }

    /** El aviso de cercanía del vecino (solo cuenta si lo activó hoy) y si el servidor puede enviar notificaciones. */
    public function showAlert(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->alertData($this->todaysAlert($request->user()))]);
    }

    /**
     * Activa (o reemplaza) el aviso para hoy: la casa del vecino y a cuántos metros quiere la notificación. La casa se redondea aquí
     * ({@see TruckAlert::HOME_DECIMALS}) sin importar lo que envíe la app.
     */
    public function storeAlert(Request $request): JsonResponse
    {
        /** @var Citizen $citizen */
        $citizen = $request->user();

        $this->refuseIf($citizen->zone_id === null, ProgrammingController::NO_ZONE);

        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_m' => ['required', 'integer', Rule::in(TruckAlert::RADIUS_OPTIONS)],
        ], [
            'radius_m.in' => 'Elija una de las distancias disponibles (' . implode(', ', TruckAlert::RADIUS_OPTIONS) . ' metros).',
        ], ['latitude' => 'latitud', 'longitude' => 'longitud', 'radius_m' => 'distancia']);

        $this->refuseIf(
            ! $citizen->deviceTokens()->exists(),
            'Active las notificaciones de la app para recibir el aviso.',
        );

        $alert = TruckAlert::updateOrCreate(['citizen_id' => $citizen->id], [
            'zone_id' => $citizen->zone_id,
            'latitude' => round((float) $data['latitude'], TruckAlert::HOME_DECIMALS),
            'longitude' => round((float) $data['longitude'], TruckAlert::HOME_DECIMALS),
            'radius_m' => (int) $data['radius_m'],
            'valid_on' => now()->toDateString(),
            // Se vuelve a medir desde cero: lo anterior no sirve para saber si el camión «se acerca».
            'last_distance_m' => null,
            'notified_at' => null,
        ]);

        return response()->json(['data' => $this->alertData($alert)], $alert->wasRecentlyCreated ? 201 : 200);
    }

    /** Quita el aviso (y con él la casa guardada). */
    public function destroyAlert(Request $request): JsonResponse
    {
        /** @var Citizen $citizen */
        $citizen = $request->user();

        $citizen->truckAlert()->delete();

        return response()->json(['data' => $this->alertData(null)]);
    }

    /** El aviso del vecino si todavía vale; el de un día anterior se borra. */
    private function todaysAlert(Citizen $citizen): ?TruckAlert
    {
        $alert = $citizen->truckAlert()->first();

        if ($alert !== null && ! $alert->isValidToday()) {
            $alert->delete();

            return null;
        }

        return $alert;
    }

    /** ¿Puede el servidor enviar notificaciones (hay credenciales de Firebase)? Si no, la app avisa que todavía no están disponibles. */
    private function enabled(): bool
    {
        return app(FcmClient::class)->configured();
    }

    private function alertData(?TruckAlert $alert): array
    {
        return [
            'active' => $alert !== null,
            'radius_m' => $alert?->radius_m,
            'valid_on' => $alert?->valid_on->toDateString(),
            'notified' => $alert?->notified_at !== null,
            'options' => TruckAlert::RADIUS_OPTIONS,
            'enabled' => $this->enabled(),
        ];
    }
}
