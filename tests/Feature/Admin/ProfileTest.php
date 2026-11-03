<?php

namespace Tests\Feature\Admin;

use App\Models\Profile;
use App\Models\User;
use App\Support\Permissions;

/** Perfiles de acceso («tipos de usuario»): conjuntos de permisos que se asignan de una vez. */
class ProfileTest extends AdminTestCase
{
    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

    private function profile(string $name = 'Operaciones', array $permissions = ['colors.view', 'brands.view']): Profile
    {
        $profile = Profile::create(['name' => $name, 'description' => 'Perfil de prueba']);
        $profile->syncPermissions($permissions);

        return $profile;
    }

    private function save(array $data, ?Profile $profile = null)
    {
        return $profile
            ? $this->putJson("/admin/profiles/{$profile->id}", $data)
            : $this->postJson('/admin/profiles', $data);
    }

    private function limitedActor(array $permissions): User
    {
        $profile = Profile::create(['name' => 'Gestor ' . Profile::count()]);
        $profile->syncPermissions($permissions);
        $actor = User::factory()->create(['profile_id' => $profile->id]);
        $this->actingAs($actor);

        return $actor;
    }

    // ---- Lo que trae el sistema ---------------------------------------------------------------------------------

    public function test_the_system_comes_with_the_administrator_and_the_proposed_profiles(): void
    {
        $names = Profile::orderBy('id')->pluck('name')->all();

        $this->assertSame(
            ['Administrador', 'Gestión vehicular', 'Control de personal', 'Programación y cambios', 'Solo consulta'],
            $names
        );
        $this->assertTrue(Profile::where('name', 'Administrador')->first()->is_admin);
        $this->assertSame(1, Profile::where('is_admin', true)->count());
    }

    public function test_the_default_profiles_give_their_module(): void
    {
        $this->assertEqualsCanonicalizing(Permissions::keysIn('fleet'), Profile::where('name', 'Gestión vehicular')->first()->permissionKeys());
        $this->assertEqualsCanonicalizing(Permissions::keysIn('personnel'), Profile::where('name', 'Control de personal')->first()->permissionKeys());
        $this->assertContains('scheduling.create', Profile::where('name', 'Programación y cambios')->first()->permissionKeys());
        $this->assertContains('dashboard.view', Profile::where('name', 'Programación y cambios')->first()->permissionKeys());
        $this->assertNotContains('colors.view', Profile::where('name', 'Programación y cambios')->first()->permissionKeys());
    }

    public function test_the_administrator_profile_has_every_permission(): void
    {
        $this->assertEqualsCanonicalizing(Permissions::all(), Profile::administrator()->permissionKeys());
    }

    // ---- Listado ------------------------------------------------------------------------------------------------

    public function test_the_list_shows_users_and_permissions_per_profile(): void
    {
        $this->profile('Operaciones', ['colors.view', 'brands.view']);
        User::factory()->withProfile('Operaciones')->create();

        $rows = collect($this->getJson('/admin/profiles?draw=1&start=0&length=20', self::AJAX)->assertOk()->json('data'));
        $row = $rows->first(fn ($r) => str_contains($r['name'], 'Operaciones'));

        $this->assertSame(1, $row['users_count']);
        $this->assertStringContainsString('2 de ' . count(Permissions::all()) . ' permisos', $row['permissions_total']);
    }

    public function test_the_administrator_row_is_marked_and_locked(): void
    {
        $rows = collect($this->getJson('/admin/profiles?draw=1&start=0&length=20', self::AJAX)->json('data'));
        $row = $rows->first(fn ($r) => str_contains($r['name'], 'Administrador'));

        $this->assertStringContainsString('Acceso total', $row['name']);
        $this->assertStringContainsString('Todos', $row['permissions_total']);
        $this->assertStringNotContainsString('btnEditar', $row['actions']);
        $this->assertStringNotContainsString('frmEliminar', $row['actions']);
        $this->assertStringContainsString('btn-icon-locked', $row['actions']);
    }

    public function test_the_list_page_renders(): void
    {
        $this->get('/admin/profiles')->assertOk()->assertSee('Perfiles de acceso')->assertSee('Nuevo perfil');
    }

    // ---- Alta ---------------------------------------------------------------------------------------------------

