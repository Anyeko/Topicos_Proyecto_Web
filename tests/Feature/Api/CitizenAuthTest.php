<?php

namespace Tests\Feature\Api;

use App\Models\Citizen;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Avance 09: el ciudadano se registra solo desde la app (DNI, nombres, apellidos, correo, contraseña y la zona donde vive), entra con el
 * mismo ingreso que el personal y solo usa su parte de la API. Las zonas que elige son públicas (el registro ocurre sin sesión).
 */
class CitizenAuthTest extends ApiTestCase
{
    private function bearer(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    private function register(array $overrides = [])
    {
        return $this->postJson('/api/v1/register', array_merge([
            'dni' => '71234567',
            'name' => 'Ana María',
            'lastname' => 'Quispe Rojas',
            'email' => 'ana@correo.com',
            'password' => 'clave-segura-1',
        ], $overrides));
    }

    // ---- Registro ------------------------------------------------------------------------------------------------------

    public function test_a_citizen_registers_and_gets_the_session_open(): void
    {
        $zone = $this->zone('Zona Norte');

        $response = $this->register(['zone_id' => $zone->id, 'email' => 'Ana@Correo.COM'])
            ->assertCreated()
            ->assertJsonPath('role', 'citizen')
            ->assertJsonPath('citizen.dni', '71234567')
            ->assertJsonPath('citizen.full_name', 'Ana María Quispe Rojas')
            // El correo se guarda en minúsculas.
            ->assertJsonPath('citizen.email', 'ana@correo.com')
            ->assertJsonPath('citizen.zone.id', $zone->id)
            ->assertJsonPath('citizen.zone.name', 'Zona Norte');

        $this->assertNotEmpty($response->json('token'));
        $this->assertArrayNotHasKey('password', $response->json('citizen'));

        // La contraseña se guarda cifrada y el token abre la parte del ciudadano.
        $citizen = Citizen::firstOrFail();
        $this->assertTrue(Hash::check('clave-segura-1', $citizen->password));
        $this->assertNotSame('clave-segura-1', $citizen->password);

        $this->bearer($response->json('token'))->getJson('/api/v1/citizen/me')
            ->assertOk()->assertJsonPath('data.dni', '71234567')->assertJsonPath('data.zone.name', 'Zona Norte');
    }

    public function test_the_names_are_cleaned_of_extra_spaces(): void
    {
        $zone = $this->zone();

        $this->register(['zone_id' => $zone->id, 'name' => '  Ana   María ', 'lastname' => 'Quispe    Rojas  '])
            ->assertCreated()->assertJsonPath('citizen.name', 'Ana María')->assertJsonPath('citizen.lastname', 'Quispe Rojas');
    }

    public function test_the_registration_needs_every_field(): void
    {
        $this->postJson('/api/v1/register', [])->assertStatus(422)
            ->assertJsonValidationErrors(['dni', 'name', 'lastname', 'email', 'password', 'zone_id']);

        $this->assertSame(0, Citizen::count());
    }

    public function test_the_data_is_validated(): void
    {
        $zone = $this->zone();
        $ok = ['zone_id' => $zone->id];

        $this->register($ok + ['dni' => '1234567'])->assertStatus(422)->assertJsonPath('errors.dni.0', 'El DNI debe tener 8 dígitos.');
        $this->register($ok + ['dni' => '1234567a'])->assertStatus(422)->assertJsonValidationErrors('dni');
        $this->register($ok + ['name' => 'Ana 2'])->assertStatus(422)->assertJsonPath('errors.name.0', 'Los nombres solo pueden llevar letras.');
        $this->register($ok + ['lastname' => '<b>x</b>'])->assertStatus(422)->assertJsonValidationErrors('lastname');
        $this->register($ok + ['email' => 'no-es-un-correo'])->assertStatus(422)->assertJsonValidationErrors('email');
        $this->register($ok + ['password' => '1234567'])->assertStatus(422)
            ->assertJsonPath('errors.password.0', 'La contraseña debe tener al menos 8 caracteres.');

        $this->assertSame(0, Citizen::count());
    }

    public function test_the_zone_must_exist_and_be_active(): void
    {
        $inactive = $this->zone('Zona cerrada', false);

        $this->register(['zone_id' => $inactive->id])->assertStatus(422)
            ->assertJsonPath('errors.zone_id.0', 'La zona elegida no está disponible. Elija otra.');
        $this->register(['zone_id' => 99999])->assertStatus(422)->assertJsonValidationErrors('zone_id');

        $this->assertSame(0, Citizen::count());
    }

    public function test_a_dni_or_an_email_cannot_be_registered_twice(): void
    {
        $zone = $this->zone();
        $this->register(['zone_id' => $zone->id])->assertCreated();

        $this->register(['zone_id' => $zone->id, 'email' => 'otra@correo.com'])
            ->assertStatus(422)->assertJsonPath('errors.dni.0', 'Ya existe una cuenta con ese DNI.');
        // El correo se compara sin importar mayúsculas.
        $this->register(['zone_id' => $zone->id, 'dni' => '71234568', 'email' => 'ANA@correo.com'])
            ->assertStatus(422)->assertJsonPath('errors.email.0', 'Ya existe una cuenta con ese correo.');

        $this->assertSame(1, Citizen::count());
    }

    public function test_an_email_used_by_the_staff_cannot_be_registered_as_a_citizen(): void
    {
        $zone = $this->zone();
        $driver = $this->driver();

        // El ingreso es el mismo para todos: un correo del personal no puede ser también de un ciudadano.
        $this->register(['zone_id' => $zone->id, 'email' => $driver->email])
            ->assertStatus(422)->assertJsonPath('errors.email.0', 'Ya existe una cuenta con ese correo.');
        $this->register(['zone_id' => $zone->id, 'email' => $this->admin->email])->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_the_registration_is_limited_per_address(): void
    {
        foreach (range(1, 30) as $i) {
            $this->postJson('/api/v1/register', [])->assertStatus(422);
        }

        $this->postJson('/api/v1/register', [])->assertStatus(429)
            ->assertJsonPath('message', 'Demasiados registros desde este equipo. Intente más tarde.');
    }

    // ---- Ingreso -------------------------------------------------------------------------------------------------------

    public function test_a_citizen_logs_in_with_the_same_login_as_the_staff(): void
    {
        $zone = $this->zone('Zona Norte');
        $citizen = Citizen::factory()->create(['email' => 'vecino@correo.com', 'zone_id' => $zone->id, 'name' => 'Rosa', 'lastname' => 'Díaz']);

        $response = $this->postJson('/api/v1/login', ['email' => 'vecino@correo.com', 'password' => 'password', 'device_name' => 'telefono'])
            ->assertOk()
            ->assertJsonPath('role', 'citizen')
            ->assertJsonPath('citizen.id', $citizen->id)
            ->assertJsonPath('citizen.full_name', 'Rosa Díaz')
            ->assertJsonPath('citizen.zone.name', 'Zona Norte');

        $this->assertArrayNotHasKey('driver', $response->json());
        $this->assertSame(['citizen'], PersonalAccessToken::first()->abilities);

        // El correo se acepta con otras mayúsculas.
        $this->postJson('/api/v1/login', ['email' => 'VECINO@correo.com', 'password' => 'password'])->assertOk()->assertJsonPath('role', 'citizen');
    }

    public function test_a_wrong_password_for_a_citizen_gives_the_same_answer_as_for_anyone(): void
    {
        $citizen = Citizen::factory()->create();

        $this->postJson('/api/v1/login', ['email' => $citizen->email, 'password' => 'incorrecta'])
            ->assertStatus(422)->assertJsonPath('message', 'Correo o contraseña incorrectos.');

        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_an_inactive_citizen_cannot_log_in(): void
    {
        $citizen = Citizen::factory()->create(['status' => false]);

        $this->postJson('/api/v1/login', ['email' => $citizen->email, 'password' => 'password'])
            ->assertForbidden()->assertJsonPath('message', 'Su cuenta está inactiva. Consulte con la municipalidad.');

        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_logging_in_again_replaces_the_token_of_the_same_device(): void
    {
        $citizen = Citizen::factory()->create();

        $first = $this->postJson('/api/v1/login', ['email' => $citizen->email, 'password' => 'password', 'device_name' => 'telefono'])->json('token');
        $this->postJson('/api/v1/login', ['email' => $citizen->email, 'password' => 'password', 'device_name' => 'telefono'])->assertOk();

        $this->assertSame(1, PersonalAccessToken::count());
        $this->bearer($first)->getJson('/api/v1/citizen/me')->assertUnauthorized();
    }

    public function test_a_citizen_can_log_out(): void
    {
        $citizen = Citizen::factory()->create();
        $token = $this->postJson('/api/v1/login', ['email' => $citizen->email, 'password' => 'password'])->json('token');

        $this->bearer($token)->postJson('/api/v1/logout')->assertNoContent();

        $this->assertSame(0, PersonalAccessToken::count());
    }

    // ---- Zonas (públicas) ----------------------------------------------------------------------------------------------

    public function test_the_zones_are_public_and_come_with_their_outline(): void
    {
        $south = $this->zone('Zona Sur');
        $north = $this->zone('Zona Norte');
        $north->update(['description' => 'Comprende los sectores A, B, C y D']);
        $this->zone('Zona cerrada', false);

        // Sin ninguna sesión: el registro ocurre antes de tenerla.
        $response = $this->getJson('/api/v1/zones')->assertOk()->assertJsonCount(2, 'data');

        // Por nombre.
        $this->assertSame(['Zona Norte', 'Zona Sur'], $response->json('data.*.name'));
        $response->assertJsonPath('data.0.id', $north->id)
            ->assertJsonPath('data.0.description', 'Comprende los sectores A, B, C y D')
            ->assertJsonCount(3, 'data.0.polygon')
            ->assertJsonPath('data.0.polygon.0', [-6.76, -79.845])
            ->assertJsonPath('data.1.id', $south->id)
            ->assertJsonPath('data.1.description', null);

        $this->assertIsFloat($response->json('data.0.area_km2'));
        $this->assertNotNull($response->json('data.0.place'));
    }

    // ---- Cada cuenta usa su parte ---------------------------------------------------------------------------------------

    public function test_a_citizen_cannot_use_the_staff_part_of_the_api(): void
    {
        $citizen = Citizen::factory()->create(['zone_id' => $this->zone()->id]);
        $token = $citizen->createToken('app', ['citizen'])->plainTextToken;
        $notStaff = 'Su cuenta no tiene perfil de conductor ni de ayudante.';

        $this->bearer($token)->getJson('/api/v1/programmings')->assertForbidden()->assertJsonPath('message', $notStaff);
        $this->bearer($token)->getJson('/api/v1/programmings/today')->assertForbidden();
        $this->bearer($token)->getJson('/api/v1/tours')->assertForbidden();
        $this->bearer($token)->getJson('/api/v1/tours/1')->assertForbidden();
        $this->bearer($token)->getJson('/api/v1/tours/1/track')->assertForbidden();
        $this->bearer($token)->postJson('/api/v1/programmings/1/tour/start')->assertForbidden()
            ->assertJsonPath('message', 'Su cuenta no tiene perfil de conductor.');
        $this->bearer($token)->postJson('/api/v1/tours/1/points', ['points' => []])->assertForbidden();
    }

    public function test_the_staff_cannot_use_the_citizen_part_of_the_api(): void
    {
        foreach ([$this->driver(), $this->assistant(), $this->admin] as $account) {
            $token = $account->createToken('app')->plainTextToken;

            $this->bearer($token)->getJson('/api/v1/citizen/me')->assertForbidden()
                ->assertJsonPath('message', 'Esta función es solo para ciudadanos.');
            $this->bearer($token)->getJson('/api/v1/citizen/programmings')->assertForbidden();
            $this->bearer($token)->getJson('/api/v1/citizen/tours')->assertForbidden();
            $this->bearer($token)->postJson('/api/v1/citizen/tours/1/rating', ['stars' => 5])->assertForbidden();
        }
    }

    public function test_a_citizen_token_does_not_open_the_flutter_api_of_the_team(): void
    {
        // El identificador de un ciudadano puede coincidir con el de un conductor: sin este cierre vería sus programaciones.
        $citizen = Citizen::factory()->create();
        $token = $citizen->createToken('app', ['citizen'])->plainTextToken;

        foreach (['auth/me', 'driver/programming', 'driver/programming/today', 'routes', 'routes/current'] as $path) {
            $this->bearer($token)->getJson("/api/v1/{$path}")->assertForbidden()
                ->assertJsonPath('message', 'Su cuenta no puede usar esta función.');
        }
    }

    public function test_without_a_token_the_citizen_part_answers_401(): void
    {
        $this->getJson('/api/v1/citizen/me')->assertUnauthorized();
        $this->getJson('/api/v1/citizen/programmings')->assertUnauthorized();
        $this->postJson('/api/v1/citizen/tours/1/rating', ['stars' => 5])->assertUnauthorized();
    }

    public function test_a_citizen_deactivated_after_logging_in_is_rejected_on_the_next_call(): void
    {
        $citizen = Citizen::factory()->create(['zone_id' => $this->zone()->id]);
        $token = $this->postJson('/api/v1/login', ['email' => $citizen->email, 'password' => 'password'])->json('token');

        $citizen->update(['status' => false]);

        $this->bearer($token)->getJson('/api/v1/citizen/me')
            ->assertForbidden()->assertJsonPath('message', 'Su cuenta está inactiva. Consulte con la municipalidad.');
    }
}
