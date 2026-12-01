<?php

namespace Tests\Feature\Api;

use App\Models\Citizen;
use App\Models\DeviceToken;
use App\Models\Tour;
use App\Models\TourPoint;
use App\Models\TruckAlert;
use App\Support\Push\FcmClient;
use App\Support\Push\PushNotifier;
use App\Support\Push\TruckProximity;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

/**
 * Notificaciones push (Firebase) a la app del vecino: el envío por FCM, el registro de los teléfonos, los avisos por zona (salió el
 * camión, terminó, cambió el horario) y el aviso «se acerca el camión», que solo sale cuando el camión se ACERCA a la casa.
 *
 * Firebase se simula con Http::fake: nada sale a internet. «Hoy» es el lunes 1 de marzo de 2027 a las 06:00 (hora de Lima).
 */
class PushTest extends ApiTestCase
{
    private const TOKEN_A = 'token-del-telefono-a-0123456789abcdef';
    private const TOKEN_B = 'token-del-telefono-b-0123456789abcdef';

    /** Casa del vecino (ya redondeada) y puntos del camión sobre la misma calle, hacia el este. */
    private const HOME = [-6.759, -79.842];

    private string $credentialsFile = '';
    private string $publicKey = '';

    protected function setUp(): void
    {
        parent::setUp();

        // Lo que se manda «después de responder» sale en el acto, para poder comprobarlo.
        $this->withoutDefer();
    }

    protected function tearDown(): void
    {
        if ($this->credentialsFile !== '' && is_file($this->credentialsFile)) {
            File::delete($this->credentialsFile);
        }

        parent::tearDown();
    }

    // ---- Ayudas ----------------------------------------------------------------------------------------------------------

    private function asCitizen(Citizen $citizen): static
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($citizen, ['citizen']);

