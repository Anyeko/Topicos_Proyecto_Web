<?php

namespace Tests\Feature\Admin;

use App\Http\Middleware\EnsureUserIsAdministrator;
use App\Models\Profile;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleColor;
use Illuminate\Support\Facades\Gate;

/** Cada ruta del panel pide el permiso que el catálogo le asigna: perfil + ajustes del usuario = lo que puede hacer. */
class PermissionAccessTest extends AdminTestCase
{
    /** Entra como una cuenta de sistema con ese perfil (o sin perfil) y, si se indica, con ajustes individuales. */
    private function signIn(?string $profile = null, array $granted = [], array $revoked = []): User
    {
        $user = $profile ? User::factory()->withProfile($profile)->create() : User::factory()->create();

        foreach ($granted as $key) {
            $user->permissionOverrides()->create(['permission' => $key, 'granted' => true]);
        }
        foreach ($revoked as $key) {
            $user->permissionOverrides()->create(['permission' => $key, 'granted' => false]);
        }

        $this->actingAs($user->fresh());

        return $user;
    }

    /** Perfil de prueba con exactamente esos permisos. */
    private function profileWith(array $permissions): string
    {
        $profile = Profile::create(['name' => 'Prueba ' . count(Profile::all())]);
        $profile->syncPermissions($permissions);

        return $profile->name;
    }

    public function test_a_guest_is_sent_to_the_login(): void
    {
        $this->signOut();

        $this->get('/admin/brands')->assertRedirect(route('login'));
    }

    public function test_an_account_without_profile_is_rejected_everywhere_but_the_home(): void
    {
        $this->signIn();

        $this->getJson('/admin/brands')->assertStatus(403)->assertJsonPath('permissions.0', 'brands.view');
        $this->postJson('/admin/brands', ['name' => 'Mack'])->assertStatus(403);
        $this->getJson('/admin/users')->assertStatus(403);
        $this->get('/admin')->assertOk()->assertSee('todavía no tiene permisos');
    }

    public function test_the_rejection_of_a_page_is_a_friendly_403_page(): void
    {
        $this->signIn();

        $this->get('/admin/brands')
            ->assertStatus(403)
            ->assertSee('Acceso restringido')
            ->assertSee('Ver · Marcas');
    }

    public function test_view_alone_lets_you_see_the_list_but_not_create_edit_or_delete(): void
    {
        $this->signIn($this->profileWith(['colors.view']));
        $color = VehicleColor::create(['name' => 'Rojo', 'code' => '#FF0000']);

        $this->get('/admin/vehiclecolors')->assertOk();
        $this->getJson('/admin/vehiclecolors/create')->assertStatus(403);
        $this->postJson('/admin/vehiclecolors', ['name' => 'Azul', 'code' => '#0000FF'])->assertStatus(403);
        $this->getJson("/admin/vehiclecolors/{$color->id}/edit")->assertStatus(403);
        $this->putJson("/admin/vehiclecolors/{$color->id}", ['name' => 'Rosa', 'code' => '#FFC0CB'])->assertStatus(403);
        $this->deleteJson("/admin/vehiclecolors/{$color->id}")->assertStatus(403);

        $this->assertDatabaseHas('vehiclecolors', ['name' => 'Rojo']);
    }

    public function test_each_action_opens_only_its_own_routes(): void
    {
        $this->signIn($this->profileWith(['colors.view', 'colors.create', 'colors.edit']));
        $color = VehicleColor::create(['name' => 'Rojo', 'code' => '#FF0000']);

        $this->postJson('/admin/vehiclecolors', ['name' => 'Azul', 'code' => '#0000FF'])->assertOk();
        $this->putJson("/admin/vehiclecolors/{$color->id}", ['name' => 'Rosa', 'code' => '#FFC0CB'])->assertOk();
        $this->deleteJson("/admin/vehiclecolors/{$color->id}")->assertStatus(403);

        $this->signIn($this->profileWith(['colors.view', 'colors.delete']));
        $this->deleteJson("/admin/vehiclecolors/{$color->id}")->assertOk();
    }

    public function test_the_permissions_of_one_module_do_not_open_another(): void
    {
        $this->signIn('Control de personal');

        $this->getJson('/admin/personnel')->assertOk();
        $this->getJson('/admin/contracts')->assertOk();
        $this->getJson('/admin/vehicles')->assertStatus(403);
        $this->getJson('/admin/zones')->assertStatus(403);
        $this->getJson('/admin/users')->assertStatus(403);
    }

    public function test_a_module_profile_gives_the_whole_module(): void
    {
        $this->signIn('Gestión vehicular');

        foreach (['vehiclecolors', 'brands', 'brandmodels', 'vehicletypes', 'vehicles'] as $resource) {
            $this->getJson("/admin/{$resource}")->assertOk();
            $this->getJson("/admin/{$resource}/create")->assertOk();
        }
        $this->getJson('/admin/personnel')->assertStatus(403);
    }

