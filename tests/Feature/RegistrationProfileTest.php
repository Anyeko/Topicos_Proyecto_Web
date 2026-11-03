<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** La primera cuenta que se registra es la del administrador; las siguientes nacen sin permisos. */
class RegistrationProfileTest extends TestCase
{
    use RefreshDatabase;

    private function register(string $email)
    {
        return $this->post('/register', [
            'name' => 'Usuario Nuevo', 'email' => $email, 'password' => 'password', 'password_confirmation' => 'password',
        ]);
    }

    public function test_the_first_account_registered_is_the_administrator(): void
    {
        $this->register('primero@rsu.test')->assertRedirect();

        $user = User::where('email', 'primero@rsu.test')->firstOrFail();
        $this->assertTrue($user->isAdministrator());
        $this->assertSame(Profile::administrator()->id, $user->profile_id);

        $this->actingAs($user);
        $this->getJson('/admin/users')->assertOk();
    }

    public function test_the_following_accounts_have_no_profile_and_no_permissions(): void
    {
        $this->register('primero@rsu.test');
        $this->post('/logout');
        $this->register('segundo@rsu.test')->assertRedirect();

        $user = User::where('email', 'segundo@rsu.test')->firstOrFail();
        $this->assertNull($user->profile_id);
        $this->assertSame([], $user->permissionKeys());

        $this->actingAs($user);
        $this->getJson('/admin/brands')->assertStatus(403);
        $this->get('/admin')->assertOk()->assertSee('todavía no tiene permisos');
    }

    public function test_the_administrator_can_then_give_the_new_account_a_profile(): void
    {
        $this->register('primero@rsu.test');
        $admin = User::where('email', 'primero@rsu.test')->first();
        $this->post('/logout');
        $this->register('segundo@rsu.test');
        $second = User::where('email', 'segundo@rsu.test')->first();

        $this->app['auth']->forgetGuards(); // el guard de Sanctum conserva en memoria a quien se registró antes
        $this->actingAs($admin);
        $this->putJson("/admin/users/{$second->id}/permissions", [
            'profile_id' => Profile::where('name', 'Gestión vehicular')->value('id'),
            'permissions' => Profile::where('name', 'Gestión vehicular')->first()->permissionKeys(),
        ])->assertOk();

        $this->assertContains('brands.view', $second->fresh()->permissionKeys());
    }
}
