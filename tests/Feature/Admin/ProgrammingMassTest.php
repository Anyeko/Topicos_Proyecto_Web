<?php

namespace Tests\Feature\Admin;

use App\Models\Holiday;
use App\Models\Programming;
use App\Models\StaffGroup;
use App\Models\Vacation;
use Illuminate\Testing\TestResponse;

/** Programación masiva: varios grupos de personal a la vez para un mismo rango de fechas. */
class ProgrammingMassTest extends ProgrammingTestCase
{
    /** Dos grupos que no comparten nada: cada uno con su zona, vehículo y personal. */
    private function twoGroups(): array
    {
        $north = $this->group(['name' => 'Grupo Norte']);
        $south = $this->group([
            'name' => 'Grupo Sur', 'zone_id' => $this->zone('Zona Sur')->id, 'vehicle_id' => $this->vehicle(3)->id, 'days' => [2, 4],
        ]);

        return [$north, $south];
    }

    private function mass(array $groups, array $overrides = [], string $path = 'validate'): TestResponse
    {
        return $this->postJson($path === 'validate' ? '/admin/programmings/mass/validate' : '/admin/programmings/mass', array_merge([
            'start_date' => self::MONDAY,
            'end_date' => self::SUNDAY,
            'groups' => collect($groups)->pluck('id')->all(),
        ], $overrides));
    }

    public function test_the_mass_form_lists_the_active_groups(): void
    {
        [$north] = $this->twoGroups();
        $this->group(['name' => 'Grupo viejo', 'status' => false, 'zone_id' => $north->zone_id, 'vehicle_id' => $north->vehicle_id]);

        $this->get('/admin/programmings/mass')
            ->assertOk()
            ->assertSee('Validar disponibilidad')
            ->assertSee('Grupo Norte')
            ->assertSee('Grupo Sur')
            ->assertDontSee('Grupo viejo')
            ->assertSee('Seleccionar todos (2)')
            ->assertSee('Lun, Mié, Vie')
            ->assertSee($north->driver->full_name);
    }

    public function test_the_mass_form_explains_what_to_do_without_groups(): void
    {
        $this->get('/admin/programmings/mass')->assertOk()->assertSee('No hay grupos activos');
    }

    public function test_it_validates_every_group_and_totals_the_programmings(): void
    {
        $groups = $this->twoGroups();

        $this->mass($groups)->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('total', 5) // lun, mié, vie + mar, jue
            ->assertJsonPath('groups.0.name', 'Grupo Norte')
            ->assertJsonPath('groups.0.count', 3)
            ->assertJsonPath('groups.1.name', 'Grupo Sur')
            ->assertJsonPath('groups.1.count', 2)
            ->assertJsonPath('groups.1.ok', true);

        $this->assertSame(0, Programming::count(), 'Validar no guarda nada');
    }

    public function test_a_group_with_problems_is_flagged_and_blocks_saving(): void
    {
        [$north, $south] = $this->twoGroups();
        Vacation::create(['user_id' => $south->driver_id, 'start_date' => '2027-03-02', 'end_date' => '2027-03-02', 'days' => 1, 'status' => Vacation::APPROVED]);

        $this->mass([$north, $south])->assertOk()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('groups.0.ok', true)
            ->assertJsonPath('groups.1.ok', false)
            ->assertJsonPath('groups.1.errors.0', "{$south->driver->full_name}: Tiene vacaciones aprobadas (afecta 02/03/2027).");

        $this->mass([$north, $south], path: 'store')->assertStatus(422)->assertJsonPath('plan.ok', false);
        $this->assertSame(0, Programming::count(), 'Si un grupo falla no se guarda ninguno');
    }

    public function test_leaving_out_the_group_with_problems_allows_saving_the_rest(): void
    {
        [$north, $south] = $this->twoGroups();
        Vacation::create(['user_id' => $south->driver_id, 'start_date' => '2027-03-02', 'end_date' => '2027-03-02', 'days' => 1, 'status' => Vacation::APPROVED]);

        $this->mass([$north], path: 'store')->assertOk()->assertJson(['message' => 'Se registraron 3 programaciones de 1 grupo']);

        $this->assertSame([$north->id], Programming::pluck('staffgroup_id')->unique()->values()->all());
    }

    public function test_it_saves_every_selected_group_with_its_own_template(): void
    {
        [$north, $south] = $this->twoGroups();

        $this->mass([$north, $south], path: 'store')->assertOk()->assertJson(['message' => 'Se registraron 5 programaciones de 2 grupos']);

        $this->assertSame(3, Programming::where('staffgroup_id', $north->id)->count());
        $this->assertSame(2, Programming::where('staffgroup_id', $south->id)->count());

        $row = Programming::where('staffgroup_id', $south->id)->first();
        $this->assertSame($south->zone_id, $row->zone_id);
        $this->assertSame($south->vehicle_id, $row->vehicle_id);
        $this->assertSame($south->driver_id, $row->driver_id);
        $this->assertSame($south->assistants->pluck('id')->all(), $row->assistants->pluck('id')->all());
        $this->assertSame(['creada'], $row->changes->pluck('action')->all());
    }