    public function test_vehicle_images_need_their_own_permission(): void
    {
        $vehicle = Vehicle::create($this->vehicleData());

        $this->signIn($this->profileWith(['vehicles.view', 'vehicles.edit']));
        $this->getJson("/admin/vehicles/{$vehicle->id}/images")->assertStatus(403);

        $this->signIn($this->profileWith(['vehicles.view', 'vehicles.manage-images']));
        $this->getJson("/admin/vehicles/{$vehicle->id}/images")->assertOk();
    }

    public function test_the_lookup_routes_open_with_the_view_of_any_module_that_uses_them(): void
    {
        $this->signIn($this->profileWith(['colors.view']));
        $this->getJson('/admin/personnel/search?q=ab')->assertStatus(403);

        $this->signIn($this->profileWith(['contracts.view']));
        $this->getJson('/admin/personnel/search?q=ab')->assertOk();

        $this->signIn($this->profileWith(['scheduling.view']));
        $this->getJson('/admin/personnel/search?q=ab')->assertOk();
    }

    public function test_the_live_validation_routes_open_with_create_or_edit(): void
    {
        $this->signIn($this->profileWith(['contracts.view']));
        $this->postJson('/admin/contracts/check', [])->assertStatus(403);

        $this->signIn($this->profileWith(['contracts.view', 'contracts.edit']));
        $this->postJson('/admin/contracts/check', [])->assertSuccessful(); // llega al controlador
    }

    public function test_the_dashboard_only_needs_to_be_viewed(): void
    {
        $this->signIn($this->profileWith(['dashboard.view']));

        $this->get('/admin/dashboard')->assertOk();
        $this->getJson('/admin/dashboard/data')->assertOk();

        $this->signIn($this->profileWith(['colors.view']));
        $this->get('/admin/dashboard')->assertStatus(403);
    }

    public function test_a_permission_added_to_the_user_works_on_top_of_the_profile(): void
    {
        $this->signIn('Solo consulta', granted: ['colors.create']);

        $this->postJson('/admin/vehiclecolors', ['name' => 'Azul', 'code' => '#0000FF'])->assertOk();
        $this->postJson('/admin/brands', ['name' => 'Mack'])->assertStatus(403);
    }

    public function test_a_permission_removed_from_the_user_overrides_the_profile(): void
    {
        $this->signIn('Solo consulta', revoked: ['dashboard.view']);

        $this->get('/admin/dashboard')->assertStatus(403);
        $this->getJson('/admin/vehiclecolors')->assertOk();
    }

    public function test_changing_the_profile_changes_what_its_users_inherit(): void
    {
        $name = $this->profileWith(['colors.view']);
        $this->signIn($name);
        $this->getJson('/admin/brands')->assertStatus(403);

        Profile::where('name', $name)->first()->syncPermissions(['colors.view', 'brands.view']);

        $this->actingAs(auth()->user()->fresh());
        $this->getJson('/admin/brands')->assertOk();
    }

    public function test_an_action_without_its_view_permission_is_not_honored(): void
    {
        // Si al perfil le quitaron «Ver» pero al usuario le quedó un ajuste de «Editar», no tiene cómo llegar a esa pantalla.
        $user = $this->signIn($this->profileWith(['colors.view']), granted: ['colors.edit'], revoked: ['colors.view']);

        $this->assertNotContains('colors.edit', $user->fresh()->permissionKeys());
        $this->getJson('/admin/vehiclecolors/1/edit')->assertStatus(403);
    }

    public function test_the_administrator_can_do_everything(): void
    {
        $this->actingAs($this->admin);

        $this->getJson('/admin/users')->assertOk();
        $this->getJson('/admin/profiles')->assertOk();
        $this->assertSame(\App\Support\Permissions::all(), $this->admin->permissionKeys());
    }

    public function test_every_permission_is_a_gate_ability(): void
    {
        $user = $this->signIn($this->profileWith(['colors.view']));

        $this->assertTrue($user->can('colors.view'));
        $this->assertFalse($user->can('colors.create'));
        $this->assertTrue($this->admin->can('colors.create'));
        $this->assertFalse(Gate::forUser($user)->allows('algo.que.no.existe'));
    }

    public function test_the_menu_only_shows_what_the_account_can_open(): void
    {
        $this->signIn($this->profileWith(['colors.view', 'brands.view']));

        $this->get('/admin')
            ->assertOk()
            ->assertSee(route('admin.vehiclecolors.index'), false)
            ->assertSee(route('admin.brands.index'), false)
            ->assertDontSee(route('admin.vehicles.index'), false)
            ->assertDontSee(route('admin.personnel.index'), false)
            ->assertDontSee(route('admin.users.index'), false)
            ->assertDontSee('Gestión de usuarios')
            ->assertDontSee('Programación');
    }