    public function test_the_create_page_shows_the_matrix_without_a_base_profile(): void
    {
        $html = $this->get('/admin/profiles/create')->assertOk()
            ->assertSee('Nombre del perfil')
            ->assertSee('Crear perfil')
            ->assertSee('Todo el módulo')
            ->getContent();

        $this->assertStringNotContainsString('data-default', $html);
        $this->assertStringNotContainsString('id="profileSelect"', $html);
    }

    public function test_a_profile_can_be_created_with_its_permissions(): void
    {
        $this->save(['name' => 'Supervisión', 'description' => 'Ve todo el personal', 'permissions' => ['employees.view', 'contracts.view']])
            ->assertOk()->assertJsonPath('redirect', route('admin.profiles.index'));

        $profile = Profile::where('name', 'Supervisión')->firstOrFail();
        $this->assertSame('Ve todo el personal', $profile->description);
        $this->assertFalse($profile->is_admin);
        $this->assertEqualsCanonicalizing(['employees.view', 'contracts.view'], $profile->permissionKeys());
    }

    public function test_the_view_permission_is_added_when_another_action_is_chosen(): void
    {
        $this->save(['name' => 'Editores', 'permissions' => ['colors.edit', 'zones.map-view']])->assertOk();

        $this->assertEqualsCanonicalizing(
            ['colors.edit', 'colors.view', 'zones.map-view', 'zones.view'],
            Profile::where('name', 'Editores')->first()->permissionKeys()
        );
    }

    public function test_unknown_permissions_are_ignored_when_saving_a_profile(): void
    {
        $this->save(['name' => 'Raro', 'permissions' => ['colors.view', 'inventado.view']])->assertOk();

        $this->assertSame(['colors.view'], Profile::where('name', 'Raro')->first()->permissionKeys());
    }

    public function test_a_profile_without_permissions_is_allowed(): void
    {
        $this->save(['name' => 'Vacío'])->assertOk();

        $this->assertSame([], Profile::where('name', 'Vacío')->first()->permissionKeys());
    }

    public function test_the_name_is_required_unique_and_short(): void
    {
        $this->save([])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->save(['name' => 'Solo consulta'])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->save(['name' => str_repeat('a', 101)])->assertStatus(422)->assertJsonValidationErrors('name');
    }

    public function test_the_permissions_must_be_a_list(): void
    {
        $this->save(['name' => 'Mal', 'permissions' => 'colors.view'])->assertStatus(422)->assertJsonValidationErrors('permissions');
    }

    // ---- Edición ------------------------------------------------------------------------------------------------

    public function test_the_edit_page_shows_the_current_permissions_checked(): void
    {
        $profile = $this->profile('Operaciones', ['colors.view', 'colors.edit']);

        $html = $this->get("/admin/profiles/{$profile->id}/edit")->assertOk()->assertSee('Operaciones')->getContent();

        preg_match_all('/<input type="checkbox" name="permissions\[\]" value="([^"]+)"[^>]*>/', $html, $inputs, PREG_SET_ORDER);
        $checked = array_map(fn ($i) => $i[1], array_filter($inputs, fn ($i) => str_contains($i[0], ' checked')));

        $this->assertEqualsCanonicalizing(['colors.view', 'colors.edit'], array_values($checked));
    }

    public function test_a_profile_can_be_edited(): void
    {
        $profile = $this->profile('Operaciones', ['colors.view']);

        $this->save(['name' => 'Operaciones 2', 'description' => 'Nueva', 'permissions' => ['brands.view', 'brands.create']], $profile)->assertOk();

        $profile->refresh();
        $this->assertSame('Operaciones 2', $profile->name);
        $this->assertEqualsCanonicalizing(['brands.view', 'brands.create'], $profile->permissionKeys());
    }

    public function test_the_name_uniqueness_ignores_the_profile_itself(): void
    {
        $profile = $this->profile('Operaciones');

        $this->save(['name' => 'Operaciones', 'permissions' => ['colors.view']], $profile)->assertOk();
        $this->save(['name' => 'Solo consulta'], $profile)->assertStatus(422)->assertJsonValidationErrors('name');
    }

    public function test_editing_a_profile_changes_what_its_users_can_do(): void
    {
        $profile = $this->profile('Operaciones', ['colors.view']);
        $user = User::factory()->withProfile($profile)->create();

        $this->assertNotContains('brands.view', $user->permissionKeys());

        $this->save(['name' => 'Operaciones', 'permissions' => ['colors.view', 'brands.view']], $profile)->assertOk();

        $this->assertContains('brands.view', $user->fresh()->permissionKeys());
    }

