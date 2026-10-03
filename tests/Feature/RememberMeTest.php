<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/** «Recordarme en este equipo»: al marcar la casilla se entrega una cookie de larga duración. */
class RememberMeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_login_page_shows_the_remember_checkbox(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('name="remember"', false)
            ->assertSee('Recordarme en este equipo');
    }

    public function test_logging_in_with_the_checkbox_sets_the_remember_cookie_and_token(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => 'on']);

        $response->assertRedirect();
        $response->assertCookie(Auth::guard()->getRecallerName());
        $this->assertNotEmpty($user->fresh()->remember_token);
    }

    public function test_logging_in_without_the_checkbox_does_not_set_the_remember_cookie(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $response->assertRedirect();
        $response->assertCookieMissing(Auth::guard()->getRecallerName());
    }

    public function test_the_remember_cookie_lasts_about_400_days(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => 'on']);

        $cookie = $response->getCookie(Auth::guard()->getRecallerName(), false);
        $days = ($cookie->getExpiresTime() - time()) / 86400;

        $this->assertEqualsWithDelta(400, $days, 1);
    }
}
