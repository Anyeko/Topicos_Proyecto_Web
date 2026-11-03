<?php

namespace Tests\Feature\Admin;

use App\Models\Profile;
use App\Models\User;
use App\Support\Permissions;

/** Pantalla de permisos de un usuario: la matriz, el perfil base y los ajustes individuales. */
class UserPermissionsTest extends AdminTestCase
{
    private function account(?string $profile = 'Gestión vehicular'): User
    {
        static $count = 0;
        $count++;

        $user = $profile ? User::factory()->withProfile($profile) : User::factory();

        return $user->create(['name' => 'Cuenta', 'lastname' => 'Permisos ' . $count, 'email' => "permisos{$count}@rsu.test"]);
    }

    /** Permisos que la pantalla muestra marcados. @return array<int, string> */
    private function checkedIn(string $html): array
    {
        preg_match_all('/<input type="checkbox" name="permissions\[\]" value="([^"]+)"[^>]*>/', $html, $inputs, PREG_SET_ORDER);

        return array_values(array_map(
            fn ($input) => $input[1],
            array_filter($inputs, fn ($input) => str_contains($input[0], ' checked'))
        ));
    }

    /** Permisos de la matriz que aparecen bloqueados (disabled). */
    private function disabledIn(string $html): array
    {
        preg_match_all('/<input type="checkbox" name="permissions\[\]" value="([^"]+)"[^>]*>/', $html, $inputs, PREG_SET_ORDER);

        return array_values(array_map(
            fn ($input) => $input[1],
            array_filter($inputs, fn ($input) => str_contains($input[0], ' disabled'))
        ));
    }

    private function save(User $user, array $permissions, mixed $profile = 'keep')
    {
        return $this->putJson("/admin/users/{$user->id}/permissions", [
            'profile_id' => $profile === 'keep' ? $user->profile_id : $profile,
            'permissions' => $permissions,
        ]);
    }

    private function limitedActor(array $permissions): User
    {
        $profile = Profile::create(['name' => 'Gestor ' . Profile::count()]);
        $profile->syncPermissions($permissions);
        $actor = User::factory()->create(['profile_id' => $profile->id]);
        $this->actingAs($actor);

        return $actor;
    }

    // ---- La pantalla --------------------------------------------------------------------------------------------

    public function test_the_page_shows_the_matrix_with_the_permissions_of_the_user_checked(): void
    {
        $user = $this->account('Gestión vehicular');

        $html = $this->get("/admin/users/{$user->id}/permissions")->assertOk()->getContent();

        $this->assertEqualsCanonicalizing(Permissions::keysIn('fleet'), $this->checkedIn($html));
        $this->assertStringContainsString('Gestión de vehículos', $html);
        $this->assertStringContainsString('Todo el módulo', $html);
        $this->assertStringContainsString('Marcar todo', $html);
        $this->assertStringContainsString('Gestionar imágenes', $html);
    }

    public function test_the_matrix_lists_every_permission_of_the_catalog_once(): void
    {
        $user = $this->account(null);

        $html = $this->get("/admin/users/{$user->id}/permissions")->assertOk()->getContent();
        preg_match_all('/name="permissions\[\]" value="([^"]+)"/', $html, $all);

        $this->assertEqualsCanonicalizing(Permissions::all(), $all[1]);
    }

    public function test_the_page_shows_the_user_and_the_profile_selector(): void
    {
        $user = $this->account('Control de personal');

        $this->get("/admin/users/{$user->id}/permissions")->assertOk()
            ->assertSee($user->email)
            ->assertSee('Perfil base')
            ->assertSee('Control de personal')
            ->assertSee('Guardar permisos');
    }

    public function test_the_page_marks_what_comes_from_the_profile_and_what_was_adjusted(): void
    {
        $user = $this->account('Solo consulta');
        $user->permissionOverrides()->create(['permission' => 'colors.create', 'granted' => true]);
        $user->permissionOverrides()->create(['permission' => 'dashboard.view', 'granted' => false]);

        $html = $this->get("/admin/users/{$user->id}/permissions")->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/value="colors\.create"[^>]*data-default="0"[^>]* checked/', $html); // añadido
        $this->assertMatchesRegularExpression('/value="dashboard\.view"[^>]*data-default="1"(?![^>]* checked)/', $html); // quitado
        $this->assertMatchesRegularExpression('/value="colors\.view"[^>]*data-default="1"[^>]* checked/', $html); // del perfil
    }

    public function test_the_profile_selector_carries_the_permissions_of_every_profile(): void
    {
        $user = $this->account();

        $this->get("/admin/users/{$user->id}/permissions")->assertOk()
            ->assertSee('window.pmProfiles', false)
            ->assertSee('"Solo consulta"', false)
            ->assertSee('"colors.view"', false);
    }

