<?php

namespace Tests\Feature\Admin;

use App\Models\Schedule;
use App\Models\User;
use App\Models\UserType;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class PersonnelTest extends AdminTestCase
{
    private function personnelData(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Alejandro',
            'lastname' => 'Pérez Marrufo',
            'dni' => '40000001',
            'birthdate' => '1985-03-12',
            'license' => 'Q40000001',
            'phone' => '987654321',
            'address' => 'Av. Grau 123, José Leonardo Ortiz',
            'email' => 'alejandro@rsu.test',
            'password' => 'clave123',
            'status' => 1,
            'usertype_id' => UserType::where('name', UserType::DRIVER)->value('id'),
        ], $overrides);
    }

    public function test_personnel_can_be_registered_and_the_password_is_hashed(): void
    {
        $this->postJson('/admin/personnel', $this->personnelData())->assertOk();

        $person = User::where('dni', '40000001')->firstOrFail();
        $this->assertTrue(Hash::check('clave123', $person->password));
    }

    public function test_the_guide_fields_are_required_and_validated(): void
    {
        $this->postJson('/admin/personnel', $this->personnelData(['lastname' => '']))->assertJsonValidationErrors('lastname');
        $this->postJson('/admin/personnel', $this->personnelData(['address' => 'Calle 1']))->assertJsonValidationErrors('address');
        $this->postJson('/admin/personnel', $this->personnelData(['address' => '']))->assertJsonValidationErrors('address');
        $this->postJson('/admin/personnel', $this->personnelData(['phone' => '12ab']))->assertJsonValidationErrors('phone');
        $this->postJson('/admin/personnel', $this->personnelData(['status' => 'x']))->assertJsonValidationErrors('status');

        // El teléfono es opcional.
        $this->postJson('/admin/personnel', $this->personnelData(['phone' => null]))->assertOk();
        $this->assertDatabaseHas('users', ['dni' => '40000001', 'phone' => null, 'lastname' => 'Pérez Marrufo']);
    }

    public function test_personnel_can_be_registered_as_inactive_and_has_a_full_name(): void
    {
        $this->postJson('/admin/personnel', $this->personnelData(['status' => 0]))->assertOk();

        $person = User::where('dni', '40000001')->firstOrFail();
        $this->assertFalse($person->status);
        $this->assertSame('Alejandro Pérez Marrufo', $person->full_name);
    }

    public function test_the_search_finds_only_active_personnel_by_dni_name_or_surname(): void
    {
        $this->makePerson(['name' => 'Miguel', 'lastname' => 'Díaz Vidarte', 'dni' => '42331346']);
        $this->makePerson(['name' => 'Miguel', 'lastname' => 'Inactivo', 'dni' => '42331347', 'status' => false]);

        $this->getJson('/admin/personnel/search?q=vidarte')->assertOk()->assertJsonCount(1)->assertJsonPath('0.dni', '42331346');
        $this->getJson('/admin/personnel/search?q=miguel vid')->assertOk()->assertJsonCount(1);
        $this->getJson('/admin/personnel/search?q=4233134')->assertOk()->assertJsonCount(1); // el inactivo no aparece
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

    public function test_dni_and_phone_errors_say_numbers_only(): void
    {
        $response = $this->postJson('/admin/personnel', $this->personnelData(['dni' => '1234abcd', 'phone' => '98x']));

        $this->assertSame('El DNI debe tener 8 dígitos y solo números.', $response->json('errors.dni.0'));
        $this->assertSame('El teléfono debe tener entre 7 y 9 dígitos y solo números.', $response->json('errors.phone.0'));
    }

    public function test_the_live_check_reports_a_minor_birthdate_before_saving(): void
    {
        $this->postJson('/admin/personnel/check', ['birthdate' => now()->subYears(15)->toDateString()])
            ->assertJsonPath('errors.birthdate.0', 'El personal debe ser mayor de 18 años.');

        $this->postJson('/admin/personnel/check', ['birthdate' => '1990-01-01'])->assertOk();
    }

    public function test_the_photo_is_saved_on_creation_and_replaced_on_edit(): void
    {
        Storage::fake('public');

        $this->post('/admin/personnel', $this->personnelData(['photo' => UploadedFile::fake()->image('foto1.jpg')]), ['Accept' => 'application/json'])->assertOk();

        $person = User::where('dni', '40000001')->firstOrFail();
        $first = $person->profile_photo_path;
        $this->assertNotNull($first, 'La ruta de la foto debe guardarse en la base de datos.');
        Storage::disk('public')->assertExists($first);
        $this->assertStringContainsString($first, $person->photo_url);

        // Al editar con otra foto se guarda la nueva y se borra la anterior.
        $this->post("/admin/personnel/{$person->id}", $this->personnelData([
            '_method' => 'PUT', 'password' => null, 'photo' => UploadedFile::fake()->image('foto2.png'),
        ]), ['Accept' => 'application/json'])->assertOk();

        $second = $person->fresh()->profile_photo_path;
        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertExists($second);
        Storage::disk('public')->assertMissing($first);

        // Si se edita sin elegir foto, se conserva la que ya tenía.
        $this->putJson("/admin/personnel/{$person->id}", $this->personnelData(['password' => null]))->assertOk();
        $this->assertSame($second, $person->fresh()->profile_photo_path);
    }

    public function test_the_photo_must_be_an_image_of_at_most_2_mb(): void
    {
        Storage::fake('public');

        $this->post('/admin/personnel', $this->personnelData(['photo' => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')]), ['Accept' => 'application/json'])
            ->assertJsonValidationErrors('photo');
        $this->post('/admin/personnel', $this->personnelData(['photo' => UploadedFile::fake()->image('grande.jpg')->size(3000)]), ['Accept' => 'application/json'])
            ->assertJsonValidationErrors('photo');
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
        $me = User::factory()->administrator()->create(); // administrador: el personal no entra al panel
        $this->actingAs($me);

        $this->deleteJson("/admin/personnel/{$me->id}")->assertStatus(409);
    }

    public function test_the_personnel_types_list_has_no_origin_column(): void
    {
        $this->get('/admin/usertypes')->assertOk()->assertDontSee('Origen')->assertSee('Tipos de personal');

        $row = $this->getJson('/admin/usertypes?draw=1&start=0&length=10', ['X-Requested-With' => 'XMLHttpRequest'])->json('data.0');
        $this->assertArrayNotHasKey('kind', $row);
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