    public function test_two_groups_cannot_use_the_same_person_on_the_same_day(): void
    {
        $morning = $this->group(['name' => 'Mañana']);
        // El mismo conductor en el turno de la tarde, mismos días: como grupos son válidos (otro turno), pero el
        // mismo día no puede salir en dos recorridos, y el primero ya lo reservó.
        $afternoon = $this->group([
            'name' => 'Tarde', 'driver_id' => $morning->driver_id, 'schedule_id' => $this->schedule('Tarde', '12:00', '20:00')->id,
            'zone_id' => $this->zone('Zona Sur')->id, 'vehicle_id' => $this->vehicle(3)->id,
        ]);
        $afternoon->syncAssistants([$this->assistant()->id]);

        $response = $this->mass([$morning, $afternoon])->assertOk()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('groups.0.ok', true)
            ->assertJsonPath('groups.1.ok', false);

        $this->assertStringContainsString("{$morning->driver->full_name}: Ya está programado en {$morning->zone->name} (turno Mañana)", $response->json('groups.1.errors.0'));
    }

    public function test_days_already_programmed_for_a_zone_are_skipped_in_a_mass_plan(): void
    {
        [$north] = $this->twoGroups();
        $this->programming($north, '2027-03-03');

        $this->mass([$north])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('total', 2)
            ->assertJsonPath('groups.0.warnings.0', "La zona «{$north->zone->name}» ya tiene programación en el turno Mañana (afecta 03/03/2027): esos días no se generan de nuevo.");

        $this->mass([$north], path: 'store')->assertOk()->assertJson(['message' => 'Se registraron 2 programaciones de 1 grupo']);
        $this->assertSame(3, Programming::where('staffgroup_id', $north->id)->count(), 'El día 3 se conserva y se agregan el 1 y el 5');
    }

    public function test_running_the_same_mass_plan_twice_leaves_nothing_to_do(): void
    {
        $groups = $this->twoGroups();
        $this->mass($groups, path: 'store')->assertOk();

        $this->mass($groups)->assertOk()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('groups.0.ok', false)
            ->assertJsonPath('groups.1.ok', false);
        $this->mass($groups, path: 'store')->assertStatus(422);
        $this->assertSame(5, Programming::count());
    }

    public function test_holidays_can_be_included_in_a_mass_plan(): void
    {
        $groups = $this->twoGroups();
        Holiday::create(['date' => '2027-03-02', 'description' => 'Día local', 'status' => true]);

        $this->mass($groups, ['include_holidays' => 1])->assertOk()
            ->assertJsonPath('total', 5)
            ->assertJsonPath('groups.1.warnings.0', 'Se programan también 1 feriado: 02/03/2027 (Día local).');
    }

    public function test_holidays_are_skipped_in_every_group(): void
    {
        $groups = $this->twoGroups();
        Holiday::create(['date' => '2027-03-02', 'description' => 'Día local', 'status' => true]);

        $this->mass($groups)->assertOk()
            ->assertJsonPath('total', 4)
            ->assertJsonPath('groups.1.count', 1)
            ->assertJsonPath('groups.1.skipped.0.description', 'Día local');
    }

    public function test_the_dates_and_at_least_one_group_are_required(): void
    {
        $groups = $this->twoGroups();

        $this->postJson('/admin/programmings/mass/validate', [])->assertOk()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('groups', [])
            ->assertJsonFragment(['Indique la fecha de inicio.'])
            ->assertJsonFragment(['Indique la fecha de fin.'])
            ->assertJsonFragment(['Elija al menos un grupo de personal.']);

        $this->mass($groups, ['start_date' => '2027-03-10', 'end_date' => '2027-03-01'])->assertJsonFragment(['La fecha de fin no puede ser anterior a la de inicio.']);
        $this->mass($groups, ['end_date' => '2029-01-01'])->assertJsonFragment(['El rango no puede pasar de 366 días.']);
    }

    public function test_inactive_groups_cannot_be_scheduled_in_bulk(): void
    {
        $inactive = $this->group(['status' => false]);

        $this->mass([$inactive])->assertOk()->assertJsonPath('ok', false)->assertJsonFragment(['Elija al menos un grupo de personal activo.']);
        $this->assertSame(0, StaffGroup::active()->count());
    }
}