    public function test_an_administrator_is_shown_with_everything_checked_and_locked(): void
    {
        $other = $this->account('Administrador');

        $html = $this->get("/admin/users/{$other->id}/permissions")->assertOk()->assertSee('Tiene acceso total')->getContent();

        $this->assertEqualsCanonicalizing(Permissions::all(), $this->checkedIn($html));
        $this->assertEqualsCanonicalizing(Permissions::all(), $this->disabledIn($html));
    }

    public function test_your_own_page_is_read_only(): void
    {
        $html = $this->get("/admin/users/{$this->admin->id}/permissions")->assertOk()
            ->assertSee('No puede modificar sus propios permisos')
            ->assertDontSee('Guardar permisos')
            ->getContent();

        $this->assertEqualsCanonicalizing(Permissions::all(), $this->disabledIn($html));
    }

    public function test_the_permissions_a_manager_does_not_have_are_shown_locked(): void
    {
        $this->limitedActor(['users.view', 'users.manage', 'colors.view', 'colors.create']);
        $user = $this->account('Gestión vehicular');

        $html = $this->get("/admin/users/{$user->id}/permissions")->assertOk()->getContent();

        $locked = $this->disabledIn($html);
        $this->assertContains('vehicles.view', $locked);
        $this->assertContains('brands.edit', $locked);
        $this->assertNotContains('colors.view', $locked);
        $this->assertNotContains('colors.create', $locked);
    }

    // ---- Guardar ------------------------------------------------------------------------------------------------

    public function test_what_matches_the_profile_is_not_stored_as_an_adjustment(): void
    {
        $user = $this->account('Gestión vehicular');

        $this->save($user, Permissions::keysIn('fleet'))->assertOk();

        $this->assertSame(0, $user->permissionOverrides()->count());
    }

    public function test_extra_and_missing_permissions_are_stored_as_adjustments_over_the_profile(): void
    {
        $user = $this->account('Gestión vehicular');
        $permissions = array_values(array_diff(Permissions::keysIn('fleet'), ['colors.delete']));
        $permissions[] = 'employees.view';

        $this->save($user, $permissions)->assertOk()->assertJsonPath('redirect', route('admin.users.index'));

        $this->assertEqualsCanonicalizing(
            [['colors.delete', 0], ['employees.view', 1]],
            $user->permissionOverrides()->get()->map(fn ($row) => [$row->permission, (int) $row->granted])->all()
        );

        $user = $user->fresh();
        $this->assertContains('employees.view', $user->permissionKeys());
        $this->assertNotContains('colors.delete', $user->permissionKeys());
        $this->assertContains('colors.edit', $user->permissionKeys());
    }

    public function test_view_is_added_when_another_action_of_the_resource_is_granted(): void
    {
        $user = $this->account(null);

        $this->save($user, ['colors.edit', 'vehicles.manage-images'])->assertOk();

        $this->assertEqualsCanonicalizing(
            ['colors.edit', 'colors.view', 'vehicles.manage-images', 'vehicles.view'],
            $user->fresh()->permissionKeys()
        );
    }

    public function test_unknown_permissions_are_ignored(): void
    {
        $user = $this->account(null);

        $this->save($user, ['colors.view', 'inventado.view', 'colors.hackear'])->assertOk();

        $this->assertSame(['colors.view'], $user->fresh()->permissionKeys());
    }

    public function test_saving_nothing_removes_every_permission_the_profile_gave(): void
    {
        $user = $this->account('Control de personal');

        $this->save($user, [])->assertOk();

        $this->assertSame([], $user->fresh()->permissionKeys());
    }

    public function test_saving_twice_replaces_the_adjustments(): void
    {
        $user = $this->account(null);

        $this->save($user, ['colors.view', 'brands.view'])->assertOk();
        $this->save($user, ['zones.view'])->assertOk();

        $this->assertSame(['zones.view'], $user->fresh()->permissionKeys());
        $this->assertSame(1, $user->permissionOverrides()->count());
    }

    public function test_changing_the_base_profile_drops_the_old_adjustments_and_applies_the_new_permissions(): void
    {
        $user = $this->account('Gestión vehicular');
        $user->permissionOverrides()->create(['permission' => 'employees.view', 'granted' => true]);
        $personnel = Profile::where('name', 'Control de personal')->first();

        $this->save($user, array_merge($personnel->permissionKeys(), ['zones.view']), $personnel->id)->assertOk();

        $user = $user->fresh();
        $this->assertSame($personnel->id, $user->profile_id);
        $this->assertEqualsCanonicalizing(array_merge($personnel->permissionKeys(), ['zones.view']), $user->permissionKeys());
        $this->assertSame([['zones.view', 1]], $user->permissionOverrides()->get()->map(fn ($row) => [$row->permission, (int) $row->granted])->all());
    }

    public function test_a_user_can_be_left_without_profile(): void
    {
        $user = $this->account('Gestión vehicular');

        $this->save($user, ['colors.view'], null)->assertOk();

        $user = $user->fresh();
        $this->assertNull($user->profile_id);
        $this->assertSame(['colors.view'], $user->permissionKeys());
    }

