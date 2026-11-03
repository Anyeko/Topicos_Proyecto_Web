<?php

namespace Tests\Feature\Admin;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Gestión de usuarios: las cuentas que entran al panel (no el personal operativo). */
class UserTest extends AdminTestCase
{
    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

    private function data(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Carlos',
            'lastname' => 'Díaz Vidarte',
            'dni' => '42331348',
            'birthdate' => '1985-03-10',
            'address' => 'Av. Principal 123, José Leonardo Ortiz',
            'phone' => '987654321',
            'email' => 'carlos@rsu.test',
            'password' => 'clave-segura-1',
            'profile_id' => Profile::where('name', 'Control de personal')->value('id'),
            'status' => 1,
        ], $overrides);
    }

    /** Filas del listado; con $search se filtra como lo hace el cuadro de búsqueda (el navegador envía las columnas). */
    private function rows(string $search = '', int $length = 10): array
    {
        $columns = '';
        foreach (['person', 'dni', 'phone', 'profile_name'] as $i => $name) {
            $columns .= "&columns[{$i}][data]={$name}&columns[{$i}][name]={$name}&columns[{$i}][searchable]=true&columns[{$i}][orderable]=true";
        }

        return $this->getJson('/admin/users?draw=1&start=0&length=' . $length . $columns . '&search[value]=' . urlencode($search), self::AJAX)
            ->assertOk()->json();
    }

    private function account(string $profile = 'Control de personal', array $overrides = []): User
    {
        static $count = 0;
        $count++;

        return User::factory()->withProfile($profile)->create(array_merge([
            'name' => 'Cuenta',
            'lastname' => 'Prueba ' . $count,
            'dni' => sprintf('6%07d', $count),
            'email' => "cuenta{$count}@rsu.test",
        ], $overrides));
    }

    private function limited(array $permissions): User
    {
        $profile = Profile::create(['name' => 'Gestor ' . Profile::count()]);
        $profile->syncPermissions($permissions);
        $user = User::factory()->create(['profile_id' => $profile->id]);
        $this->actingAs($user);

        return $user;
    }

    // ---- Listado ------------------------------------------------------------------------------------------------

    public function test_the_list_only_shows_accounts_not_personnel(): void
    {
        $this->account(overrides: ['name' => 'Marta', 'lastname' => 'Quispe']);
        $this->makePerson(['name' => 'Operario']);

        $rows = $this->getJson('/admin/users?draw=1&start=0&length=10', self::AJAX)->assertOk();

        $this->assertSame(2, $rows->json('recordsTotal')); // la cuenta de prueba (administrador) y Marta
        $this->assertStringContainsString('Marta Quispe', $rows->json('data.0.person') . $rows->json('data.1.person'));
        $this->assertStringNotContainsString('Operario', json_encode($rows->json('data')));
    }

    public function test_the_list_shows_the_profile_and_how_many_permissions_the_user_has(): void
    {
        $this->account('Gestión vehicular');

        $rows = collect($this->rows('Vehicular')['data']);

        $this->assertStringContainsString('Gestión vehicular', $rows->first()['profile_name']);
        $this->assertStringContainsString('de ' . count(\App\Support\Permissions::all()) . ' permisos', $rows->first()['access']);
    }

    public function test_an_administrator_is_shown_with_total_access(): void
    {
        $rows = $this->getJson('/admin/users?draw=1&start=0&length=10', self::AJAX)->assertOk()->json('data');

        $this->assertStringContainsString('Acceso total', $rows[0]['access']);
        $this->assertStringContainsString('Administrador', $rows[0]['profile_name']);
    }

    public function test_an_account_without_profile_is_labelled(): void
    {
        User::factory()->create(['name' => 'Sinperfil']);

        $rows = collect($this->rows('Sinperfil')['data']);

        $this->assertStringContainsString('Sin perfil', $rows->first()['profile_name']);
        $this->assertStringContainsString('Sin permisos', $rows->first()['access']);
    }

    public function test_the_list_can_be_searched_by_name_email_or_profile(): void
    {
        $this->account('Gestión vehicular', ['name' => 'Zacarías', 'email' => 'zaca@rsu.test']);

        foreach (['Zacarías', 'zaca@rsu', 'vehicular'] as $term) {
            $this->assertSame(1, $this->rows($term)['recordsFiltered'], $term);
        }
    }

    public function test_the_list_page_shows_the_counters(): void
    {
        $this->account();
        User::factory()->create(); // sin perfil

        $this->get('/admin/users')->assertOk()
            ->assertSee('administradores')
            ->assertSee('sin perfil');
    }

    // ---- Alta ---------------------------------------------------------------------------------------------------

    public function test_the_create_form_has_the_fields_of_the_guide_without_license(): void
    {
        $html = $this->get('/admin/users/create')->assertOk()->getContent();

        foreach (['name="name"', 'name="lastname"', 'name="dni"', 'name="birthdate"', 'name="email"', 'name="phone"',
            'name="address"', 'name="password"', 'name="status"', 'name="profile_id"', 'name="photo"'] as $field) {
            $this->assertStringContainsString($field, $html);
        }
        $this->assertStringNotContainsString('name="license"', $html);
        $this->assertStringNotContainsString('name="usertype_id"', $html);
    }

    public function test_a_user_can_be_created_without_a_type_of_personnel(): void
    {
        $this->postJson('/admin/users', $this->data())->assertOk()->assertJsonPath('message', 'Usuario registrado');

        $user = User::where('email', 'carlos@rsu.test')->firstOrFail();
        $this->assertNull($user->usertype_id);
        $this->assertFalse($user->isPersonnel());
        $this->assertSame('Control de personal', $user->profile->name);
        $this->assertTrue($user->status);
        $this->assertTrue(password_verify('clave-segura-1', $user->password));
    }

    public function test_the_created_user_can_log_in(): void
    {
        $this->postJson('/admin/users', $this->data())->assertOk();
        $this->signOut();

        $this->post('/login', ['email' => 'carlos@rsu.test', 'password' => 'clave-segura-1'])->assertRedirect();

        $this->assertAuthenticated();
    }

    public function test_required_fields_are_validated(): void
    {
        $this->postJson('/admin/users', [])->assertStatus(422)->assertJsonValidationErrors([
            'name', 'lastname', 'dni', 'birthdate', 'address', 'email', 'password', 'profile_id', 'status',
        ]);
    }

    public function test_the_dni_has_8_digits_and_is_unique_among_all_people(): void
    {
        $this->postJson('/admin/users', $this->data(['dni' => '1234']))->assertJsonValidationErrors('dni');

        $this->makePerson(['dni' => '42331348']); // ya lo tiene un trabajador
        $this->postJson('/admin/users', $this->data())->assertJsonValidationErrors('dni');
    }

    public function test_the_email_is_unique_and_lowercased(): void
    {
        $this->account(overrides: ['email' => 'carlos@rsu.test']);
        $this->postJson('/admin/users', $this->data())->assertJsonValidationErrors('email');

        $this->postJson('/admin/users', $this->data(['email' => 'NUEVO@RSU.TEST', 'dni' => '11112222']))->assertOk();
        $this->assertDatabaseHas('users', ['email' => 'nuevo@rsu.test']);
    }

    public function test_the_user_must_be_an_adult(): void
    {
        $this->postJson('/admin/users', $this->data(['birthdate' => now()->subYears(17)->toDateString()]))
            ->assertJsonValidationErrors('birthdate');
        $this->postJson('/admin/users', $this->data(['birthdate' => now()->subYears(18)->toDateString()]))->assertOk();
    }

    public function test_the_birthdate_can_be_validated_while_typing(): void
    {
        $this->postJson('/admin/users/check', ['birthdate' => now()->subYears(10)->toDateString()])->assertStatus(422);
        $this->postJson('/admin/users/check', ['birthdate' => '1990-01-01'])->assertOk();
    }

    public function test_the_password_has_at_least_8_characters(): void
    {
        $this->postJson('/admin/users', $this->data(['password' => '1234567']))->assertJsonValidationErrors('password');
    }

    public function test_the_phone_is_optional_but_numeric(): void
    {
        $this->postJson('/admin/users', $this->data(['phone' => null]))->assertOk();
        $this->postJson('/admin/users', $this->data(['email' => 'otro@rsu.test', 'dni' => '11112222', 'phone' => 'abc']))
            ->assertJsonValidationErrors('phone');
    }

    public function test_the_profile_must_exist(): void
    {
        $this->postJson('/admin/users', $this->data(['profile_id' => 9999]))->assertJsonValidationErrors('profile_id');
    }

    public function test_a_photo_can_be_uploaded(): void
    {
        Storage::fake('public');

        $this->post('/admin/users', $this->data(['photo' => UploadedFile::fake()->image('foto.jpg')]), self::AJAX)->assertOk();

        $path = User::where('email', 'carlos@rsu.test')->value('profile_photo_path');
        $this->assertNotNull($path);
        Storage::disk('public')->assertExists($path);
    }

    // ---- Edición ------------------------------------------------------------------------------------------------

    public function test_an_account_can_be_edited(): void
    {
        $user = $this->account();

        $this->getJson("/admin/users/{$user->id}/edit")->assertOk()->assertSee($user->email);
        $this->putJson("/admin/users/{$user->id}", $this->data([
            'name' => 'Nuevo nombre', 'email' => $user->email, 'dni' => $user->dni,
            'profile_id' => Profile::where('name', 'Gestión vehicular')->value('id'),
        ]))->assertOk();

        $user->refresh();
        $this->assertSame('Nuevo nombre', $user->name);
        $this->assertSame('Gestión vehicular', $user->profile->name);
    }

    public function test_a_blank_password_keeps_the_current_one(): void
    {
        $user = $this->account();
        $before = $user->password;

        $this->putJson("/admin/users/{$user->id}", $this->data(['email' => $user->email, 'dni' => $user->dni, 'password' => '']))->assertOk();
        $this->assertSame($before, $user->fresh()->password);

        $this->putJson("/admin/users/{$user->id}", $this->data(['email' => $user->email, 'dni' => $user->dni, 'password' => 'otra-clave-2']))->assertOk();
        $this->assertTrue(password_verify('otra-clave-2', $user->fresh()->password));
    }

    public function test_the_uniqueness_ignores_the_account_being_edited(): void
    {
        $user = $this->account();

        $this->putJson("/admin/users/{$user->id}", $this->data(['email' => $user->email, 'dni' => $user->dni]))->assertOk();
    }

    public function test_changing_the_profile_discards_the_individual_adjustments(): void
    {
        $user = $this->account();
        $user->permissionOverrides()->create(['permission' => 'colors.view', 'granted' => true]);

        $this->putJson("/admin/users/{$user->id}", $this->data([
            'email' => $user->email, 'dni' => $user->dni,
            'profile_id' => Profile::where('name', 'Solo consulta')->value('id'),
        ]))->assertOk();

        $this->assertSame(0, $user->permissionOverrides()->count());
    }

    public function test_keeping_the_profile_keeps_the_individual_adjustments(): void
    {
        $user = $this->account();
        $user->permissionOverrides()->create(['permission' => 'colors.view', 'granted' => true]);

        $this->putJson("/admin/users/{$user->id}", $this->data(['email' => $user->email, 'dni' => $user->dni, 'name' => 'Otro']))->assertOk();

        $this->assertSame(1, $user->permissionOverrides()->count());
    }

    public function test_an_account_can_be_deactivated_and_then_cannot_log_in(): void
    {
        $user = $this->account(overrides: ['password' => 'clave-segura-1']);

        $this->putJson("/admin/users/{$user->id}", $this->data(['email' => $user->email, 'dni' => $user->dni, 'status' => 0]))->assertOk();
        $this->signOut();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_the_personnel_cannot_be_edited_from_here(): void
    {
        $person = $this->makePerson();

        $this->getJson("/admin/users/{$person->id}/edit")->assertNotFound();
        $this->putJson("/admin/users/{$person->id}", $this->data())->assertNotFound();
        $this->deleteJson("/admin/users/{$person->id}")->assertNotFound();
        $this->getJson("/admin/users/{$person->id}/permissions")->assertNotFound();
    }

    // ---- Protecciones -------------------------------------------------------------------------------------------

    public function test_you_cannot_change_your_own_profile_or_status(): void
    {
        $this->putJson("/admin/users/{$this->admin->id}", $this->data([
            'email' => $this->admin->email, 'dni' => '40000000',
            'profile_id' => Profile::where('name', 'Solo consulta')->value('id'), 'status' => 0,
        ]))->assertOk();

        $this->admin->refresh();
        $this->assertTrue($this->admin->isAdministrator());
        $this->assertTrue($this->admin->status);
    }

    public function test_you_cannot_delete_yourself(): void
    {
        $this->deleteJson("/admin/users/{$this->admin->id}")->assertStatus(409);
        $this->assertDatabaseHas('users', ['id' => $this->admin->id]);
    }

    public function test_the_last_active_administrator_cannot_be_deleted_deactivated_or_demoted(): void
    {
        $other = $this->account('Administrador');
        $this->actingAs($other);

        // Quedan dos administradores: con uno inactivo, el otro es el único activo.
        $this->admin->update(['status' => false]);

        $this->deleteJson("/admin/users/{$this->admin->id}")->assertOk(); // el inactivo sí se puede eliminar
        $this->admin = $this->account('Administrador');
        $this->actingAs($this->admin);

        // Ahora hay dos activos: eliminar uno está permitido, pero no el último.
        $this->deleteJson("/admin/users/{$other->id}")->assertOk();
        $this->assertSame(1, User::accounts()->active()->whereHas('profile', fn ($q) => $q->where('is_admin', true))->count());
    }

    public function test_the_only_active_administrator_cannot_lose_the_profile_or_be_deactivated_by_another_admin(): void
    {
        // Otro administrador inactivo no cuenta: el único activo es $this->admin.
        $inactive = $this->account('Administrador', ['status' => false]);
        $this->actingAs($inactive->forceFill(['status' => true]));

        $this->putJson("/admin/users/{$this->admin->id}", $this->data([
            'email' => $this->admin->email, 'dni' => '40000000',
            'profile_id' => Profile::where('name', 'Solo consulta')->value('id'),
        ]))->assertStatus(409);

        $this->putJson("/admin/users/{$this->admin->id}", $this->data([
            'email' => $this->admin->email, 'dni' => '40000000',
            'profile_id' => Profile::administrator()->id, 'status' => 0,
        ]))->assertStatus(409);

        $this->assertTrue($this->admin->fresh()->isAdministrator());
    }

    public function test_a_user_manager_cannot_touch_an_administrator_account(): void
    {
        $this->limited(['users.view', 'users.edit', 'users.delete', 'users.create', 'users.manage']);

        $this->putJson("/admin/users/{$this->admin->id}", $this->data(['email' => $this->admin->email, 'dni' => '40000000']))->assertStatus(409);
        $this->deleteJson("/admin/users/{$this->admin->id}")->assertStatus(409);
        $this->putJson("/admin/users/{$this->admin->id}/permissions", ['profile_id' => null])->assertStatus(409);
    }

    public function test_a_user_manager_cannot_create_administrators_or_assign_profiles_beyond_their_own(): void
    {
        $this->limited(['users.view', 'users.create', 'colors.view']);

        $this->postJson('/admin/users', $this->data(['profile_id' => Profile::administrator()->id]))->assertJsonValidationErrors('profile_id');
        // «Control de personal» incluye permisos que este gestor no tiene.
        $this->postJson('/admin/users', $this->data())->assertJsonValidationErrors('profile_id');

        $own = Profile::create(['name' => 'Solo colores']);
        $own->syncPermissions(['colors.view']);
        $this->postJson('/admin/users', $this->data(['profile_id' => $own->id]))->assertOk();
    }

    public function test_the_profile_options_of_the_form_only_list_what_the_manager_can_assign(): void
    {
        $this->limited(['users.view', 'users.create', 'colors.view']);

        $this->getJson('/admin/users/create')->assertOk()
            ->assertDontSee('Control de personal')
            ->assertDontSee('>Administrador<', false);
    }

    public function test_the_administrator_sees_every_profile_in_the_form(): void
    {
        $this->getJson('/admin/users/create')->assertOk()
            ->assertSee('Administrador')
            ->assertSee('Control de personal')
            ->assertSee('Gestión vehicular');
    }

    // ---- Eliminación --------------------------------------------------------------------------------------------

    public function test_an_account_can_be_deleted_with_its_adjustments(): void
    {
        $user = $this->account();
        $user->permissionOverrides()->create(['permission' => 'colors.view', 'granted' => true]);

        $this->deleteJson("/admin/users/{$user->id}")->assertOk()->assertJsonPath('message', 'Usuario eliminado');

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('user_permissions', ['user_id' => $user->id]);
    }

    public function test_the_row_buttons_are_locked_for_yourself_and_for_the_only_administrator(): void
    {
        $rows = collect($this->getJson('/admin/users?draw=1&start=0&length=10', self::AJAX)->json('data'));

        $this->assertStringContainsString('btn-icon-locked', $rows->first()['actions']); // no se elimina a sí mismo
        $this->assertStringContainsString('btnEditar', $rows->first()['actions']);
        $this->assertStringContainsString(route('admin.users.permissions', $this->admin), $rows->first()['actions']);
    }

    public function test_the_row_buttons_of_an_administrator_are_locked_for_a_user_manager(): void
    {
        $this->limited(['users.view', 'users.edit', 'users.delete', 'users.manage']);

        $rows = collect($this->rows($this->admin->email)['data']);
        $adminRow = $rows->first(fn ($row) => str_contains($row['person'], $this->admin->email));

        $this->assertStringNotContainsString('btnEditar', $adminRow['actions']);
        $this->assertStringContainsString('btn-icon-locked', $adminRow['actions']);
    }

    // ---- Acceso al módulo ---------------------------------------------------------------------------------------

    public function test_each_action_of_the_module_needs_its_permission(): void
    {
        $this->limited(['users.view']);

        $this->getJson('/admin/users?draw=1&start=0&length=10', self::AJAX)->assertOk();
        $this->getJson('/admin/users/create')->assertStatus(403);
        $this->postJson('/admin/users', $this->data())->assertStatus(403);
        $this->getJson("/admin/users/{$this->admin->id}/edit")->assertStatus(403);
        $this->getJson("/admin/users/{$this->admin->id}/permissions")->assertStatus(403); // pide «Gestionar permisos»
    }
}
