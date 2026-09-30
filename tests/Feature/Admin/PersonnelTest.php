<?php

namespace Tests\Feature\Admin;

use App\Models\Schedule;
use App\Models\User;
use App\Models\UserType;
use Illuminate\Support\Facades\Hash;

class PersonnelTest extends AdminTestCase
{
    private function personnelData(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Pérez Marrufo, Alejandro',
            'dni' => '40000001',
            'birthdate' => '1985-03-12',
            'license' => 'Q40000001',
            'email' => 'alejandro@rsu.test',
            'password' => 'clave123',
            'usertype_id' => UserType::where('name', UserType::DRIVER)->value('id'),
        ], $overrides);
    }

    public function test_personnel_can_be_registered_and_the_password_is_hashed(): void
    {
        $this->postJson('/admin/personnel', $this->personnelData())->assertOk();

        $person = User::where('dni', '40000001')->firstOrFail();
        $this->assertTrue(Hash::check('clave123', $person->password));
    }

    public function test_the_dni_must_have_eight_digits_and_be_unique(): void
    {
        $this->postJson('/admin/personnel', $this->personnelData(['dni' => '1234']))->assertJsonValidationErrors('dni');
        $this->postJson('/admin/personnel', $this->personnelData(['dni' => '1234567a']))->assertJsonValidationErrors('dni');

        $this->postJson('/admin/personnel', $this->personnelData())->assertOk();
        $this->postJson('/admin/personnel', $this->personnelData(['email' => 'otro@rsu.test', 'license' => 'Q40000002']))
            ->assertJsonValidationErrors('dni');
    }

    public function test_drivers_need_a_valid_license_but_assistants_do_not(): void
    {
        $this->postJson('/admin/personnel', $this->personnelData(['license' => null]))->assertJsonValidationErrors('license');
        $this->postJson('/admin/personnel', $this->personnelData(['license' => '12345']))->assertJsonValidationErrors('license');

        $assistant = UserType::where('name', UserType::ASSISTANT)->value('id');
        $this->postJson('/admin/personnel', $this->personnelData(['license' => null, 'usertype_id' => $assistant]))->assertOk();
    }

    public function test_the_license_is_normalized_to_uppercase_and_must_be_unique(): void
    {
        $this->postJson('/admin/personnel', $this->personnelData(['license' => 'q40000001']))->assertOk();
        $this->assertDatabaseHas('users', ['dni' => '40000001', 'license' => 'Q40000001']);

        $this->postJson('/admin/personnel', $this->personnelData(['dni' => '40000002', 'email' => 'otro@rsu.test']))
            ->assertJsonValidationErrors('license');
    }

    public function test_the_email_must_be_valid_and_unique(): void
    {
        $this->postJson('/admin/personnel', $this->personnelData(['email' => 'no-es-correo']))->assertJsonValidationErrors('email');

        $this->postJson('/admin/personnel', $this->personnelData())->assertOk();
        $this->postJson('/admin/personnel', $this->personnelData(['dni' => '40000002', 'license' => 'Q40000002']))
            ->assertJsonValidationErrors('email');
    }

    public function test_personnel_must_be_adults(): void
    {
        $this->postJson('/admin/personnel', $this->personnelData(['birthdate' => now()->subYears(17)->toDateString()]))
            ->assertJsonValidationErrors('birthdate');
    }

    public function test_the_password_is_only_required_on_creation(): void
    {
        $this->postJson('/admin/personnel', $this->personnelData(['password' => null]))->assertJsonValidationErrors('password');
        $this->postJson('/admin/personnel', $this->personnelData())->assertOk();

        $person = User::where('dni', '40000001')->firstOrFail();
        $this->putJson("/admin/personnel/{$person->id}", $this->personnelData(['name' => 'Nuevo Nombre', 'password' => null]))->assertOk();

        $person->refresh();
        $this->assertSame('Nuevo Nombre', $person->name);
        $this->assertTrue(Hash::check('clave123', $person->password));
    }

    public function test_only_operational_personnel_is_listed(): void
    {
        $this->postJson('/admin/personnel', $this->personnelData())->assertOk();

        // DataTables consulta con AJAX (X-Requested-With), no solo con "Accept: json".
        $this->getJson(
            '/admin/personnel?draw=1&start=0&length=10&columns[0][data]=dni&columns[0][searchable]=true&columns[0][orderable]=true',
            ['X-Requested-With' => 'XMLHttpRequest']
        )
            ->assertOk()
            ->assertJsonPath('recordsTotal', 1); // el usuario administrador (sin función) no aparece
    }

    public function test_the_logged_in_user_cannot_delete_themselves(): void
    {
        $me = User::factory()->create(['usertype_id' => UserType::where('name', UserType::ASSISTANT)->value('id')]);
        $this->actingAs($me);

        $this->deleteJson("/admin/personnel/{$me->id}")->assertStatus(409);
    }

    public function test_predefined_functions_cannot_be_deleted_or_renamed(): void
    {
        $driver = UserType::where('name', UserType::DRIVER)->firstOrFail();

        $this->deleteJson("/admin/usertypes/{$driver->id}")->assertStatus(409);
        $this->assertDatabaseHas('usertypes', ['name' => UserType::DRIVER]);

        $this->putJson("/admin/usertypes/{$driver->id}", ['name' => 'Chofer', 'description' => 'Nueva descripción'])->assertOk();
        $driver->refresh();
        $this->assertSame(UserType::DRIVER, $driver->name);
        $this->assertSame('Nueva descripción', $driver->description);
    }

    public function test_custom_functions_can_be_created_and_deleted_unless_in_use(): void
    {
        $this->postJson('/admin/usertypes', ['name' => 'Supervisor'])->assertOk();
        $supervisor = UserType::where('name', 'Supervisor')->firstOrFail();
        $this->assertFalse($supervisor->protected);

        $this->postJson('/admin/personnel', $this->personnelData(['usertype_id' => $supervisor->id, 'license' => null]))->assertOk();
        $this->deleteJson("/admin/usertypes/{$supervisor->id}")->assertStatus(409);

        User::where('dni', '40000001')->delete();
        $this->deleteJson("/admin/usertypes/{$supervisor->id}")->assertOk();
    }

    public function test_schedules_accept_overnight_ranges_but_not_empty_ones(): void
    {
        $this->postJson('/admin/schedules', ['name' => 'Noche', 'time_start' => '20:00', 'time_end' => '04:00'])->assertOk();
        $this->postJson('/admin/schedules', ['name' => 'Vacío', 'time_start' => '08:00', 'time_end' => '08:00'])
            ->assertJsonValidationErrors('time_end');
        $this->postJson('/admin/schedules', ['name' => 'Mal', 'time_start' => '8am', 'time_end' => '12:00'])
            ->assertJsonValidationErrors('time_start');

        $this->assertSame(1, Schedule::count());
    }
}
