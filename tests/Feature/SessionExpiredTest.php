<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Error 419 («Page Expired»): el token de seguridad de un formulario ya no vale (pantalla abierta demasiado tiempo, ingreso o salida
 * desde otra pestaña, cookie de sesión pisada por otro servidor). En vez de la pantalla de error se vuelve al ingreso con un aviso.
 */
class SessionExpiredTest extends TestCase
{
    use RefreshDatabase;

    private const MESSAGE = 'Su sesión expiró. Ingrese de nuevo para continuar.';

    protected function setUp(): void
    {
        parent::setUp();

        // El framework se salta la verificación del token cuando el entorno es «testing»: aquí sí hace falta.
        $this->app->detectEnvironment(fn () => 'local');
    }

    public function test_a_login_with_an_expired_token_goes_back_to_the_login_with_a_notice_and_keeps_the_email(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', self::MESSAGE)
            ->assertSessionHas('_old_input.email', $user->email)
            // La contraseña nunca se devuelve al formulario.
            ->assertSessionMissing('_old_input.password');

        $this->assertGuest();
    }

    public function test_the_login_screen_shows_the_notice_with_the_email_already_typed(): void
    {
        $this->post('/login', ['email' => 'ana@correo.com', 'password' => 'secreto']);

        $this->get('/login')->assertOk()
            ->assertSee(self::MESSAGE)
            ->assertSee('value="ana@correo.com"', false)
            ->assertDontSee('secreto');
    }

    public function test_a_page_form_sent_without_a_session_also_goes_to_the_login(): void
    {
        $this->post('/admin/brands', ['name' => 'Scania'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', self::MESSAGE)
            // Solo el ingreso conserva el correo: otros formularios no llenan el login con sus datos.
            ->assertSessionMissing('_old_input');
    }

    public function test_ajax_and_json_requests_keep_the_419_code_with_a_message_in_spanish(): void
    {
        // La pantalla de asistencia reintenta con un token nuevo al recibir 419: el código no debe cambiar.
        $this->postJson('/admin/brands', ['name' => 'Scania'])
            ->assertStatus(419)->assertExactJson(['message' => self::MESSAGE]);

        // Un XHR de jQuery: el navegador siempre manda «Accept: */*» junto con «X-Requested-With».
        $this->post('/admin/brands', ['name' => 'Scania'], ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => '*/*'])
            ->assertStatus(419)->assertExactJson(['message' => self::MESSAGE]);
    }

    public function test_someone_already_signed_in_keeps_the_normal_error_page_for_an_old_form(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post('/admin/brands', ['name' => 'Scania'])
            ->assertStatus(419)
            ->assertSessionMissing('status');
    }

    public function test_a_login_with_a_valid_token_is_not_affected(): void
    {
        $user = User::factory()->create();

        $this->get('/login')->assertOk();

        $this->post('/login', ['_token' => session()->token(), 'email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
    }

    public function test_other_errors_are_not_touched(): void
    {
        $this->get('/esta-pagina-no-existe')->assertNotFound();
        $this->postJson('/api/v1/login', [])->assertStatus(422);
    }
}