    public function test_the_individual_adjustments_survive_a_change_of_profile(): void
    {
        $profile = $this->profile('Operaciones', ['colors.view']);
        $user = User::factory()->withProfile($profile)->create();
        $user->permissionOverrides()->create(['permission' => 'zones.view', 'granted' => true]);

        $this->save(['name' => 'Operaciones', 'permissions' => ['brands.view']], $profile)->assertOk();

        $this->assertEqualsCanonicalizing(['brands.view', 'zones.view'], $user->fresh()->permissionKeys());
    }

    // ---- El administrador ---------------------------------------------------------------------------------------

    public function test_the_administrator_profile_opens_read_only(): void
    {
        $admin = Profile::administrator();

        $this->get("/admin/profiles/{$admin->id}/edit")->assertOk()
            ->assertSee('Este perfil tiene acceso total')
            ->assertDontSee('Guardar cambios');
    }

    public function test_the_administrator_profile_cannot_be_changed_or_deleted(): void
    {
        $admin = Profile::administrator();

        $this->save(['name' => 'Otro nombre', 'permissions' => []], $admin)->assertStatus(409);
        $this->deleteJson("/admin/profiles/{$admin->id}")->assertStatus(409);

        $this->assertSame('Administrador', $admin->fresh()->name);
        $this->assertTrue($admin->fresh()->is_admin);
    }

    // ---- Eliminación --------------------------------------------------------------------------------------------

    public function test_a_profile_without_users_can_be_deleted_with_its_permissions(): void
    {
        $profile = $this->profile();

        $this->deleteJson("/admin/profiles/{$profile->id}")->assertOk()->assertJsonPath('message', 'Perfil eliminado');

        $this->assertDatabaseMissing('profiles', ['id' => $profile->id]);
        $this->assertDatabaseMissing('profile_permissions', ['profile_id' => $profile->id]);
    }

    public function test_a_profile_in_use_cannot_be_deleted(): void
    {
        $profile = $this->profile();
        User::factory()->withProfile($profile)->create();
        User::factory()->withProfile($profile)->create();

        $this->deleteJson("/admin/profiles/{$profile->id}")->assertStatus(409)->assertJsonPath('message', fn ($m) => str_contains($m, '2 usuarios'));

        $this->assertDatabaseHas('profiles', ['id' => $profile->id]);
    }

    // ---- Quién puede gestionar perfiles -------------------------------------------------------------------------

    public function test_each_action_of_the_module_needs_its_permission(): void
    {
        $profile = $this->profile();
        $this->limitedActor(['profiles.view']);

        $this->get('/admin/profiles')->assertOk();
        $this->get('/admin/profiles/create')->assertStatus(403);
        $this->postJson('/admin/profiles', ['name' => 'Nuevo'])->assertStatus(403);
        $this->get("/admin/profiles/{$profile->id}/edit")->assertStatus(403);
        $this->putJson("/admin/profiles/{$profile->id}", ['name' => 'X'])->assertStatus(403);
        $this->deleteJson("/admin/profiles/{$profile->id}")->assertStatus(403);
    }

    public function test_a_manager_cannot_put_permissions_they_do_not_have_in_a_profile(): void
    {
        $this->limitedActor(['profiles.view', 'profiles.create', 'colors.view']);

        $this->save(['name' => 'Ampliado', 'permissions' => ['colors.view', 'vehicles.view', 'users.manage']])->assertOk();

        $this->assertSame(['colors.view'], Profile::where('name', 'Ampliado')->first()->permissionKeys());
    }

    public function test_what_a_manager_cannot_reach_stays_in_the_profile_when_they_edit_it(): void
    {
        $profile = $this->profile('Mixto', ['colors.view', 'colors.create', 'vehicles.view']);
        $this->limitedActor(['profiles.view', 'profiles.edit', 'colors.view', 'colors.create']);

        $this->save(['name' => 'Mixto', 'permissions' => ['colors.view']], $profile)->assertOk();

        $this->assertEqualsCanonicalizing(['colors.view', 'vehicles.view'], $profile->fresh()->permissionKeys());
    }

    public function test_the_matrix_locks_the_permissions_the_manager_does_not_have(): void
    {
        $this->limitedActor(['profiles.view', 'profiles.create', 'colors.view']);

        $html = $this->get('/admin/profiles/create')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/value="vehicles\.view"[^>]*data-locked="1" disabled/', $html);
        $this->assertDoesNotMatchRegularExpression('/value="colors\.view"[^>]*disabled/', $html);
    }
}
