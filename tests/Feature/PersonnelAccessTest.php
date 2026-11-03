<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureUserIsAdministrator;
use App\Models\Contract;
use App\Models\User;
use App\Models\UserType;
use Database\Seeders\UserTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** El panel de administración es solo para administradores: el personal operativo solo usa la marcación. */
class PersonnelAccessTest extends TestCase
{
    use RefreshDatabase;

    private function staff(array $overrides = []): User
    {
        $this->seed(UserTypeSeeder::class);

        return User::factory()->create(array_merge([
            'dni' => '40000001',
            'usertype_id' => UserType::where('name', UserType::DRIVER)->value('id'),
        ], $overrides));
    }

    public function test_personnel_cannot_log_in_to_the_panel(): void
    {
        $person = $this->staff();

        $this->post('/login', ['email' => $person->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => EnsureUserIsAdministrator::MESSAGE]);

        $this->assertGuest();
    }

    public function test_the_warning_is_only_given_when_the_password_is_correct(): void
    {
        $person = $this->staff();

        // Con una contraseña equivocada se ve el mensaje genérico: no se revela quién es personal.
        $this->post('/login', ['email' => $person->email, 'password' => 'incorrecta'])
            ->assertSessionHasErrors('email');

        $this->assertNotSame(
            EnsureUserIsAdministrator::MESSAGE,
            session('errors')->first('email')
        );
        $this->assertGuest();
    }

    public function test_administrators_can_still_log_in(): void
    {
        $admin = User::factory()->create();

        $this->post('/login', ['email' => $admin->email, 'password' => 'password'])->assertRedirect();

        $this->assertAuthenticatedAs($admin);
    }

    public function test_an_open_session_of_personnel_is_closed_when_it_reaches_the_panel(): void
    {
        $this->actingAs($this->staff());

        $this->get('/admin')->assertRedirect(route('login'))->assertSessionHasErrors(['email' => EnsureUserIsAdministrator::MESSAGE]);

        $this->assertGuest('web');
    }

    public function test_every_panel_route_rejects_personnel(): void
    {
        $this->actingAs($this->staff());

        $this->getJson('/admin/contracts')->assertStatus(403)->assertJsonPath('message', EnsureUserIsAdministrator::MESSAGE);
        $this->assertGuest('web');

        $this->actingAs($this->staff(['dni' => '40000002']));
        $this->getJson('/admin/attendances/preview?user_id=1&date=2026-10-05&time=08:00')->assertStatus(403);
        $this->assertGuest('web');

        $this->actingAs($this->staff(['dni' => '40000003']));
        $this->postJson('/admin/personnel', [])->assertStatus(403);
    }

    public function test_personnel_can_still_use_the_mark_module(): void
    {
        $person = $this->staff(['password' => 'clave123']);
        Contract::create(['user_id' => $person->id, 'type' => Contract::PERMANENT, 'start_date' => '2025-01-01', 'salary' => 1500]); // solo marca quien tiene contrato vigente

        $this->get('/marcacion')->assertOk();
        $this->postJson('/marcacion', ['dni' => $person->dni, 'password' => 'clave123'])->assertOk();
    }
}