    public function test_the_home_does_not_list_modules_and_the_menu_only_has_the_ones_the_account_can_open(): void
    {
        $this->signIn($this->profileWith(['zones.view']));

        $html = $this->get('/admin')->assertOk()->getContent();

        $this->assertStringNotContainsString('Perímetros en el mapa', $html); // el inicio ya no lista módulos
        $this->assertStringContainsString(route('admin.zones.index'), $html); // pero Zonas está en el menú
        $this->assertStringNotContainsString(route('admin.vehicles.index'), $html); // y Vehículos no
        $this->assertStringNotContainsString('todavía no tiene permisos', $html);
    }

    public function test_the_administrator_sees_the_user_management_in_the_menu(): void
    {
        $this->actingAs($this->admin);

        $this->get('/admin')
            ->assertSee(route('admin.users.index'), false)
            ->assertSee(route('admin.profiles.index'), false)
            ->assertSee('Gestión de usuarios');
    }

    public function test_the_row_buttons_follow_the_permissions(): void
    {
        VehicleColor::create(['name' => 'Rojo', 'code' => '#FF0000']);
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
        $url = '/admin/vehiclecolors?draw=1&start=0&length=10';

        $this->signIn($this->profileWith(['colors.view']));
        $actions = $this->getJson($url, $ajax)->assertOk()->json('data.0.actions');
        $this->assertStringNotContainsString('btnEditar', $actions);
        $this->assertStringNotContainsString('frmEliminar', $actions);

        $this->signIn($this->profileWith(['colors.view', 'colors.edit']));
        $actions = $this->getJson($url, $ajax)->json('data.0.actions');
        $this->assertStringContainsString('btnEditar', $actions);
        $this->assertStringNotContainsString('frmEliminar', $actions);

        $this->signIn($this->profileWith(['colors.view', 'colors.delete']));
        $actions = $this->getJson($url, $ajax)->json('data.0.actions');
        $this->assertStringNotContainsString('btnEditar', $actions);
        $this->assertStringContainsString('frmEliminar', $actions);
    }

    public function test_the_new_button_only_shows_with_the_create_permission(): void
    {
        $this->signIn($this->profileWith(['colors.view']));
        $this->get('/admin/vehiclecolors')->assertOk()->assertDontSee('id="btnNuevo"', false);

        $this->signIn($this->profileWith(['colors.view', 'colors.create']));
        $this->get('/admin/vehiclecolors')->assertOk()->assertSee('id="btnNuevo"', false);
    }

    public function test_the_special_buttons_of_each_module_follow_their_permissions(): void
    {
        $this->signIn($this->profileWith(['holidays.view', 'scheduling.view', 'zones.view']));
        $this->get('/admin/holidays')->assertOk()->assertDontSee('id="btnLoadHolidays"', false);
        $this->get('/admin/programmings')->assertOk()->assertDontSee('id="btnMass"', false);
        $this->get('/admin/zones')->assertOk()->assertDontSee('id="btnZoneMap"', false);

        $this->signIn($this->profileWith(['holidays.create', 'scheduling.create', 'zones.map-view', 'zones.view']));
        $this->get('/admin/holidays')->assertOk()->assertSee('id="btnLoadHolidays"', false);
        $this->get('/admin/programmings')->assertOk()->assertSee('id="btnMass"', false);
        $this->get('/admin/zones')->assertOk()->assertSee('id="btnZoneMap"', false);
    }

    public function test_an_inactive_account_cannot_log_in(): void
    {
        $this->signOut();
        $user = User::factory()->administrator()->create(['status' => false]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => EnsureUserIsAdministrator::INACTIVE_MESSAGE]);

        $this->assertGuest();
    }

    public function test_an_open_session_is_closed_when_the_account_is_deactivated(): void
    {
        $user = User::factory()->administrator()->create();
        $this->actingAs($user);
        $user->update(['status' => false]);

        $this->getJson('/admin/brands')->assertStatus(403)->assertJsonPath('message', EnsureUserIsAdministrator::INACTIVE_MESSAGE);
        $this->assertGuest('web');
    }

    public function test_the_inactive_notice_is_only_given_with_the_right_password(): void
    {
        $this->signOut();
        $user = User::factory()->administrator()->create(['status' => false]);

        $this->post('/login', ['email' => $user->email, 'password' => 'incorrecta'])->assertSessionHasErrors('email');

        $this->assertNotSame(EnsureUserIsAdministrator::INACTIVE_MESSAGE, session('errors')->first('email'));
    }
}
