<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\UserTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El botón de ver / ocultar la contraseña de los campos de contraseña. Lo hace un solo script (public/js/password-toggle.js) que se
 * carga en las tres plantillas del sistema: el ingreso y la marcación de asistencia, el perfil y el panel. Aquí se comprueba que cada
 * pantalla con un campo de contraseña lo carga; el comportamiento se revisa en el navegador.
 */
class PasswordToggleTest extends TestCase
{
    use RefreshDatabase;

    private const SCRIPT = 'js/password-toggle.js';

    public function test_the_script_exists_and_is_self_contained(): void
    {
        $source = file_get_contents(public_path(self::SCRIPT));

        // Nunca envía el formulario, avisa a los lectores de pantalla y no depende de ninguna librería externa.
        $this->assertStringContainsString("button.type = 'button'", $source);
        $this->assertStringContainsString('Mostrar contraseña', $source);
        $this->assertStringContainsString('Ocultar contraseña', $source);
        $this->assertStringContainsString("aria-pressed", $source);
        $this->assertDoesNotMatchRegularExpression('/https?:\/\//', $source);
        // Los campos que aparecen después de cargar la página (ventanas de Livewire, formularios por AJAX) también se detectan.
        $this->assertStringContainsString('MutationObserver', $source);
    }

    public function test_the_login_screen_loads_it(): void
    {
        $this->get('/login')->assertOk()->assertSee(self::SCRIPT, false)->assertSee('type="password"', false);
    }

    public function test_the_registration_screen_loads_it(): void
    {
        $this->get('/register')->assertOk()->assertSee(self::SCRIPT, false)->assertSee('type="password"', false);
    }

    public function test_the_attendance_marking_screen_loads_it(): void
    {
        $this->get(route('attendance.mark'))->assertOk()->assertSee(self::SCRIPT, false)->assertSee('type="password"', false);
    }

    public function test_the_profile_screen_loads_it(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/user/profile')->assertOk()->assertSee(self::SCRIPT, false);
    }

    public function test_the_panel_loads_it(): void
    {
        $this->seed(UserTypeSeeder::class);
        $this->actingAs(User::factory()->administrator()->create());

        $this->get('/admin')->assertOk()->assertSee(self::SCRIPT, false);
    }

    public function test_the_forms_of_the_panel_that_have_a_password_field_are_loaded_inside_the_panel(): void
    {
        // El formulario de usuarios se pide por AJAX y se pone en un cajón: el script del panel lo detecta cuando aparece.
        $this->seed(UserTypeSeeder::class);
        $this->actingAs(User::factory()->administrator()->create());

        $this->get('/admin/users/create', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('type="password"', false);
    }
}
