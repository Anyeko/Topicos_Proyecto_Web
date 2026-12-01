<?php

namespace App\Console\Commands;

use App\Models\Citizen;
use App\Support\Push\FcmClient;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Comprueba la configuración de Firebase enviando una notificación de prueba a los teléfonos de un vecino: sirve para saber si todo
 * está bien puesto sin esperar a que salga un camión. Uso: `php artisan push:test vecino@correo.com`.
 */
class PushTest extends Command
{
    protected $signature = 'push:test {email : Correo del vecino (con la sesión abierta en la app) al que se le envía la prueba}';

    protected $description = 'Envía una notificación de prueba a los teléfonos de un vecino y dice si Firebase está bien configurado';

    public function handle(FcmClient $fcm): int
    {
        if (! $fcm->configured()) {
            $this->error('Firebase NO está configurado en este servidor: falta FCM_CREDENTIALS en el .env o el archivo no existe / no es una cuenta de servicio.');
            $this->line('Detalle en storage/logs/laravel.log (líneas «FCM:»). Después de cambiar el .env: php artisan config:clear');

            return self::FAILURE;
        }

        $this->info('Firebase configurado en el servidor.');

        $citizen = Citizen::where('email', Str::lower(trim((string) $this->argument('email'))))->first();

        if ($citizen === null) {
            $this->error('No hay un vecino con ese correo.');

            return self::FAILURE;
        }

        $devices = $citizen->deviceTokens()->get();

        if ($devices->isEmpty()) {
            $this->warn("{$citizen->full_name} no tiene teléfonos registrados: debe abrir la app con su sesión iniciada (y con Firebase configurado en la app).");

            return self::FAILURE;
        }

        $failed = 0;

        foreach ($devices as $device) {
            $result = $fcm->toToken($device->token, [
                'type' => 'truck_near',
                'title' => 'Prueba de ' . config('app.name'),
                'body' => 'Si ve este mensaje, las notificaciones funcionan.',
                'zone_id' => $citizen->zone_id ?? '',
            ]);

            if ($result === FcmClient::INVALID_TOKEN) {
                $device->delete();
            }

            $result === FcmClient::SENT ? $this->info("Teléfono #{$device->id}: enviado.") : $this->error("Teléfono #{$device->id}: {$result}.");
            $failed += $result === FcmClient::SENT ? 0 : 1;
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