    public function test_choosing_the_administrator_profile_gives_total_access_and_no_adjustments(): void
    {
        $user = $this->account('Gestión vehicular');
        $user->permissionOverrides()->create(['permission' => 'employees.view', 'granted' => true]);

        $this->save($user, ['colors.view'], Profile::administrator()->id)->assertOk();

        $user = $user->fresh();
        $this->assertTrue($user->isAdministrator());
        $this->assertSame(0, $user->permissionOverrides()->count());
        $this->assertEqualsCanonicalizing(Permissions::all(), $user->permissionKeys());
    }

    public function test_an_administrator_can_be_demoted_to_another_profile(): void
    {
        $other = $this->account('Administrador');
        $profile = Profile::where('name', 'Solo consulta')->first();

        $this->save($other, $profile->permissionKeys(), $profile->id)->assertOk();

        $this->assertFalse($other->fresh()->isAdministrator());
    }

    public function test_the_last_active_administrator_cannot_be_demoted_here(): void
    {
        $inactive = $this->account('Administrador');
        $inactive->update(['status' => false]);
        $this->actingAs($inactive->forceFill(['status' => true]));

        $this->save($this->admin, [], null)->assertStatus(409);
        $this->assertTrue($this->admin->fresh()->isAdministrator());
    }

    public function test_the_permissions_save_sets_a_message_for_the_list(): void
    {
        $user = $this->account(null);

        $this->save($user, ['colors.view'])->assertOk()->assertJsonPath('message', 'Permisos actualizados');

        $this->assertStringContainsString('actualizados', session('status'));
    }

    public function test_the_profile_must_exist(): void
    {
        $user = $this->account(null);

        $this->save($user, [], 9999)->assertStatus(422)->assertJsonValidationErrors('profile_id');
    }

    // ---- Protecciones -------------------------------------------------------------------------------------------

    public function test_you_cannot_change_your_own_permissions(): void
    {
        $this->save($this->admin, ['colors.view'], null)->assertStatus(409);

        $this->assertTrue($this->admin->fresh()->isAdministrator());
    }

    public function test_a_manager_cannot_grant_permissions_they_do_not_have(): void
    {
        $this->limitedActor(['users.view', 'users.manage', 'colors.view', 'colors.create']);
        $user = $this->account(null);

        $this->save($user, ['colors.view', 'colors.create', 'vehicles.view', 'brands.delete'])->assertOk();

        $this->assertEqualsCanonicalizing(['colors.view', 'colors.create'], $user->fresh()->permissionKeys());
    }

    public function test_what_a_manager_cannot_reach_is_kept_as_it_was(): void
    {
        $user = $this->account('Gestión vehicular'); // trae permisos que el gestor no tiene
        $this->limitedActor(['users.view', 'users.manage', 'colors.view', 'colors.create', 'colors.edit', 'colors.delete']);

        // El gestor desmarca todo lo suyo (los colores): lo demás del usuario queda igual.
        $this->save($user, [])->assertOk();

        $keys = $user->fresh()->permissionKeys();
        $this->assertNotContains('colors.view', $keys);
        $this->assertContains('brands.view', $keys);
        $this->assertContains('vehicles.manage-images', $keys);
    }

    public function test_a_manager_cannot_assign_a_profile_with_permissions_they_do_not_have(): void
    {
        $this->limitedActor(['users.view', 'users.manage', 'colors.view']);
        $user = $this->account(null);

        $this->save($user, ['colors.view'], Profile::where('name', 'Control de personal')->value('id'))
            ->assertStatus(422)->assertJsonValidationErrors('profile_id');
        $this->save($user, ['colors.view'], Profile::administrator()->id)->assertStatus(422);
    }

    public function test_a_manager_cannot_change_the_permissions_of_an_administrator(): void
    {
        $this->limitedActor(['users.view', 'users.manage']);

        $this->save($this->admin, [], null)->assertStatus(409);
        $this->get("/admin/users/{$this->admin->id}/permissions")->assertOk()->assertSee('Solo un administrador puede modificar');
    }

    public function test_the_page_and_the_save_need_the_manage_permission(): void
    {
        $this->limitedActor(['users.view', 'users.edit']);
        $user = $this->account(null);

        $this->get("/admin/users/{$user->id}/permissions")->assertStatus(403);
        $this->save($user, ['colors.view'])->assertStatus(403);
    }

    public function test_the_personnel_has_no_permissions_page(): void
    {
        $person = $this->makePerson();

        $this->get("/admin/users/{$person->id}/permissions")->assertNotFound();
        $this->save($person, ['colors.view'])->assertNotFound();
    }

    public function test_the_row_key_button_only_shows_to_those_who_can_manage_permissions(): void
    {
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
        $user = $this->account(null);

        $this->limitedActor(['users.view', 'users.edit']);
        $rows = collect($this->getJson('/admin/users?draw=1&start=0&length=50', $ajax)->json('data'));
        $this->assertStringNotContainsString('/permissions', $rows->firstWhere(fn ($row) => str_contains($row['person'], $user->email))['actions']);
    }
}
