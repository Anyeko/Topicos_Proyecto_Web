<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Nadie recupera su clave desde el ingreso: la restablece el área de TI. No hay enlace «¿Olvidó su contraseña?» ni pantallas ni rutas
 * de recuperación.
 */
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_login_screen_has_no_forgot_password_link(): void
    {
        $this->get('/login')->assertOk()
            ->assertDontSee('Forgot your password?')
            ->assertDontSee('Olvid')
            ->assertDontSee('forgot-password', false);
    }

    public function test_the_password_recovery_screens_do_not_exist(): void
    {
        $this->get('/forgot-password')->assertNotFound();
        $this->get('/reset-password/un-token')->assertNotFound();
    }

    public function test_a_reset_link_cannot_be_requested_nor_used(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email])->assertStatus(404);
        $this->post('/reset-password', [
            'token' => 'un-token', 'email' => $user->email, 'password' => 'nueva-clave-123', 'password_confirmation' => 'nueva-clave-123',
        ])->assertStatus(404);

        Notification::assertNothingSent();
    }
}
