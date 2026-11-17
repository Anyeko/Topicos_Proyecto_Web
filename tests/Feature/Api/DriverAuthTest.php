<?php

namespace Tests\Feature\Api;

use App\Models\Contract;
use Laravel\Sanctum\PersonalAccessToken;

class DriverAuthTest extends ApiTestCase
{
    private const LOGIN = '/api/v1/login';

    private function login(array $overrides = [])
    {
        return $this->postJson(self::LOGIN, array_merge(['device_name' => 'app-conductor'], $overrides));
    }

    private function bearer(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    public function test_a_driver_logs_in_and_gets_a_token_that_works(): void
    {
        $driver = $this->driver(['name' => 'Juan', 'lastname' => 'Pérez', 'dni' => '12345678', 'license' => 'Q12345678', 'phone' => '987654321']);

        $response = $this->login(['email' => $driver->email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('driver.id', $driver->id)
            ->assertJsonPath('driver.full_name', 'Juan Pérez')
            ->assertJsonPath('driver.dni', '12345678')
            ->assertJsonPath('driver.license', 'Q12345678')
            ->assertJsonPath('driver.phone', '987654321')
            ->assertJsonPath('driver.email', $driver->email);

        $this->assertNotEmpty($response->json('token'));
        $this->assertArrayNotHasKey('password', $response->json('driver'));

        $this->bearer($response->json('token'))->getJson('/api/v1/programmings/today')->assertOk()->assertJson(['data' => null]);
    }

    public function test_a_wrong_password_and_an_unknown_email_give_the_same_answer(): void
    {
        $driver = $this->driver();

        $this->login(['email' => $driver->email, 'password' => 'incorrecta'])
            ->assertStatus(422)->assertJsonPath('message', 'Correo o contraseña incorrectos.');
        $this->login(['email' => 'nadie@rsu.test', 'password' => 'password'])
            ->assertStatus(422)->assertJsonPath('message', 'Correo o contraseña incorrectos.');

        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_email_and_password_are_required(): void
    {
        $this->login([])->assertStatus(422)->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_the_login_says_what_kind_of_account_it_is(): void
    {
        $driver = $this->driver();
        $assistant = $this->assistant(['name' => 'Luis', 'lastname' => 'García']);

        // La app muestra la navegación que le corresponde a cada cuenta según el «role».
        $this->login(['email' => $driver->email, 'password' => 'password'])->assertOk()->assertJsonPath('role', 'driver');
        $this->login(['email' => $assistant->email, 'password' => 'password'])->assertOk()
            ->assertJsonPath('role', 'assistant')
            // Los datos del ayudante van en «driver» (la clave que la app lee desde el Avance 08).
            ->assertJsonPath('driver.full_name', 'Luis García');
    }

    public function test_the_panel_accounts_cannot_log_in_to_the_app(): void
    {
        // Una cuenta del panel no es ni conductor ni ayudante.
        $this->login(['email' => $this->admin->email, 'password' => 'password'])
            ->assertForbidden()->assertJsonPath('message', 'Su cuenta no tiene perfil de conductor ni de ayudante.');

        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_an_inactive_driver_cannot_log_in(): void
    {
        $driver = $this->driver(['status' => false]);

        $this->login(['email' => $driver->email, 'password' => 'password'])
            ->assertForbidden()->assertJsonPath('message', 'Su cuenta está inactiva. Consulte con la municipalidad.');
    }

    public function test_a_driver_needs_a_contract_in_force_today(): void
    {
        $withoutContract = $this->driver([], withContract: false);
        $expired = $this->driver();
        Contract::where('user_id', $expired->id)->update(['is_active' => false]);

        foreach ([$withoutContract, $expired] as $driver) {
            $this->login(['email' => $driver->email, 'password' => 'password'])
                ->assertForbidden()->assertJsonPath('message', 'Su contrato no está vigente. Consulte con la municipalidad.');
        }
    }

    public function test_logging_in_again_on_the_same_device_replaces_the_token(): void
    {
        $driver = $this->driver();
        $credentials = ['email' => $driver->email, 'password' => 'password'];

        $first = $this->login($credentials)->json('token');
        $second = $this->login($credentials)->json('token');

        $this->assertNotSame($first, $second);
        $this->assertSame(1, $driver->tokens()->count());

        $this->bearer($first)->getJson('/api/v1/programmings/today')->assertUnauthorized();
        $this->bearer($second)->getJson('/api/v1/programmings/today')->assertOk();
    }

    public function test_login_is_limited_to_five_attempts_a_minute(): void
    {
        $driver = $this->driver();

        foreach (range(1, 5) as $ignored) {
            $this->login(['email' => $driver->email, 'password' => 'incorrecta'])->assertStatus(422);
        }

        $this->login(['email' => $driver->email, 'password' => 'password'])
            ->assertStatus(429)->assertJsonPath('message', 'Demasiados intentos. Espere un minuto e intente de nuevo.');
    }

    public function test_logging_out_revokes_the_token(): void
    {
        $driver = $this->driver();
        $token = $this->login(['email' => $driver->email, 'password' => 'password'])->json('token');

        $this->bearer($token)->postJson('/api/v1/logout')->assertNoContent();

        $this->assertSame(0, $driver->tokens()->count());
        $this->bearer($token)->getJson('/api/v1/programmings/today')->assertUnauthorized();
    }

    public function test_without_a_token_the_answer_is_json_even_if_the_client_does_not_ask_for_it(): void
    {
        // «get» (no «getJson») no manda «Accept: application/json»: sin esto Laravel redirigiría a la pantalla de ingreso.
        $this->get('/api/v1/programmings/today')
            ->assertUnauthorized()->assertJsonPath('message', 'Su sesión terminó. Ingrese de nuevo.');
        $this->post('/api/v1/logout')->assertUnauthorized();
    }

    public function test_unknown_api_addresses_answer_not_found_in_json(): void
    {
        $this->get('/api/v1/nada')->assertNotFound()->assertJsonPath('message', 'No se encontró lo que busca.');
    }

    public function test_accounts_that_are_not_street_staff_cannot_use_the_api_even_with_a_valid_token(): void
    {
        $adminToken = $this->admin->createToken('panel')->plainTextToken;

        $this->bearer($adminToken)->getJson('/api/v1/programmings')
            ->assertForbidden()->assertJsonPath('message', 'Su cuenta no tiene perfil de conductor ni de ayudante.');
        // Tampoco lo que solo hace el conductor.
        $this->bearer($adminToken)->postJson('/api/v1/tours/1/finish', ['observation' => 'x'])
            ->assertForbidden()->assertJsonPath('message', 'Su cuenta no tiene perfil de conductor.');
    }

    public function test_an_assistant_can_look_but_cannot_do_what_only_the_driver_does(): void
    {
        $assistant = $this->assistant();
        $token = $assistant->createToken('otro')->plainTextToken;

        // Consultar sí.
        $this->bearer($token)->getJson('/api/v1/programmings/today')->assertOk();

        // Iniciar, enviar la ruta, pausar, reportar o finalizar, no.
        $note = 'Solo el conductor puede hacer esto. Como ayudante usted consulta su programación y sigue el recorrido.';
        $this->bearer($token)->postJson('/api/v1/programmings/1/tour/start')->assertForbidden()->assertJsonPath('message', $note);
        $this->bearer($token)->getJson('/api/v1/tours/active')->assertForbidden();
        $this->bearer($token)->postJson('/api/v1/tours/1/points', ['points' => []])->assertForbidden();
        $this->bearer($token)->postJson('/api/v1/tours/1/pause', ['reason' => 'almuerzo'])->assertForbidden();
        $this->bearer($token)->postJson('/api/v1/tours/1/resume')->assertForbidden();
        $this->bearer($token)->postJson('/api/v1/tours/1/incidents', ['type' => 'otro'])->assertForbidden();
        $this->bearer($token)->postJson('/api/v1/tours/1/finish', ['observation' => 'x'])->assertForbidden();
    }

    public function test_a_driver_deactivated_after_logging_in_is_rejected_on_the_next_call(): void
    {
        $driver = $this->driver();
        $token = $this->login(['email' => $driver->email, 'password' => 'password'])->json('token');

        $driver->update(['status' => false]);

        $this->bearer($token)->getJson('/api/v1/programmings/today')
            ->assertForbidden()->assertJsonPath('message', 'Su cuenta está inactiva. Consulte con la municipalidad.');
    }
}
