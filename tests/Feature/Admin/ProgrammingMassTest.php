<?php

namespace Tests\Feature\Admin;

use App\Models\Holiday;
use App\Models\Programming;
use App\Models\ProgrammingChange;
use App\Models\StaffGroup;
use App\Models\Vacation;
use App\Models\Vehicle;
use Illuminate\Testing\TestResponse;

/** Programación masiva: todos los grupos de personal a la vez para un mismo rango de fechas. */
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

    /** Una persona con vacaciones aprobadas un día del rango. */
    private function onVacation(int $userId, string $date = '2027-03-02'): void
    {
        Vacation::create(['user_id' => $userId, 'start_date' => $date, 'end_date' => $date, 'days' => 1, 'status' => Vacation::APPROVED]);
    }

    // ---- La pantalla -----------------------------------------------------------------------------------------------

    public function test_the_mass_form_shows_every_active_group_with_its_data_and_editable_crew(): void
    {
        [$north] = $this->twoGroups();
        $this->group(['name' => 'Grupo viejo', 'status' => false, 'zone_id' => $north->zone_id, 'vehicle_id' => $north->vehicle_id]);

        $this->get('/admin/programmings/mass')
            ->assertOk()
            ->assertSee('Validar disponibilidad')
            ->assertSee('Fecha de inicio')
            ->assertSee('Fecha de fin')
            ->assertSee('Grupos de trabajo')
            ->assertSee('Grupo Norte')
            ->assertSee('Grupo Sur')
            ->assertDontSee('Grupo viejo')
            ->assertSee('Zona:')
            ->assertSee('Lunes, Miércoles, Viernes')
            ->assertSee('Martes, Jueves')
            ->assertSee('Vehículo:')
            ->assertSee($north->vehicle->plate . ' · ' . $north->vehicle->name . ' (Capacidad: 3)')
            ->assertSee('Conductor:')
            ->assertSee('Ayudante 1:')
            ->assertSee('Ayudante 2:')
            ->assertSee('Seleccione fechas para validar')
            ->assertSee('Guardar solo los grupos correctos');
    }

    public function test_each_group_can_be_removed_and_restored_one_by_one_keeping_its_data_visible(): void
    {
        $this->twoGroups();

        $html = $this->get('/admin/programmings/mass')->assertOk()->getContent();

        // Cada tarjeta trae el botón de quitar y, para cuando esté quitada, su resumen y su propio botón de restaurar.
        $this->assertSame(2, substr_count($html, 'class="mc-remove"'));
        $this->assertSame(2, substr_count($html, 'class="mc-removed-summary"'));
        $this->assertSame(2, substr_count($html, 'Restaurar este grupo'));
        $this->assertStringContainsString('No se programará en esta tanda', $html);
        $this->assertStringContainsString('Restaurar todos', $html);
        // Lo que se esconde al quitarlo es el formulario (vehículo y personal), no el nombre, la zona, el turno ni los días.
        $this->assertSame(2, substr_count($html, 'class="mc-body"'));
    }

    public function test_the_crew_fields_are_searchable_and_preselect_the_groups_crew(): void
    {
        [$north] = $this->twoGroups();
        $north->driver->update(['name' => 'Juan', 'lastname' => 'Pérez']);

        $html = $this->get('/admin/programmings/mass')->assertOk()->assertSee('Juan Pérez')->getContent();

        $this->assertStringContainsString("name=\"crew[{$north->id}][driver_id]\" class=\"picker-value\" value=\"{$north->driver_id}\"", $html);
        $this->assertStringContainsString("name=\"crew[{$north->id}][assistants][]\" class=\"picker-value\" value=\"{$north->assistants->first()->id}\"", $html);
        $this->assertStringContainsString('data-browse="1"', $html);
        $this->assertStringContainsString('Buscar conductor...', $html);
        $this->assertStringContainsString('Buscar ayudante...', $html);
        $this->assertStringNotContainsString('<option value="' . $north->driver_id . '" selected>', $html);
    }

    public function test_each_group_has_a_vehicle_selector_with_its_vehicle_selected_and_only_available_ones(): void
    {
        [$north] = $this->twoGroups();
        $this->vehicle(3, ['name' => 'En taller', 'status' => Vehicle::STATUS_MAINTENANCE]);
        $spare = $this->vehicle(5, ['name' => 'Reserva']);

        $html = $this->get('/admin/programmings/mass')->assertOk()->assertSee('Reserva')->assertDontSee('En taller')->getContent();

        $this->assertStringContainsString("name=\"crew[{$north->id}][vehicle_id]\"", $html);
        $this->assertMatchesRegularExpression('/<option value="' . $north->vehicle_id . '" data-capacity="3" selected>/', $html);
        $this->assertStringContainsString('<option value="' . $spare->id . '" data-capacity="5" >', $html);
        $this->assertStringContainsString('id="massAssistantTemplate"', $html);
        $this->assertStringContainsString('crew[__g__][assistants][]', $html);
    }

    public function test_a_group_whose_vehicle_stopped_being_available_still_shows_it_so_the_validation_can_explain(): void
    {
        [$north] = $this->twoGroups();
        $north->vehicle->update(['status' => Vehicle::STATUS_MAINTENANCE]);

        $html = $this->get('/admin/programmings/mass')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<option value="' . $north->vehicle_id . '" data-capacity="3" selected>/', $html);
    }

    // ---- El buscador de personal y el cambio de vehículo ----------------------------------------------------------------

    private function search(array $query)
    {
        return $this->getJson('/admin/personnel/search?' . http_build_query($query));
    }

    public function test_the_search_only_offers_people_who_are_free_in_the_dates_of_the_group(): void
    {
        $this->twoGroups();
        $free = $this->assistant(['name' => 'Libre', 'lastname' => 'Zeta']);
        $vacation = $this->assistant(['name' => 'Vacaciones', 'lastname' => 'Zeta']);
        $this->onVacation($vacation->id, '2027-03-03');
        $withoutContract = $this->assistant(['name' => 'Sincontrato', 'lastname' => 'Zeta'], withContract: false);
        $busy = $this->assistant(['name' => 'Ocupado', 'lastname' => 'Zeta']);
        $other = $this->group(['name' => 'Otro grupo', 'zone_id' => $this->zone('Zona Este')->id, 'vehicle_id' => $this->vehicle(3)->id]);
        $other->syncAssistants([$busy->id]);
        $this->programming($other, self::MONDAY);

        $dates = ['from' => self::MONDAY, 'to' => self::SUNDAY, 'days' => [1, 3, 5]];

        // Sin fechas se listan todos los ayudantes activos que coinciden con la búsqueda.
        $all = $this->search(['type' => 'assistant', 'q' => 'Zeta'])->assertOk()->json();
        $this->assertEqualsCanonicalizing(['Libre Zeta', 'Vacaciones Zeta', 'Sincontrato Zeta', 'Ocupado Zeta'], array_column($all, 'name'));

        // Con las fechas del grupo solo quien puede salir: no sale quien está de vacaciones, sin contrato ni quien ya tiene programación.
        $only = $this->search(['type' => 'assistant', 'q' => 'Zeta'] + $dates)->assertOk()->json();
        $this->assertSame(['Libre Zeta'], array_column($only, 'name'));
        $this->assertSame($free->id, $only[0]['id']);

        // Los días de la semana importan: el grupo trabaja el martes, que es cuando nadie de ellos tiene problemas.
        $tuesday = $this->search(['type' => 'assistant', 'q' => 'Zeta', 'from' => self::MONDAY, 'to' => self::SUNDAY, 'days' => [2]])->json();
        $this->assertEqualsCanonicalizing(['Libre Zeta', 'Vacaciones Zeta', 'Ocupado Zeta'], array_column($tuesday, 'name'));
    }

    public function test_the_search_leaves_out_the_people_already_chosen_in_the_same_group(): void
    {
        $this->twoGroups();
        $first = $this->assistant(['name' => 'Primero', 'lastname' => 'Yupanqui']);
        $second = $this->assistant(['name' => 'Segundo', 'lastname' => 'Yupanqui']);

        $found = $this->search(['type' => 'assistant', 'q' => 'Yupanqui', 'exclude' => [$first->id]])->assertOk()->json();

        $this->assertSame([$second->id], array_column($found, 'id'));
    }

    public function test_the_search_lists_the_available_people_without_typing_anything(): void
    {
        $this->twoGroups();
        $driver = $this->driver(['name' => 'Disponible', 'lastname' => 'Alfa']);

        $found = $this->search(['type' => 'driver', 'q' => '', 'from' => self::MONDAY, 'to' => self::SUNDAY, 'days' => [1, 3, 5]])->assertOk()->json();

        $this->assertContains($driver->id, array_column($found, 'id'));
        $this->assertLessThanOrEqual(15, count($found));
    }

    public function test_the_search_validates_the_range_and_the_days(): void
    {
        $this->search(['from' => self::SUNDAY, 'to' => self::MONDAY])->assertStatus(422)->assertJsonValidationErrors('to');
        $this->search(['from' => 'ayer', 'to' => self::MONDAY])->assertStatus(422)->assertJsonValidationErrors('from');
        $this->search(['from' => self::MONDAY, 'to' => self::SUNDAY, 'days' => [9]])->assertStatus(422)->assertJsonValidationErrors('days.0');
    }

    public function test_the_vehicle_of_a_group_can_be_changed_for_the_mass_programming_only(): void
    {
        [$north, $south] = $this->twoGroups();
        $bigger = $this->vehicle(4);
        $crew = [$north->id => ['vehicle_id' => $bigger->id]];

        $plan = $this->mass([$north, $south], ['crew' => $crew])->assertOk()->assertJsonPath('ok', true)->json('groups');
        $this->assertSame($bigger->id, collect($plan)->firstWhere('id', $north->id)['crew']['vehicle']['id']);
        $this->assertSame($south->vehicle_id, collect($plan)->firstWhere('id', $south->id)['crew']['vehicle']['id']);

        $this->mass([$north, $south], ['crew' => $crew], 'store')->assertOk();

        $this->assertSame([$bigger->id], Programming::where('staffgroup_id', $north->id)->pluck('vehicle_id')->unique()->values()->all());
        $this->assertSame([$south->vehicle_id], Programming::where('staffgroup_id', $south->id)->pluck('vehicle_id')->unique()->values()->all());
        $this->assertSame($north->vehicle_id, $north->fresh()->vehicle_id);
    }

    public function test_a_vehicle_that_is_busy_in_that_shift_is_reported_on_the_vehicle(): void
    {
        [$north, $south] = $this->twoGroups();
        $this->programming($south, self::MONDAY);

        $group = $this->mass([$north], ['crew' => [$north->id => ['vehicle_id' => $south->vehicle_id]]])->assertOk()
            ->assertJsonPath('ok', false)->json('groups.0');

        $this->assertNotSame([], $group['crew']['vehicle']['errors']);
        $this->assertStringContainsString('ya está asignado a la zona «Zona Sur»', $group['crew']['vehicle']['errors'][0]);
        $this->mass([$north], ['crew' => [$north->id => ['vehicle_id' => $south->vehicle_id]]], 'store')->assertStatus(422);
        $this->assertSame(0, Programming::where('staffgroup_id', $north->id)->count());
    }

    public function test_a_vehicle_that_is_not_available_or_has_no_room_for_the_crew_is_reported_on_the_vehicle(): void
    {
        [$north] = $this->twoGroups();
        $workshop = $this->vehicle(3, ['status' => Vehicle::STATUS_MAINTENANCE]);
        $tiny = $this->vehicle(1);

        $inWorkshop = $this->mass([$north], ['crew' => [$north->id => ['vehicle_id' => $workshop->id]]])->assertJsonPath('ok', false)->json('groups.0.crew.vehicle.errors');
        $this->assertStringContainsString('no está disponible', $inWorkshop[0]);

        $tooSmall = $this->mass([$north], ['crew' => [$north->id => ['vehicle_id' => $tiny->id]]])->assertJsonPath('ok', false)->json('groups.0.crew.vehicle.errors');
        $this->assertStringContainsString('admite 1 personas', $tooSmall[0]);
        $this->assertSame([], $this->mass([$north])->json('groups.0.crew.vehicle.errors'));
    }

    public function test_a_group_without_a_vehicle_is_reported_and_not_saved(): void
    {
        [$north] = $this->twoGroups();

        $group = $this->mass([$north], ['crew' => [$north->id => ['vehicle_id' => '']]])->assertOk()->assertJsonPath('ok', false)->json('groups.0');

        $this->assertSame(['Indique el vehículo de la programación.'], $group['crew']['vehicle']['errors']);
        $this->mass([$north], ['crew' => [$north->id => ['vehicle_id' => '']]], 'store')->assertStatus(422);
        $this->assertSame(0, Programming::count());
    }

    public function test_the_form_offers_the_shift_filter_and_the_holidays_box(): void
    {
        $this->twoGroups();
        $this->schedule('Tarde', '12:00', '20:00');
        $this->schedule('Noche', '20:00', '04:00');

        $this->get('/admin/programmings/mass')
            ->assertOk()
            ->assertSeeInOrder(['Filtrar por turno', 'Todos los turnos', 'Mañana', 'Tarde', 'Noche'])
            ->assertSee('Días feriados en el rango seleccionado')
            ->assertSee('Seleccione los que NO desea programar')
            ->assertSee('Seleccione un rango de fechas para ver los feriados.')
            ->assertSee('serán programados, incluso si el grupo trabaja ese día', false);
    }

    public function test_the_mass_form_explains_what_to_do_without_groups(): void
    {
        $this->get('/admin/programmings/mass')->assertOk()->assertSee('No hay grupos activos');
    }

    public function test_the_holidays_of_the_range_are_listed_for_choosing(): void
    {
        Holiday::create(['date' => '2027-03-03', 'description' => 'Día local', 'status' => true]);
        Holiday::create(['date' => '2027-03-04', 'description' => 'Inactivo', 'status' => false]);
        Holiday::create(['date' => '2027-04-01', 'description' => 'Fuera del rango', 'status' => true]);

        $this->getJson('/admin/programmings/mass/holidays?from=2027-03-01&to=2027-03-31')->assertOk()
            ->assertJsonCount(1, 'holidays')
            ->assertJsonPath('holidays.0', ['date' => '2027-03-03', 'label' => '03/03/2027', 'weekday' => 'miércoles', 'description' => 'Día local']);

        $this->getJson('/admin/programmings/mass/holidays?from=2027-03-10&to=2027-03-01')->assertStatus(422);
        $this->getJson('/admin/programmings/mass/holidays')->assertStatus(422);
    }

    // ---- Validar ---------------------------------------------------------------------------------------------------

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

    public function test_each_group_reports_the_days_of_the_range_it_does_not_cover(): void
    {
        [$north, $south] = $this->twoGroups();

        $this->mass([$north, $south])->assertOk()
            ->assertJsonPath('groups.0.uncovered', ['count' => 4, 'works' => 'Lunes, Miércoles, Viernes'])
            ->assertJsonPath('groups.1.uncovered', ['count' => 5, 'works' => 'Martes, Jueves']);
    }

    public function test_each_person_gets_their_own_status(): void
    {
        [$north, $south] = $this->twoGroups();
        $this->onVacation($south->driver_id);

        $response = $this->mass([$north, $south])->assertOk();

        $response->assertJsonPath('groups.0.crew.driver', ['id' => $north->driver_id, 'errors' => []])
            ->assertJsonPath('groups.0.crew.assistants.0', ['id' => $north->assistants->first()->id, 'errors' => []])
            ->assertJsonPath('groups.1.crew.driver.id', $south->driver_id)
            ->assertJsonPath('groups.1.crew.driver.errors.0', 'Tiene vacaciones aprobadas (afecta 02/03/2027).')
            ->assertJsonPath('groups.1.crew.assistants.0.errors', []);
    }

    public function test_a_group_with_problems_is_flagged_and_blocks_saving(): void
    {
        [$north, $south] = $this->twoGroups();
        $this->onVacation($south->driver_id);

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
        $this->onVacation($south->driver_id);

        $this->mass([$north], path: 'store')->assertOk()->assertJson(['message' => 'Se registraron 3 programaciones de 1 grupo']);

        $this->assertSame([$north->id], Programming::pluck('staffgroup_id')->unique()->values()->all());
    }

    // ---- Cambiar el personal de un grupo --------------------------------------------------------------------------------

    public function test_the_crew_of_a_group_can_be_changed_before_validating(): void
    {
        [$north, $south] = $this->twoGroups();
        $this->onVacation($south->driver_id);
        $replacement = $this->driver(['name' => 'Reemplazo']);

        // Con el conductor de vacaciones el grupo falla; con otro conductor elegido en pantalla pasa.
        $this->mass([$north, $south], ['crew' => [$south->id => ['driver_id' => $replacement->id]]])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('groups.1.crew.driver.id', $replacement->id);

        $this->mass([$north, $south], ['crew' => [$south->id => ['driver_id' => $replacement->id]]], path: 'store')->assertOk();

        $this->assertSame([$replacement->id], Programming::where('staffgroup_id', $south->id)->pluck('driver_id')->unique()->values()->all());
        $this->assertSame($south->driver_id, $south->fresh()->driver_id, 'El grupo no cambia: solo esta programación');
    }

    public function test_the_assistants_can_be_changed_too_and_blank_slots_are_ignored(): void
    {
        [$north] = $this->twoGroups();
        $first = $this->assistant(['name' => 'Primero']);
        $second = $this->assistant(['name' => 'Segundo']);

        $this->mass([$north], ['crew' => [$north->id => ['driver_id' => $north->driver_id, 'assistants' => [$first->id, '', $second->id]]]], path: 'store')->assertOk();

        $this->assertSame([$first->id, $second->id], Programming::where('staffgroup_id', $north->id)->first()->assistants->pluck('id')->all());
    }

    public function test_the_changed_crew_is_checked_like_in_an_individual_programming(): void
    {
        [$north, $south] = $this->twoGroups();
        $wrongType = $this->assistant(['name' => 'Ayudante']);

        // Un ayudante no puede ir de conductor.
        $this->mass([$north, $south], ['crew' => [$north->id => ['driver_id' => $wrongType->id]]])->assertOk()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('groups.0.ok', false)
            ->assertJsonPath('groups.0.crew.driver.errors.0', 'Es Ayudante y aquí se necesita un Conductor.');
    }

    public function test_the_group_without_a_driver_is_reported(): void
    {
        [$north] = $this->twoGroups();

        $this->mass([$north], ['crew' => [$north->id => ['driver_id' => '']]])->assertOk()
            ->assertJsonPath('groups.0.ok', false)
            ->assertJsonPath('groups.0.errors.0', 'Indique el conductor de la programación.')
            ->assertJsonPath('groups.0.crew.driver', null);
    }

    // ---- Guardar ---------------------------------------------------------------------------------------------------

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
        $this->assertSame(Programming::SCHEDULED, $row->status);
    }

    public function test_the_history_remembers_that_they_were_generated_in_bulk(): void
    {
        [$north] = $this->twoGroups();

        $this->mass([$north], path: 'store')->assertOk();
        $this->postJson('/admin/programmings', $this->planFor($north, ['start_date' => '2027-03-08', 'end_date' => '2027-03-08']))->assertOk();

        $origins = ProgrammingChange::query()->where('action', 'creada')->pluck('origin')->countBy()->all();
        $this->assertSame(['masiva' => 3, 'individual' => 1], $origins);
    }

    public function test_saving_only_the_correct_groups_reports_the_ones_left_out(): void
    {
        [$north, $south] = $this->twoGroups();
        $this->onVacation($south->driver_id);

        $this->mass([$north, $south], ['only_valid' => 1], path: 'store')->assertOk()
            ->assertJsonPath('message', 'Se registraron 3 programaciones de 1 grupo. No se programaron 1 grupo con errores')
            ->assertJsonPath('skipped.0.name', 'Grupo Sur')
            ->assertJsonPath('skipped.0.errors.0', "{$south->driver->full_name}: Tiene vacaciones aprobadas (afecta 02/03/2027).");

        $this->assertSame([$north->id], Programming::pluck('staffgroup_id')->unique()->values()->all());
    }

    public function test_saving_only_the_correct_groups_needs_at_least_one(): void
    {
        [$north, $south] = $this->twoGroups();
        $this->onVacation($north->driver_id, '2027-03-01');
        $this->onVacation($south->driver_id);

        $this->mass([$north, $south], ['only_valid' => 1], path: 'store')->assertStatus(422)
            ->assertJsonPath('message', 'No hay grupos sin errores que guardar')
            ->assertJsonPath('plan.ok', false);
        $this->assertSame(0, Programming::count());
    }

    // ---- Días ya programados, feriados y reglas de siempre -----------------------------------------------------------------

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
        $this->assertStringContainsString('Ya está programado en', $response->json('groups.1.crew.driver.errors.0'));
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

    public function test_holidays_are_skipped_in_every_group_by_default(): void
    {
        $groups = $this->twoGroups();
        Holiday::create(['date' => '2027-03-02', 'description' => 'Día local', 'status' => true]);

        $this->mass($groups)->assertOk()
            ->assertJsonPath('total', 4)
            ->assertJsonPath('groups.1.count', 1)
            ->assertJsonPath('groups.1.skipped.0.description', 'Día local');
    }

    public function test_the_holidays_left_unchecked_are_scheduled(): void
    {
        $groups = $this->twoGroups();
        Holiday::create(['date' => '2027-03-02', 'description' => 'Día local', 'status' => true]);   // martes: trabaja el grupo Sur
        Holiday::create(['date' => '2027-03-03', 'description' => 'Otro día', 'status' => true]);    // miércoles: trabaja el grupo Norte

        // Se elige programar solo el del martes: el del miércoles se sigue omitiendo.
        $this->mass($groups, ['include_holidays' => ['2027-03-02']])->assertOk()
            ->assertJsonPath('total', 4)
            ->assertJsonPath('groups.0.count', 2)
            ->assertJsonPath('groups.0.skipped.0.description', 'Otro día')
            ->assertJsonPath('groups.1.count', 2)
            ->assertJsonPath('groups.1.warnings.0', 'Se programan también 1 feriado: 02/03/2027 (Día local).');

        $this->mass($groups, ['include_holidays' => ['2027-03-02', '2027-03-03']])->assertOk()->assertJsonPath('total', 5);
    }

    public function test_the_old_holiday_checkbox_still_includes_all_of_them(): void
    {
        $groups = $this->twoGroups();
        Holiday::create(['date' => '2027-03-02', 'description' => 'Día local', 'status' => true]);

        $this->mass($groups, ['include_holidays' => 1])->assertOk()
            ->assertJsonPath('total', 5)
            ->assertJsonPath('groups.1.warnings.0', 'Se programan también 1 feriado: 02/03/2027 (Día local).');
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