        return $this;
    }

    /** Vuelve a entrar al panel como administrador (la API no usa esa sesión). */
    private function asAdmin(): static
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin);

        return $this;
    }

    private function neighbor($group, array $overrides = []): Citizen
    {
        return Citizen::factory()->create(array_merge(['zone_id' => $group->zone_id], $overrides));
    }

    /** Una clave RSA de prueba (en memoria; no se guarda en el repositorio). Si este PHP no puede generarla, la prueba se omite. */
    private function newRsaKey(): \OpenSSLAsymmetricKey
    {
        $candidates = [null, getenv('OPENSSL_CONF') ?: null, dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf', '/etc/ssl/openssl.cnf'];

        foreach ($candidates as $config) {
            if ($config !== null && ! is_file($config)) {
                continue;
            }

            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA] + ($config ? ['config' => $config] : []));

            if ($key !== false) {
                $this->exportConfig = $config;

                return $key;
            }
        }

        $this->markTestSkipped('Este PHP no puede generar una clave RSA (falta openssl.cnf).');
    }

    private ?string $exportConfig = null;

    /** Deja configurada una cuenta de servicio de Firebase de mentira (con una clave generada al momento). */
    private function configureFcm(): void
    {
        $key = $this->newRsaKey();
        openssl_pkey_export($key, $pem, null, $this->exportConfig ? ['config' => $this->exportConfig] : []);
        $this->publicKey = openssl_pkey_get_details($key)['key'];

        $this->credentialsFile = storage_path('framework/testing-fcm-' . uniqid() . '.json');
        File::put($this->credentialsFile, json_encode([
            'type' => 'service_account',
            'project_id' => 'rsu-prueba',
            'client_email' => 'push@rsu-prueba.iam.gserviceaccount.com',
            'private_key' => $pem,
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ]));

        config(['services.fcm.credentials' => $this->credentialsFile, 'services.fcm.project_id' => null]);
        Cache::forget('fcm:access-token');
    }

    private function fakeGoogle(array $fcmResponse = ['name' => 'projects/rsu-prueba/messages/1'], int $fcmStatus = 200): void
    {
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.token-de-prueba', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => Http::response($fcmResponse, $fcmStatus),
        ]);
    }

    /** Los mensajes que se enviaron a Firebase (lo que va dentro de «message»). */
    private function sentMessages(): array
    {
        return Http::recorded(fn (Request $request) => str_contains($request->url(), 'fcm.googleapis.com'))
            ->map(fn (array $pair) => $pair[0]->data()['message'])->values()->all();
    }

    private function registerDevice(Citizen $citizen, string $token = self::TOKEN_A): void
    {
        $this->asCitizen($citizen)->postJson('/api/v1/citizen/devices', ['token' => $token])->assertOk();
    }

    private function activateAlert(Citizen $citizen, int $radius = 300, array $home = self::HOME): void
    {
        $this->asCitizen($citizen)->postJson('/api/v1/citizen/truck-alert', ['latitude' => $home[0], 'longitude' => $home[1], 'radius_m' => $radius])
            ->assertSuccessful();
    }

    /** Un recorrido en curso con la zona y el conductor de la programación de hoy. */
    private function runningTour($group): Tour
    {
        $programming = $this->programming($group);
        $this->attend($programming);

        return $this->tourOf($programming);
    }

    /** Un punto del camión a «$meters» metros al oeste de la casa (negativo = al este). */
    private function truckAt(float $meters): array
    {
        // 1 grado de longitud ≈ 110 450 m a esta latitud.
        return [self::HOME[0], self::HOME[1] - $meters / 110_450];
    }

    // ---- Envío por Firebase -----------------------------------------------------------------------------------------------

    public function test_without_credentials_nothing_is_sent_and_nothing_fails(): void
    {
        Http::fake();
        config(['services.fcm.credentials' => null]);

        $fcm = app(FcmClient::class);

        $this->assertFalse($fcm->configured());
        $this->assertSame(FcmClient::DISABLED, $fcm->toTopic('zona-1', ['type' => 'x']));
        $this->assertSame(FcmClient::DISABLED, $fcm->toToken(self::TOKEN_A, ['type' => 'x']));
        Http::assertNothingSent();
    }

    public function test_a_missing_or_broken_credentials_file_is_treated_as_not_configured(): void
    {
        Http::fake();

        config(['services.fcm.credentials' => 'storage/no-existe.json']);
        $this->assertFalse(app(FcmClient::class)->configured());

        $broken = storage_path('framework/testing-fcm-roto.json');
        File::put($broken, '{"hola":1}');
        config(['services.fcm.credentials' => $broken]);
        $this->assertFalse(app(FcmClient::class)->configured());
        File::delete($broken);

        Http::assertNothingSent();
    }

    public function test_it_asks_google_for_an_access_token_signed_with_the_service_account_and_sends_the_message(): void
    {
        $this->configureFcm();
        $this->fakeGoogle();

        $result = app(FcmClient::class)->toToken(self::TOKEN_A, ['type' => 'truck_near', 'zone_id' => 7, 'title' => 'Hola'], 300);

        $this->assertSame(FcmClient::SENT, $result);

        // 1) El token de acceso: un JWT RS256 firmado con la clave de la cuenta de servicio.
        Http::assertSent(function (Request $request) {
            if (! str_contains($request->url(), 'oauth2.googleapis.com')) {
                return false;
            }

            $assertion = $request->data()['assertion'] ?? '';
            [$header, $claims, $signature] = explode('.', $assertion);
            $decode = fn (string $part) => json_decode(base64_decode(strtr($part, '-_', '+/')), true);

            $valid = openssl_verify("{$header}.{$claims}", base64_decode(strtr($signature, '-_', '+/')), $this->publicKey, OPENSSL_ALGO_SHA256) === 1;

            return $request->data()['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer'
                && $valid
                && $decode($header)['alg'] === 'RS256'
                && $decode($claims)['iss'] === 'push@rsu-prueba.iam.gserviceaccount.com'
                && $decode($claims)['scope'] === 'https://www.googleapis.com/auth/firebase.messaging'
                && $decode($claims)['exp'] > $decode($claims)['iat'];
        });

        // 2) El mensaje: solo datos (todos en texto), prioridad alta y vencimiento corto.
        Http::assertSent(fn (Request $request) => $request->url() === 'https://fcm.googleapis.com/v1/projects/rsu-prueba/messages:send'
            && $request->hasHeader('Authorization', 'Bearer ya29.token-de-prueba')
            && $request->data() === ['message' => [
                'token' => self::TOKEN_A,
                'data' => ['type' => 'truck_near', 'zone_id' => '7', 'title' => 'Hola'],
                'android' => ['priority' => 'HIGH', 'ttl' => '300s'],
            ]]);
    }

    public function test_the_access_token_is_reused_between_messages(): void
    {
        $this->configureFcm();
        $this->fakeGoogle();

        $fcm = app(FcmClient::class);
        $fcm->toTopic('zona-1', ['type' => 'a']);
        $fcm->toTopic('zona-1', ['type' => 'b']);

        $this->assertCount(2, $this->sentMessages());
        $this->assertCount(1, Http::recorded(fn (Request $request) => str_contains($request->url(), 'oauth2.googleapis.com')));
    }

    public function test_an_expired_access_token_is_renewed_and_the_message_is_retried_once(): void
    {
        $this->configureFcm();
        Cache::put('fcm:access-token', 'vencido', now()->addMinutes(30));

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'nuevo', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => Http::sequence()->push(['error' => ['status' => 'UNAUTHENTICATED']], 401)->push(['name' => 'ok'], 200),
        ]);

        $this->assertSame(FcmClient::SENT, app(FcmClient::class)->toTopic('zona-1', ['type' => 'a']));

        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'fcm') && $request->hasHeader('Authorization', 'Bearer nuevo'));
    }

    public function test_a_phone_that_firebase_no_longer_knows_is_reported_as_an_invalid_token(): void
    {
        $this->configureFcm();
        $this->fakeGoogle(['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404);

        $this->assertSame(FcmClient::INVALID_TOKEN, app(FcmClient::class)->toToken(self::TOKEN_A, ['type' => 'x']));
    }

    public function test_other_firebase_errors_are_just_failures(): void
    {
        $this->configureFcm();
        $this->fakeGoogle(['error' => ['status' => 'INTERNAL']], 500);

        $this->assertSame(FcmClient::FAILED, app(FcmClient::class)->toToken(self::TOKEN_A, ['type' => 'x']));
        $this->assertSame(FcmClient::FAILED, app(FcmClient::class)->toTopic('zona-1', ['type' => 'x']));
    }

    public function test_no_internet_is_just_a_failure_and_never_an_exception(): void
    {
        $this->configureFcm();
        Http::fake(['*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('sin internet')]);

        $this->assertSame(FcmClient::FAILED, app(FcmClient::class)->toTopic('zona-1', ['type' => 'x']));

        // Y si el token de acceso ya estaba guardado pero Firebase no responde, igual.
        Cache::put('fcm:access-token', 'guardado', now()->addMinutes(30));
        $this->assertSame(FcmClient::FAILED, app(FcmClient::class)->toToken(self::TOKEN_A, ['type' => 'x']));
    }

    // ---- Registro de teléfonos ------------------------------------------------------------------------------------------

    public function test_the_phone_is_registered_and_the_app_is_told_the_topic_of_its_zone(): void
    {
        $group = $this->group();
        $citizen = $this->neighbor($group);

        $this->asCitizen($citizen)->postJson('/api/v1/citizen/devices', ['token' => self::TOKEN_A])->assertOk()
            ->assertJsonPath('data.topic', PushNotifier::zoneTopic($group->zone_id))
            ->assertJsonPath('data.enabled', false);

        $this->assertDatabaseHas('device_tokens', ['citizen_id' => $citizen->id, 'token' => self::TOKEN_A, 'platform' => 'android']);

        // Registrarlo otra vez (Firebase renueva el identificador a veces) no lo duplica.
        $this->postJson('/api/v1/citizen/devices', ['token' => self::TOKEN_A])->assertOk();
        $this->assertSame(1, DeviceToken::count());
    }

    public function test_the_registration_says_whether_the_server_can_send(): void
    {
        $this->configureFcm();
        $citizen = $this->neighbor($this->group());

        $this->asCitizen($citizen)->postJson('/api/v1/citizen/devices', ['token' => self::TOKEN_A])->assertOk()->assertJsonPath('data.enabled', true);
    }

    public function test_a_citizen_without_zone_gets_no_topic(): void
    {
        $this->group();

        $this->asCitizen(Citizen::factory()->create(['zone_id' => null]))->postJson('/api/v1/citizen/devices', ['token' => self::TOKEN_A])
            ->assertOk()->assertJsonPath('data.topic', null);
    }

    public function test_the_topic_never_reaches_real_neighbors_from_another_environment(): void
    {
        // En pruebas (o en una PC) el tema lleva el nombre del entorno; en producción va sin prefijo y se puede fijar con FCM_TOPIC_PREFIX.
        $this->assertSame('testing-zona-3', PushNotifier::zoneTopic(3));

        config(['services.fcm.topic_prefix' => '']);
        $this->assertSame('zona-3', PushNotifier::zoneTopic(3));

        config(['services.fcm.topic_prefix' => 'demo-']);
        $this->assertSame('demo-zona-3', PushNotifier::zoneTopic(3));
    }

    public function test_the_citizen_profile_includes_the_topic_so_the_app_can_follow_a_zone_change(): void
    {
        $group = $this->group();
        $south = $this->zone('Zona Sur');
        $citizen = $this->neighbor($group);

        $this->asCitizen($citizen)->getJson('/api/v1/citizen/me')->assertOk()->assertJsonPath('data.push_topic', PushNotifier::zoneTopic($group->zone_id));
        $this->postJson('/api/v1/citizen/me', ['zone_id' => $south->id])->assertOk()->assertJsonPath('data.push_topic', PushNotifier::zoneTopic($south->id));
    }

    public function test_a_phone_passes_to_the_next_person_who_signs_in_on_it(): void
    {
        $group = $this->group();
        $first = $this->neighbor($group);
        $second = $this->neighbor($group);

        $this->registerDevice($first);
        $this->registerDevice($second);

        $this->assertSame(1, DeviceToken::count());
        $this->assertSame($second->id, DeviceToken::first()->citizen_id);
    }

    public function test_the_token_is_validated_and_only_citizens_register_phones(): void
    {
        $group = $this->group();
        $this->asCitizen($this->neighbor($group))->postJson('/api/v1/citizen/devices', [])->assertStatus(422)->assertJsonValidationErrors('token');
        $this->postJson('/api/v1/citizen/devices', ['token' => 'corto'])->assertStatus(422);

        [, $driver] = $this->scheduledFor();
        $this->asDriver($driver)->postJson('/api/v1/citizen/devices', ['token' => self::TOKEN_A])->assertForbidden();
    }

    public function test_signing_out_forgets_the_phone_and_removes_the_alert_when_no_phone_is_left(): void
    {
        $citizen = $this->neighbor($this->group());
        $this->registerDevice($citizen, self::TOKEN_A);
        $this->registerDevice($citizen, self::TOKEN_B);
        $this->activateAlert($citizen);

        // Cierra sesión en un teléfono: queda el otro, y el aviso sigue.
        $this->postJson('/api/v1/citizen/devices/unregister', ['token' => self::TOKEN_A])->assertNoContent();
        $this->assertSame([self::TOKEN_B], DeviceToken::pluck('token')->all());
        $this->assertSame(1, TruckAlert::count());

        // Cierra sesión en el último: ya no hay a dónde avisar, la casa se borra.
        $this->postJson('/api/v1/citizen/devices/unregister', ['token' => self::TOKEN_B])->assertNoContent();
        $this->assertSame(0, DeviceToken::count());
        $this->assertSame(0, TruckAlert::count());
    }

    public function test_a_citizen_cannot_unregister_the_phone_of_another(): void
    {
        $group = $this->group();
        $owner = $this->neighbor($group);
        $this->registerDevice($owner);

        $this->asCitizen($this->neighbor($group))->postJson('/api/v1/citizen/devices/unregister', ['token' => self::TOKEN_A])->assertNoContent();

        $this->assertSame(1, DeviceToken::count());
    }

    // ---- «Avísame cuando se acerque» (la casa y la distancia) --------------------------------------------------------

    public function test_the_alert_stores_the_home_rounded_and_the_distance(): void
    {
        $group = $this->group();
        $citizen = $this->neighbor($group);
        $this->registerDevice($citizen);

        $this->postJson('/api/v1/citizen/truck-alert', ['latitude' => -6.75912345, 'longitude' => -79.84198765, 'radius_m' => 300])
            ->assertCreated()
            ->assertJsonPath('data.active', true)
            ->assertJsonPath('data.radius_m', 300)
            ->assertJsonPath('data.valid_on', self::MONDAY)
            ->assertJsonPath('data.notified', false)
            ->assertJsonPath('data.options', [200, 300, 500, 1000]);

        $alert = TruckAlert::first();
        $this->assertSame($citizen->id, $alert->citizen_id);
        $this->assertSame($group->zone_id, $alert->zone_id);
        // La casa exacta nunca se guarda: se redondea a unos 100 m.
        $this->assertEqualsWithDelta(-6.759, $alert->latitude, 0.0000001);
        $this->assertEqualsWithDelta(-79.842, $alert->longitude, 0.0000001);
        $this->assertNull($alert->last_distance_m);
    }

    public function test_activating_the_alert_again_replaces_it_and_starts_measuring_from_scratch(): void
    {
        $citizen = $this->neighbor($this->group());
        $this->registerDevice($citizen);
        $this->activateAlert($citizen, 300);
        TruckAlert::first()->update(['last_distance_m' => 250, 'notified_at' => now()]);

        $this->postJson('/api/v1/citizen/truck-alert', ['latitude' => -6.76, 'longitude' => -79.85, 'radius_m' => 500])->assertOk();

        $this->assertSame(1, TruckAlert::count());
        $alert = TruckAlert::first();
        $this->assertSame(500, $alert->radius_m);
        $this->assertNull($alert->last_distance_m);
        $this->assertNull($alert->notified_at);
    }

    public function test_the_alert_needs_a_valid_distance_a_zone_and_a_registered_phone(): void
    {
        $group = $this->group();
        $citizen = $this->neighbor($group);

        // Sin teléfono registrado no hay a dónde avisar.
        $this->asCitizen($citizen)->postJson('/api/v1/citizen/truck-alert', ['latitude' => -6.759, 'longitude' => -79.842, 'radius_m' => 300])
            ->assertStatus(422)->assertJsonPath('message', 'Active las notificaciones de la app para recibir el aviso.');

        $this->registerDevice($citizen);

        // La distancia es una de las opciones (la casa se guarda con unos 100 m de margen: menos de 200 m no tiene sentido).
        foreach ([100, 250, 0, 5000] as $radius) {
            $this->postJson('/api/v1/citizen/truck-alert', ['latitude' => -6.759, 'longitude' => -79.842, 'radius_m' => $radius])
                ->assertStatus(422)->assertJsonValidationErrors('radius_m');
        }
        $this->postJson('/api/v1/citizen/truck-alert', ['latitude' => 120, 'longitude' => -79.842, 'radius_m' => 300])->assertStatus(422)->assertJsonValidationErrors('latitude');
        $this->postJson('/api/v1/citizen/truck-alert', ['radius_m' => 300])->assertStatus(422)->assertJsonValidationErrors(['latitude', 'longitude']);

        $this->assertSame(0, TruckAlert::count());

        // Sin zona tampoco.
        $noZone = Citizen::factory()->create(['zone_id' => null]);
        $this->registerDevice($noZone, self::TOKEN_B);
        $this->postJson('/api/v1/citizen/truck-alert', ['latitude' => -6.759, 'longitude' => -79.842, 'radius_m' => 300])->assertStatus(422);
    }

    public function test_the_alert_can_be_read_and_cancelled(): void
    {
        $citizen = $this->neighbor($this->group());
        $this->registerDevice($citizen);

        $this->getJson('/api/v1/citizen/truck-alert')->assertOk()->assertJsonPath('data.active', false)->assertJsonPath('data.radius_m', null);

        $this->activateAlert($citizen, 500);
        $this->getJson('/api/v1/citizen/truck-alert')->assertOk()->assertJsonPath('data.active', true)->assertJsonPath('data.radius_m', 500);

        $this->postJson('/api/v1/citizen/truck-alert/cancel')->assertOk()->assertJsonPath('data.active', false);
        $this->assertSame(0, TruckAlert::count());
    }

    public function test_the_alert_of_a_previous_day_no_longer_counts(): void
    {
        $citizen = $this->neighbor($this->group());
        $this->registerDevice($citizen);
        $this->activateAlert($citizen);

        $this->travel(1)->day();

        $this->getJson('/api/v1/citizen/truck-alert')->assertOk()->assertJsonPath('data.active', false);
        $this->assertSame(0, TruckAlert::count());
    }

    public function test_the_alert_is_removed_when_the_neighbor_changes_zone_or_signs_out(): void
    {
        $group = $this->group();
        $south = $this->zone('Zona Sur');
        $citizen = $this->neighbor($group);
        $this->registerDevice($citizen);

        $this->activateAlert($citizen);
        $this->postJson('/api/v1/citizen/me', ['zone_id' => $south->id])->assertOk();
        $this->assertSame(0, TruckAlert::count(), 'Al cambiar de zona la casa anterior ya no sirve');

        // Cambiar solo el nombre no la toca.
        $this->activateAlert($citizen);
        $this->postJson('/api/v1/citizen/me', ['name' => 'Rosa'])->assertOk();
        $this->assertSame(1, TruckAlert::count());

        // Cerrar sesión la borra (el token de la sesión, no uno de prueba: se entra de verdad).
        $login = $this->postJson('/api/v1/login', ['email' => $citizen->email, 'password' => 'password'])->assertOk()->json('token');
        $this->app['auth']->forgetGuards();
        $this->withToken($login)->postJson('/api/v1/logout')->assertNoContent();
        $this->assertSame(0, TruckAlert::count());
    }

    public function test_another_citizen_never_sees_or_changes_the_alert_of_a_neighbor(): void
    {
        $group = $this->group();
        $mine = $this->neighbor($group);
        $other = $this->neighbor($group);
        $this->registerDevice($mine);
        $this->registerDevice($other, self::TOKEN_B);
        $this->activateAlert($mine, 500);

        $this->asCitizen($other)->getJson('/api/v1/citizen/truck-alert')->assertOk()->assertJsonPath('data.active', false);
        $this->postJson('/api/v1/citizen/truck-alert/cancel')->assertOk();

        $this->assertSame(1, TruckAlert::where('citizen_id', $mine->id)->count());
    }

    // ---- Cuándo se avisa: solo si se ACERCA ---------------------------------------------------------------------------

    public function test_it_notifies_only_when_the_truck_is_inside_the_distance_and_getting_closer(): void
    {
        // Sin medición anterior solo sirve de referencia.
        $this->assertFalse(TruckProximity::shouldNotify(null, 100, 300));
        // Dentro de la distancia y más cerca que antes: avisa.
        $this->assertTrue(TruckProximity::shouldNotify(400, 290, 300));
        $this->assertTrue(TruckProximity::shouldNotify(120, 60, 300), 'Si ya estaba dentro y sigue acercándose, también');
        // Dentro, pero se aleja o no se mueve (o el GPS solo tiembla unos metros): no avisa.
        $this->assertFalse(TruckProximity::shouldNotify(100, 180, 300));
        $this->assertFalse(TruckProximity::shouldNotify(200, 200, 300));
        $this->assertFalse(TruckProximity::shouldNotify(200, 197, 300));
        // Se acerca pero todavía fuera de la distancia elegida: no avisa.
        $this->assertFalse(TruckProximity::shouldNotify(900, 600, 300));
        // En el borde exacto.
        $this->assertTrue(TruckProximity::shouldNotify(500, 300, 300));
        $this->assertFalse(TruckProximity::shouldNotify(500, 301, 300));
    }

    public function test_the_neighbor_is_notified_once_when_the_truck_approaches_the_house(): void
    {
        $this->configureFcm();
        $this->fakeGoogle();
        $group = $this->group();
        $citizen = $this->neighbor($group);
        $this->registerDevice($citizen);
        $this->activateAlert($citizen, 300);
        $tour = $this->runningTour($group);

        // El camión viene desde 900 m: lejos, dentro del cuadro de revisión pero fuera de la distancia elegida.
        foreach ([900, 700, 500, 350] as $meters) {
            $this->assertSame(0, TruckProximity::check($tour, ...$this->truckAt($meters)));
        }
        $this->assertSame([], $this->sentMessages());

        // Cruza los 300 m acercándose: avisa.
        $this->assertSame(1, TruckProximity::check($tour, ...$this->truckAt(280)));

        $messages = $this->sentMessages();
        $this->assertCount(1, $messages);
        $this->assertSame(self::TOKEN_A, $messages[0]['token']);
        $this->assertSame('truck_near', $messages[0]['data']['type']);
        $this->assertSame('El camión se acerca', $messages[0]['data']['title']);
        $this->assertSame('280', $messages[0]['data']['distance_m']);
        $this->assertStringContainsString('se acerca', $messages[0]['data']['body']);
        $this->assertStringContainsString('280 m', $messages[0]['data']['body']);
        $this->assertSame('300s', $messages[0]['android']['ttl']);
        $this->assertNotNull(TruckAlert::first()->notified_at);

        // Sigue acercándose: no vuelve a avisar (una sola vez).
        $this->assertSame(0, TruckProximity::check($tour, ...$this->truckAt(150)));
        $this->assertSame(0, TruckProximity::check($tour, ...$this->truckAt(40)));
        $this->assertCount(1, $this->sentMessages());
    }

    public function test_a_truck_that_passes_by_and_moves_away_does_not_notify(): void
    {
        $this->configureFcm();
        $this->fakeGoogle();
        $group = $this->group();
        $citizen = $this->neighbor($group);
        $this->registerDevice($citizen);
        $this->activateAlert($citizen, 300);
        $tour = $this->runningTour($group);

        // El camión aparece ya dentro de los 300 m pero ALEJÁNDOSE (pasó por una calle paralela y sigue de largo).
        foreach ([200, 230, 270, 330, 420] as $meters) {
            $this->assertSame(0, TruckProximity::check($tour, ...$this->truckAt($meters)));
        }

        $this->assertSame([], $this->sentMessages());
        $this->assertNull(TruckAlert::first()->notified_at);
        $this->assertSame(420, TruckAlert::first()->last_distance_m);
    }

    public function test_the_first_reading_only_sets_the_reference_even_if_it_is_inside_the_distance(): void
    {
        $this->configureFcm();
        $this->fakeGoogle();
        $group = $this->group();
        $citizen = $this->neighbor($group);
        $this->registerDevice($citizen);
        $this->activateAlert($citizen, 500);
        $tour = $this->runningTour($group);

        $this->assertSame(0, TruckProximity::check($tour, ...$this->truckAt(300)));
        $this->assertSame([], $this->sentMessages());

        // La segunda lectura sí se acerca: avisa.
        $this->assertSame(1, TruckProximity::check($tour, ...$this->truckAt(240)));
    }

    public function test_only_the_neighbors_of_the_zone_with_an_alert_for_today_are_considered(): void
    {
        $this->configureFcm();
        $this->fakeGoogle();
        $group = $this->group();
        $other = $this->group(['zone_id' => $this->zone('Zona Sur')->id, 'vehicle_id' => $this->vehicle()->id]);

        $mine = $this->neighbor($group);
        $foreign = $this->neighbor($other);
        $yesterday = $this->neighbor($group);
        $far = $this->neighbor($group);
        foreach ([[$mine, self::TOKEN_A], [$foreign, self::TOKEN_B], [$yesterday, self::TOKEN_B . '-ayer'], [$far, self::TOKEN_B . '-lejos']] as [$citizen, $token]) {
            $this->registerDevice($citizen, $token);
        }
        $this->activateAlert($mine, 300);
        $this->activateAlert($foreign, 300);
        $this->activateAlert($yesterday, 300);
        $this->activateAlert($far, 300, [-6.80, -79.90]); // a varios km del recorrido
        TruckAlert::where('citizen_id', $yesterday->id)->update(['valid_on' => '2027-02-28']);

        $tour = $this->runningTour($group);
        foreach ([500, 400, 280] as $meters) {
            TruckProximity::check($tour, ...$this->truckAt($meters));
        }

        $messages = $this->sentMessages();
        $this->assertCount(1, $messages);
        $this->assertSame(self::TOKEN_A, $messages[0]['token']);
        // El de la casa lejana ni siquiera se midió (fuera del cuadro de revisión).
        $this->assertNull(TruckAlert::where('citizen_id', $far->id)->first()->last_distance_m);
    }

    public function test_a_failed_send_is_retried_with_the_next_points_and_a_dead_phone_is_forgotten(): void
    {
        $this->configureFcm();
        $group = $this->group();
        $citizen = $this->neighbor($group);
        $this->registerDevice($citizen, self::TOKEN_A);
        $this->registerDevice($citizen, self::TOKEN_B);
        $this->activateAlert($citizen, 300);
        $tour = $this->runningTour($group);

        // Un solo Http::fake (otro después no reemplaza al primero): Firebase cae al principio y el teléfono A ya no existe.
        $firebaseDown = true;
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.x', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => function (Request $request) use (&$firebaseDown) {
                if ($firebaseDown) {
                    return Http::response(['error' => ['status' => 'INTERNAL']], 500);
                }

                return $request->data()['message']['token'] === self::TOKEN_A
                    ? Http::response(['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404)
                    : Http::response(['name' => 'ok']);
            },
        ]);

        TruckProximity::check($tour, ...$this->truckAt(500));

        // Firebase falla: no se da por avisado.
        $this->assertSame(0, TruckProximity::check($tour, ...$this->truckAt(280)));
        $this->assertNull(TruckAlert::first()->notified_at);

        // Con el siguiente punto sigue acercándose, y esta vez el teléfono A ya no existe y el B sí recibe.
        $firebaseDown = false;
        $this->assertSame(1, TruckProximity::check($tour, ...$this->truckAt(200)));

        $this->assertSame([self::TOKEN_B], DeviceToken::pluck('token')->all());
        $this->assertNotNull(TruckAlert::first()->notified_at);
    }

    public function test_without_credentials_the_alert_keeps_waiting_instead_of_being_lost(): void
    {
        Http::fake();
        $group = $this->group();
        $citizen = $this->neighbor($group);
        $this->registerDevice($citizen);
        $this->activateAlert($citizen, 300);
        $tour = $this->runningTour($group);

        TruckProximity::check($tour, ...$this->truckAt(500));
        $this->assertSame(0, TruckProximity::check($tour, ...$this->truckAt(280)));

        Http::assertNothingSent();
        $this->assertNull(TruckAlert::first()->notified_at);
    }

    // ---- El conductor envía puntos: la revisión corre sola ---------------------------------------------------------------

    public function test_the_points_of_the_driver_trigger_the_alert_check_after_responding(): void
    {
        $this->configureFcm();
        $this->fakeGoogle();
        $group = $this->group();
        $citizen = $this->neighbor($group);
        $this->registerDevice($citizen);
        $this->activateAlert($citizen, 300);
        $programming = $this->programming($group);
        $this->attend($programming);
        $tour = $this->tourOf($programming);
        $driver = $programming->driver;

        $send = fn (float $meters, string $time) => $this->asDriver($driver)->postJson("/api/v1/tours/{$tour->id}/points", ['points' => [[
            'latitude' => $this->truckAt($meters)[0],
            'longitude' => $this->truckAt($meters)[1],
            'accuracy' => 5,
            'speed' => 8,
            'recorded_at' => "2027-03-01T11:00:{$time}.000Z",
        ]]])->assertCreated();

        $send(600, '00');
        $send(450, '20');
        $this->assertSame([], $this->sentMessages());

        $send(260, '40');
        $messages = $this->sentMessages();
        $this->assertCount(1, $messages);
        $this->assertSame(self::TOKEN_A, $messages[0]['token']);
        $this->assertSame(3, TourPoint::where('tour_id', $tour->id)->count());
    }

    public function test_a_batch_with_no_new_movement_does_not_trigger_the_check(): void
    {
        $this->configureFcm();
        $this->fakeGoogle();
        $group = $this->group();
        $programming = $this->programming($group);
        $this->attend($programming);
        $tour = $this->tourOf($programming);

        $point = [
            'latitude' => self::HOME[0], 'longitude' => self::HOME[1], 'accuracy' => 5, 'speed' => 0,
            'recorded_at' => '2027-03-01T11:00:00.000Z',
        ];
        $this->asDriver($programming->driver)->postJson("/api/v1/tours/{$tour->id}/points", ['points' => [$point]])->assertCreated();

        $same = ['recorded_at' => '2027-03-01T11:00:20.000Z'] + $point;
        $this->postJson("/api/v1/tours/{$tour->id}/points", ['points' => [$same]])->assertCreated()->assertExactJson(['stored' => 0]);

        $this->assertSame([], $this->sentMessages());
    }

    // ---- Avisos por zona ---------------------------------------------------------------------------------------------------

    public function test_the_neighbors_of_the_zone_are_told_when_the_truck_leaves_and_when_the_tour_ends(): void
    {
        $this->configureFcm();
        $this->fakeGoogle();
        $group = $this->group();
        $group->zone->update(['name' => 'Zona Norte']);
        $programming = $this->programming($group);
        $this->attend($programming);
        $driver = $programming->driver;
        $topic = PushNotifier::zoneTopic($group->zone_id);

        $this->asDriver($driver)->postJson($this->startUrl($programming))->assertCreated();
        // Si la app reintenta el inicio y devuelve el mismo recorrido, no se avisa de nuevo.
        $this->postJson($this->startUrl($programming))->assertOk();

        $messages = $this->sentMessages();
        $this->assertCount(1, $messages);
        $this->assertSame($topic, $messages[0]['topic']);
        $this->assertSame('tour_started', $messages[0]['data']['type']);
        $this->assertSame('El camión salió', $messages[0]['data']['title']);
        $this->assertStringContainsString('Zona Norte', $messages[0]['data']['body']);
        $this->assertSame((string) $group->zone_id, $messages[0]['data']['zone_id']);
        $this->assertSame('1800s', $messages[0]['android']['ttl']);

        $tour = Tour::first();
        $this->postJson("/api/v1/tours/{$tour->id}/finish", ['observation' => 'Sin novedades.'])->assertOk();

        $messages = $this->sentMessages();
        $this->assertCount(2, $messages);
        $this->assertSame($topic, $messages[1]['topic']);
        $this->assertSame('tour_finished', $messages[1]['data']['type']);
        $this->assertSame('Recorrido terminado', $messages[1]['data']['title']);
        $this->assertSame((string) $tour->id, $messages[1]['data']['tour_id']);
    }

    public function test_a_schedule_change_warns_the_zone_once_even_in_a_mass_change(): void
    {
        $this->configureFcm();
        $this->fakeGoogle();
        $group = $this->group();
        $night = $this->schedule('Noche', '20:00', '04:00');
        $first = $this->programming($group, '2027-03-03');
        $second = $this->programming($group, '2027-03-04');
        $reason = \App\Models\ChangeReason::create(['name' => 'Imprevistos', 'status' => true]);
        $this->asAdmin();

        foreach ([$first, $second] as $programming) {
            $this->putJson("/admin/programmings/{$programming->id}", ['changes' => [['type' => 'schedule', 'new_id' => $night->id, 'reason_id' => $reason->id, 'description' => '']]])->assertOk();
        }

        $messages = $this->sentMessages();
        $this->assertCount(1, $messages, 'Dos cambios seguidos en la misma zona avisan una sola vez');
        $this->assertSame(PushNotifier::zoneTopic($group->zone_id), $messages[0]['topic']);
        $this->assertSame('schedule_changed', $messages[0]['data']['type']);
    }

    public function test_changing_only_the_vehicle_does_not_warn_the_neighbors(): void
    {
        $this->configureFcm();
        $this->fakeGoogle();
        $group = $this->group();
        $programming = $this->programming($group, '2027-03-03');
        $reason = \App\Models\ChangeReason::create(['name' => 'Avería', 'status' => true]);
        $other = $this->vehicle(3, ['plate' => 'ZZZ-999']);
        $this->asAdmin();

        $this->putJson("/admin/programmings/{$programming->id}", ['changes' => [['type' => 'vehicle', 'new_id' => $other->id, 'reason_id' => $reason->id, 'description' => '']]])->assertOk();

        $this->assertSame([], $this->sentMessages());
    }

    public function test_the_system_works_the_same_when_firebase_is_not_configured(): void
    {
        Http::fake();
        $group = $this->group();
        $programming = $this->programming($group);
        $this->attend($programming);

        $this->asDriver($programming->driver)->postJson($this->startUrl($programming))->assertCreated();
        $tour = Tour::first();
        $this->postJson("/api/v1/tours/{$tour->id}/points", ['points' => [['latitude' => -6.759, 'longitude' => -79.842, 'recorded_at' => '2027-03-01T11:00:00.000Z']]])->assertCreated();
        $this->postJson("/api/v1/tours/{$tour->id}/finish", ['observation' => 'Listo.'])->assertOk();

        Http::assertNothingSent();
    }

    // ---- php artisan push:test -------------------------------------------------------------------------------------------

    public function test_the_test_command_says_when_firebase_is_not_configured(): void
    {
        Http::fake();
        config(['services.fcm.credentials' => null]);

        $this->artisan('push:test', ['email' => 'vecino@correo.com'])
            ->expectsOutputToContain('Firebase NO está configurado')
            ->assertExitCode(1);

        Http::assertNothingSent();
    }

    public function test_the_test_command_needs_a_neighbor_with_a_registered_phone(): void
    {
        $this->configureFcm();
        $this->fakeGoogle();
        $citizen = $this->neighbor($this->group(), ['email' => 'vecino@correo.com']);

        $this->artisan('push:test', ['email' => 'nadie@correo.com'])->expectsOutputToContain('No hay un vecino')->assertExitCode(1);
        $this->artisan('push:test', ['email' => 'vecino@correo.com'])->expectsOutputToContain('no tiene teléfonos registrados')->assertExitCode(1);

        $this->assertSame([], $this->sentMessages());
        $this->assertSame(0, $citizen->deviceTokens()->count());
    }

    public function test_the_test_command_sends_a_notification_to_every_phone_and_forgets_the_dead_ones(): void
    {
        $this->configureFcm();
        $group = $this->group();
        $citizen = $this->neighbor($group, ['email' => 'vecino@correo.com']);
        $this->registerDevice($citizen, self::TOKEN_A);
        $this->registerDevice($citizen, self::TOKEN_B);

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.x', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => fn (Request $request) => $request->data()['message']['token'] === self::TOKEN_B
                ? Http::response(['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404)
                : Http::response(['name' => 'ok']),
        ]);

        $this->artisan('push:test', ['email' => ' Vecino@Correo.com '])
            ->expectsOutputToContain('Firebase configurado')
            ->expectsOutputToContain('enviado')
            ->assertExitCode(1); // un teléfono ya no existe

        $messages = $this->sentMessages();
        $this->assertCount(2, $messages);
        $this->assertSame('truck_near', $messages[0]['data']['type']);
        $this->assertSame((string) $group->zone_id, $messages[0]['data']['zone_id']);
        $this->assertStringContainsString('las notificaciones funcionan', $messages[0]['data']['body']);
        $this->assertSame([self::TOKEN_A], DeviceToken::pluck('token')->all());
    }
}
