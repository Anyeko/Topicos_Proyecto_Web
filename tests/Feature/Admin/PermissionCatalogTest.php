<?php

namespace Tests\Feature\Admin;

use App\Support\Permissions;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** El catálogo de permisos y las rutas del panel deben decir lo mismo: si no, una pantalla queda sin protección. */
class PermissionCatalogTest extends TestCase
{
    /** @return array<int, string> nombres de las rutas del panel */
    private function panelRoutes(): array
    {
        return collect(Route::getRoutes()->getRoutesByName())
            ->keys()
            ->filter(fn (string $name) => str_starts_with($name, 'admin.'))
            ->values()
            ->all();
    }

    public function test_every_panel_route_is_covered_by_a_permission_or_is_open(): void
    {
        $uncovered = collect($this->panelRoutes())
            ->reject(fn (string $name) => Permissions::isOpenRoute($name) || Permissions::forRoute($name) !== null)
            ->values()
            ->all();

        $this->assertSame([], $uncovered, 'Rutas del panel sin permiso en App\Support\Permissions: ' . implode(', ', $uncovered));
    }

    public function test_every_route_in_the_catalog_exists(): void
    {
        $missing = array_values(array_diff(array_keys(Permissions::routes()), $this->panelRoutes()));

        // Las rutas «resource» que se excluyen (p. ej. brands.show) aparecen en el catálogo por ser parte del patrón.
        $missing = array_values(array_filter($missing, fn (string $name) => ! preg_match('/\.(index|show|create|store|edit|update|destroy)$/', $name)));

        $this->assertSame([], $missing, 'El catálogo nombra rutas que no existen: ' . implode(', ', $missing));
    }

    public function test_the_only_open_route_is_the_panel_home(): void
    {
        $open = array_values(array_filter($this->panelRoutes(), fn (string $name) => Permissions::isOpenRoute($name)));

        $this->assertSame(['admin.index'], $open);
    }

    public function test_permission_keys_are_unique_and_follow_the_resource_dot_action_format(): void
    {
        $keys = Permissions::all();

        $this->assertSame(array_values(array_unique($keys)), $keys);

        foreach ($keys as $key) {
            $this->assertMatchesRegularExpression('/^[a-z-]+\.[a-z-]+$/', $key);
        }
    }

    public function test_the_keys_match_the_ones_in_the_guide(): void
    {
        foreach ([
            'colors.view', 'brands.create', 'brandmodels.edit', 'vehicletypes.delete', 'vehicles.manage-images',
            'employeetypes.view', 'employees.edit', 'contracts.create', 'attendances.delete', 'vacations.view',
            'shifts.view', 'zones.map-view', 'holidays.view', 'employeegroups.edit', 'scheduling.create',
            'dashboard.view', 'reasons.view', 'scheduling-changes.view', 'users.view', 'users.manage',
        ] as $key) {
            $this->assertTrue(Permissions::exists($key), $key);
        }
    }

    public function test_dashboard_is_view_only_and_contracts_and_changes_have_no_edit_or_delete_where_they_do_not_apply(): void
    {
        $this->assertContains('dashboard.view', Permissions::all());
        $this->assertNotContains('dashboard.create', Permissions::all());
        $this->assertNotContains('contracts.delete', Permissions::all());
        $this->assertNotContains('scheduling-changes.edit', Permissions::all());
    }

    public function test_a_route_is_opened_by_its_resource_action(): void
    {
        $this->assertSame(['colors.view'], Permissions::forRoute('admin.vehiclecolors.index'));
        $this->assertSame(['colors.create'], Permissions::forRoute('admin.vehiclecolors.store'));
        $this->assertSame(['colors.edit'], Permissions::forRoute('admin.vehiclecolors.update'));
        $this->assertSame(['colors.delete'], Permissions::forRoute('admin.vehiclecolors.destroy'));
        $this->assertSame(['vehicles.manage-images'], Permissions::forRoute('admin.vehicles.images.sync'));
        $this->assertNull(Permissions::forRoute('admin.no.existe'));
    }

    public function test_the_form_helper_routes_are_opened_by_creating_or_editing(): void
    {
        $this->assertEqualsCanonicalizing(['contracts.create', 'contracts.edit'], Permissions::forRoute('admin.contracts.check'));
        $this->assertEqualsCanonicalizing(['holidays.create'], Permissions::forRoute('admin.holidays.load'));
        $this->assertContains('contracts.view', Permissions::forRoute('admin.personnel.search'));
        $this->assertNotContains('colors.view', Permissions::forRoute('admin.personnel.search'));
    }

    public function test_complete_adds_view_to_any_other_action_of_the_resource(): void
    {
        $this->assertEqualsCanonicalizing(['colors.edit', 'colors.view'], Permissions::complete(['colors.edit']));
        $this->assertEqualsCanonicalizing(['vehicles.manage-images', 'vehicles.view'], Permissions::complete(['vehicles.manage-images']));
        $this->assertSame(['colors.view'], Permissions::complete(['colors.view', 'no.existe']));
    }

    public function test_prune_drops_permissions_of_a_resource_without_view(): void
    {
        $this->assertSame(['colors.view'], Permissions::prune(['colors.view', 'brands.edit']));
        $this->assertSame([], Permissions::prune(['colors.edit']));
    }

    public function test_the_default_profiles_only_use_known_permissions_and_the_first_is_the_administrator(): void
    {
        $profiles = Permissions::defaultProfiles();

        $this->assertSame('Administrador', array_key_first($profiles));
        $this->assertTrue($profiles['Administrador']['admin']);
        $this->assertSame(1, count(array_filter($profiles, fn ($profile) => $profile['admin'])));

        foreach ($profiles as $name => $profile) {
            $this->assertSame([], array_values(array_diff($profile['permissions'], Permissions::all())), $name);
        }
    }

    public function test_the_read_only_profile_only_has_view_permissions(): void
    {
        foreach (Permissions::defaultProfiles()['Solo consulta']['permissions'] as $key) {
            $this->assertStringEndsWith('.view', $key);
        }
    }

    public function test_the_description_of_a_permission_is_readable(): void
    {
        $this->assertSame('Ver · Colores', Permissions::describe('colors.view'));
        $this->assertSame('Gestionar imágenes · Vehículos', Permissions::describe('vehicles.manage-images'));
    }
}
