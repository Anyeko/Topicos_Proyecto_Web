<?php

namespace Tests\Feature\Admin;

use App\Models\Attendance;
use App\Models\Contract;
use App\Models\Holiday;
use App\Models\Programming;
use App\Models\ProgrammingChange;
use App\Models\StaffGroup;
use App\Models\User;
use App\Models\Vacation;
use App\Models\Vehicle;
use Illuminate\Testing\TestResponse;

/** Programación individual: «Validar disponibilidad», guardar, modificar, eliminar, finalizar y el listado. */
class ProgrammingTest extends ProgrammingTestCase
{
    private function validatePlan(array $plan, string $suffix = ''): TestResponse
    {
        return $this->postJson('/admin/programmings/validate' . $suffix, $plan)->assertOk();
    }

    /** Un segundo grupo con su propia zona, vehículo y personal (no choca con el primero). */
    private function otherGroup(array $overrides = []): StaffGroup
    {
        return $this->group(array_merge([
            'zone_id' => $this->zone('Zona Sur')->id,
            'vehicle_id' => $this->vehicle(3)->id,
        ], $overrides));
    }

    // ---- Listado ------------------------------------------------------------------------------------------------

    public function test_the_list_page_has_the_filters_the_buttons_and_the_columns(): void
    {
        $this->get('/admin/programmings')
            ->assertOk()
            ->assertSee('Nueva programación')
            ->assertSee('Programación masiva')
            ->assertSee('Ir al inicio')
            ->assertSee('Fecha de inicio')
            ->assertSee('Fecha de fin')
            ->assertSee('Todas las zonas')
            ->assertSee('Todos los turnos')
            ->assertSee('Limpiar')
            ->assertSeeInOrder(['Fecha', 'Estado', 'Zona', 'Turno', 'Vehículo', 'Conductor', 'Ayudantes', 'Registro', 'Modificación']);
    }

    public function test_the_list_data_shows_zone_shift_vehicle_and_crew(): void
    {
        $group = $this->group();
        $this->programming($group, self::MONDAY);

        $row = $this->rows('/admin/programmings?from=2027-03-01&to=2027-03-31')[0];

        $this->assertSame('2027-03-01', $row['date_iso']);
        $this->assertStringContainsString('01/03/2027', $row['date']);
        $this->assertStringContainsString('Programado', $row['status']);
        $this->assertSame($group->zone->name, $row['zone']);
        $this->assertStringContainsString('Mañana', $row['schedule']);
        $this->assertStringContainsString($group->vehicle->plate, $row['vehicle']);
        $this->assertSame($group->driver->full_name, $row['driver']);
        $this->assertStringContainsString($group->assistants->first()->full_name, $row['assistants']);
        $this->assertStringContainsString('btnEditar', $row['actions'], 'Programado: se puede modificar');
        $this->assertStringContainsString('frmFinish', $row['actions']);
        $this->assertStringContainsString('frmEliminar', $row['actions']);
        $this->assertStringContainsString('btnDetalle', $row['actions']);
        $this->assertSame('', $row['DT_RowClass']);
    }

    public function test_a_finished_programming_only_offers_the_detail_and_has_its_own_row_style(): void
    {
        $group = $this->group();
        $this->programming($group, '2026-03-02', ['status' => Programming::FINISHED]);

        $row = $this->rows('/admin/programmings?from=2026-03-01&to=2026-03-31')[0];

        $this->assertStringContainsString('Finalizado', $row['status']);
        $this->assertStringContainsString('btnDetalle', $row['actions']);
        $this->assertStringNotContainsString('btnEditar', $row['actions']);
        $this->assertStringNotContainsString('frmFinish', $row['actions']);
        $this->assertStringNotContainsString('frmEliminar', $row['actions']);
        $this->assertSame('row-finished', $row['DT_RowClass']);
    }

    public function test_the_list_returns_every_row_when_the_page_asks_for_all_of_them(): void
    {
        $group = $this->group(['days' => [1, 2, 3, 4, 5, 6, 7]]);
        foreach (range(1, 12) as $day) {
            $this->programming($group, sprintf('2027-03-%02d', $day), ['driver_id' => $this->driver()->id]);
        }

        // Sin «length»: DataTables en el navegador pide todo con length=-1 para filtrar y exportar sin paginar en el servidor.
        $rows = $this->getJson('/admin/programmings?from=2027-03-01&to=2027-03-31&start=0&length=-1', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->json('data');

        $this->assertCount(12, $rows);
    }

    public function test_the_list_can_be_filtered_by_dates_zone_and_shift(): void
    {
        $morning = $this->group(['name' => 'Mañana norte']);
        $night = $this->schedule('Noche', '20:00', '04:00');
        $south = $this->otherGroup(['name' => 'Noche sur', 'schedule_id' => $night->id]);
        $this->programming($morning, '2027-03-01');
        $this->programming($morning, '2027-04-05');
        $this->programming($south, '2027-03-03');

        $dates = fn (string $query) => collect($this->rows('/admin/programmings?' . $query))->pluck('date_iso')->sort()->values()->all();

        $this->assertSame(['2027-03-01', '2027-03-03'], $dates('from=2027-03-01&to=2027-03-31'));
        $this->assertSame(['2027-04-05'], $dates('from=2027-04-01'));
        $this->assertSame(['2027-03-03'], $dates("zone={$south->zone_id}"));
        $this->assertSame(['2027-03-03'], $dates("schedule={$night->id}"));
        $this->assertSame(['2027-03-01', '2027-04-05'], $dates("schedule={$morning->schedule_id}"));
    }

    public function test_the_list_marks_programmings_that_fall_on_an_active_holiday(): void
    {
        $group = $this->group();
        $this->programming($group, '2027-03-03');
        Holiday::create(['date' => '2027-03-03', 'description' => 'Día local', 'status' => true]);

        $this->assertStringContainsString('Feriado', $this->rows('/admin/programmings?from=2027-03-01&to=2027-03-31')[0]['date']);
    }

    // ---- Validar disponibilidad ------------------------------------------------------------------------------------

    public function test_a_valid_plan_reports_the_days_it_will_create(): void
    {
        $group = $this->group();

        $this->validatePlan($this->planFor($group))
            ->assertJson(['ok' => true, 'count' => 3, 'errors' => [], 'suggestions' => [], 'skipped' => []]);
    }

    public function test_empty_assistant_slots_are_ignored(): void
    {
        $group = $this->group();

        // El formulario envía un campo por cada puesto de ayudante que cabe en el vehículo, aunque quede en blanco.
        $plan = $this->planFor($group, ['assistants' => [$group->assistants->first()->id, '', '']]);

        $this->validatePlan($plan)->assertJson(['ok' => true, 'count' => 3]);
        $this->postJson('/admin/programmings', $plan)->assertOk();
        $this->assertSame(1, Programming::first()->assistants()->count());
    }

    public function test_validating_does_not_save_anything(): void
    {
        $this->validatePlan($this->planFor($this->group()));

        $this->assertSame(0, Programming::count());
    }

    public function test_active_holidays_are_skipped_and_reported(): void
    {
        $group = $this->group();
        Holiday::create(['date' => '2027-03-03', 'description' => 'Día local', 'status' => true]);
        Holiday::create(['date' => '2027-03-05', 'description' => 'Inactivo', 'status' => false]);

        $this->validatePlan($this->planFor($group))
            ->assertJson(['ok' => true, 'count' => 2])
            ->assertJsonPath('skipped.0', ['date' => '03/03/2027', 'description' => 'Día local']);
    }

    public function test_a_range_whose_working_days_are_all_holidays_has_nothing_to_schedule(): void
    {
        $group = $this->group();
        Holiday::create(['date' => '2027-03-01', 'description' => 'Día local', 'status' => true]);

        $this->validatePlan($this->planFor($group, ['days' => [1], 'end_date' => '2027-03-02']))
            ->assertJsonPath('ok', false)
            ->assertJsonPath('errors.0', 'Todos los días de trabajo (Lunes) entre el 01/03/2027 y el 02/03/2027 son feriados: 01/03/2027 Día local. Los feriados activos no se programan.');
    }

    public function test_a_range_without_any_working_day_has_nothing_to_schedule(): void
    {
        $group = $this->group();

        $this->validatePlan($this->planFor($group, ['days' => [2], 'end_date' => '2027-03-01']))
            ->assertJsonPath('ok', false)
            ->assertJsonPath('errors.0', 'No hay ningún día de trabajo (Martes) entre el 01/03/2027 y el 01/03/2027. Amplíe el rango o cambie los días.');
    }

    public function test_approved_vacations_block_the_person_and_a_replacement_is_suggested(): void
    {
        $group = $this->group();
        $assistant = $group->assistants->first();
        $spare = $this->assistant(['name' => 'Reemplazo']);
        Vacation::create(['user_id' => $assistant->id, 'start_date' => '2027-03-03', 'end_date' => '2027-03-04', 'days' => 2, 'status' => Vacation::APPROVED]);

        $this->validatePlan($this->planFor($group))
            ->assertJsonPath('ok', false)
            ->assertJsonPath('errors.0', "{$assistant->full_name}: Tiene vacaciones aprobadas (afecta 03/03/2027).")
            ->assertJsonPath('suggestions.0', "Reemplazar a {$assistant->full_name} con {$spare->full_name}");
    }

    public function test_pending_and_rejected_vacations_do_not_block(): void
    {
        $group = $this->group();
        $assistant = $group->assistants->first();
        Vacation::create(['user_id' => $assistant->id, 'start_date' => '2027-03-01', 'end_date' => '2027-03-02', 'days' => 2, 'status' => Vacation::PENDING]);
        Vacation::create(['user_id' => $assistant->id, 'start_date' => '2027-03-03', 'end_date' => '2027-03-04', 'days' => 2, 'status' => Vacation::REJECTED]);

        $this->validatePlan($this->planFor($group))->assertJsonPath('ok', true);
    }

    public function test_people_without_a_valid_contract_are_not_available(): void
    {
        $group = $this->group();
        $driver = $group->driver;
        // El contrato del conductor termina el 2 de marzo: el 3 y el 5 ya no tiene contrato.
        Contract::where('user_id', $driver->id)->update(['type' => Contract::TEMPORARY, 'end_date' => '2027-03-02']);

        $this->validatePlan($this->planFor($group))
            ->assertJsonPath('ok', false)
            ->assertJsonPath('errors.0', "{$driver->full_name}: Empleado no disponible por razones de contrato: no tiene un contrato vigente (afecta 03/03/2027, 05/03/2027).");
    }

    public function test_a_person_without_any_contract_is_not_available_any_day(): void
    {
        $group = $this->group();
        Contract::where('user_id', $group->driver_id)->delete();

        $this->validatePlan($this->planFor($group))
            ->assertJsonPath('errors.0', "{$group->driver->full_name}: Empleado no disponible por razones de contrato: no tiene un contrato vigente (afecta 01/03/2027, 03/03/2027, 05/03/2027).");
    }

    public function test_an_inactive_contract_does_not_count(): void
    {
        $group = $this->group();
        Contract::where('user_id', $group->driver_id)->update(['is_active' => false]);

        $this->validatePlan($this->planFor($group))->assertJsonPath('ok', false);
    }

    public function test_long_lists_of_dates_are_summarized(): void
    {
        $group = $this->group(['days' => [1, 2, 3, 4, 5, 6, 7]]);
        Contract::where('user_id', $group->driver_id)->delete();

        $this->validatePlan($this->planFor($group))
            ->assertJsonPath('errors.0', "{$group->driver->full_name}: Empleado no disponible por razones de contrato: no tiene un contrato vigente (afecta 01/03/2027, 02/03/2027, 03/03/2027 y 4 días más).");
    }

    public function test_someone_already_scheduled_that_day_cannot_go_in_another_programming(): void
    {
        $first = $this->group();
        $this->programming($first, '2027-03-01');
        // Otro grupo con el mismo conductor, en otro turno: el mismo día no puede salir en dos recorridos.
        $second = $this->otherGroup(['driver_id' => $first->driver_id, 'schedule_id' => $this->schedule('Tarde', '12:00', '20:00')->id]);

        $this->validatePlan($this->planFor($second))
            ->assertJsonPath('ok', false)
            ->assertJsonFragment(["{$first->driver->full_name}: Ya está programado en {$first->zone->name} (turno Mañana) (afecta 01/03/2027)."]);
    }

    public function test_the_same_vehicle_cannot_be_in_two_programmings_of_the_same_shift(): void
    {
        $first = $this->group();
        $this->programming($first, '2027-03-03');
        $second = $this->otherGroup(['vehicle_id' => $first->vehicle_id]);

        $this->validatePlan($this->planFor($second))
            ->assertJsonPath('ok', false)
            ->assertJsonPath('errors.0', "El vehículo {$first->vehicle->name} ({$first->vehicle->plate}) ya está asignado a la zona «{$first->zone->name}» en ese turno (afecta 03/03/2027).");
    }

    public function test_the_same_vehicle_can_work_another_shift(): void
    {
        $first = $this->group();
        $this->programming($first, '2027-03-01');
        $afternoon = $this->schedule('Tarde', '12:00', '20:00');
        $second = $this->otherGroup(['vehicle_id' => $first->vehicle_id, 'schedule_id' => $afternoon->id]);

        $this->validatePlan($this->planFor($second))->assertJsonPath('ok', true);
    }

    public function test_days_the_zone_already_has_in_that_shift_are_skipped_with_a_warning(): void
    {
        $first = $this->group();
        $this->programming($first, '2027-03-05');
        // Otro grupo para la misma zona y turno: el viernes 5 ya está programado, los demás días no.
        $second = $this->otherGroup(['zone_id' => $first->zone_id]);

        $warning = "La zona «{$first->zone->name}» ya tiene programación en el turno Mañana (afecta 05/03/2027): esos días no se generan de nuevo.";

        $this->validatePlan($this->planFor($second))
            ->assertJson(['ok' => true, 'count' => 2, 'errors' => []])
            ->assertJsonPath('warnings.0', $warning);

        $this->postJson('/admin/programmings', $this->planFor($second))
            ->assertOk()->assertJson(['message' => 'Se registraron 2 programaciones (1 día ya estaba programado en esa zona y turno)']);

        $this->assertSame(['2027-03-01', '2027-03-03'], Programming::where('staffgroup_id', $second->id)->orderBy('date')->get()->map(fn ($row) => $row->date->toDateString())->all());
        $this->assertSame(1, Programming::whereDate('date', '2027-03-05')->count(), 'No se duplica el día que ya existía');
    }

    public function test_repeating_the_same_programming_generates_nothing_new(): void
    {
        $group = $this->group();
        $this->postJson('/admin/programmings', $this->planFor($group))->assertOk();

        $this->validatePlan($this->planFor($group))
            ->assertJsonPath('ok', false)
            ->assertJsonPath('errors.0', "No quedan días por programar: La zona «{$group->zone->name}» ya tiene programación en el turno Mañana en todos los días elegidos (afecta 01/03/2027, 03/03/2027, 05/03/2027).");

        $this->postJson('/admin/programmings', $this->planFor($group))->assertStatus(422);
        $this->assertSame(3, Programming::count());
    }

    public function test_programming_other_weekdays_completes_the_days_that_were_missing(): void
    {
        $group = $this->group();
        $this->postJson('/admin/programmings', $this->planFor($group))->assertOk(); // lun, mié, vie

        // Toda la semana con la misma configuración: se omiten los 3 días ya programados y se agregan los otros 4.
        $this->validatePlan($this->planFor($group, ['days' => [1, 2, 3, 4, 5, 6, 7]]))
            ->assertJson(['ok' => true, 'count' => 4])
            ->assertJsonPath('warnings.0', "La zona «{$group->zone->name}» ya tiene programación en el turno Mañana (afecta 01/03/2027, 03/03/2027, 05/03/2027): esos días no se generan de nuevo.");

        $this->postJson('/admin/programmings', $this->planFor($group, ['days' => [1, 2, 3, 4, 5, 6, 7]]))->assertOk();
        $this->assertSame(7, Programming::count());
    }

    public function test_the_same_zone_can_be_programmed_in_another_shift_the_same_days(): void
    {
        $first = $this->group();
        $this->programming($first, '2027-03-01');
        $afternoon = $this->schedule('Tarde', '12:00', '20:00');
        $second = $this->otherGroup(['zone_id' => $first->zone_id, 'schedule_id' => $afternoon->id]);

        $this->validatePlan($this->planFor($second))->assertJson(['ok' => true, 'count' => 3, 'warnings' => []]);
    }

    public function test_holidays_are_programmed_only_when_asked_to(): void
    {
        $group = $this->group();
        Holiday::create(['date' => '2027-03-03', 'description' => 'Día local', 'status' => true]);

        $this->validatePlan($this->planFor($group, ['include_holidays' => 0]))->assertJson(['ok' => true, 'count' => 2]);

        $this->validatePlan($this->planFor($group, ['include_holidays' => 1]))
            ->assertJson(['ok' => true, 'count' => 3, 'skipped' => []])
            ->assertJsonPath('warnings.0', 'Se programan también 1 feriado: 03/03/2027 (Día local).');

        $this->postJson('/admin/programmings', $this->planFor($group, ['include_holidays' => 1]))->assertOk();
        $this->assertTrue(Programming::whereDate('date', '2027-03-03')->exists());
    }

    public function test_inactive_holidays_never_matter_with_or_without_the_option(): void
    {
        $group = $this->group();
        Holiday::create(['date' => '2027-03-03', 'description' => 'Inactivo', 'status' => false]);

        $this->validatePlan($this->planFor($group))->assertJson(['count' => 3, 'warnings' => [], 'skipped' => []]);
        $this->validatePlan($this->planFor($group, ['include_holidays' => 1]))->assertJson(['count' => 3, 'warnings' => []]);
    }

    public function test_the_assistants_must_fit_in_the_vehicle_and_at_least_one_is_needed(): void
    {
        $small = $this->vehicle(2);
        $group = $this->group();
        $extra = $this->assistant();

        $this->validatePlan($this->planFor($group, ['vehicle_id' => $small->id, 'assistants' => [$group->assistants->first()->id, $extra->id]]))
            ->assertJsonPath('ok', false)
            ->assertJsonPath('errors.0', "El vehículo {$small->name} admite 2 personas (1 conductor + 1 ayudante): quite ayudantes o elija otro vehículo.");

        $this->validatePlan($this->planFor($group, ['assistants' => []]))
            ->assertJsonPath('errors.0', 'Indique al menos un ayudante.');
    }

    public function test_a_vehicle_with_room_only_for_the_driver_needs_no_assistants(): void
    {
        $group = $this->group();
        $solo = $this->vehicle(1);

        $this->validatePlan($this->planFor($group, ['vehicle_id' => $solo->id, 'assistants' => []]))->assertJsonPath('ok', true);
    }

    public function test_the_driver_is_required_and_nobody_can_fill_two_places(): void
    {
        $group = $this->group();
        $assistant = $group->assistants->first();

        $this->validatePlan($this->planFor($group, ['driver_id' => null]))->assertJsonPath('errors.0', 'Indique el conductor de la programación.');
        $this->validatePlan($this->planFor($group, ['assistants' => [$assistant->id, $assistant->id]]))
            ->assertJsonFragment(['Una misma persona no puede ocupar dos puestos de la programación.']);
    }

    public function test_people_must_be_of_the_right_type_and_active(): void
    {
        $group = $this->group();
        $assistant = $group->assistants->first();
        $inactive = $this->assistant(['status' => false]);

        $this->validatePlan($this->planFor($group, ['driver_id' => $assistant->id, 'assistants' => [$group->driver_id]]))
            ->assertJsonFragment(["{$assistant->full_name}: Es Ayudante y aquí se necesita un Conductor."])
            ->assertJsonFragment(["{$group->driver->full_name}: Es Conductor y aquí se necesita un Ayudante."]);

        $this->validatePlan($this->planFor($group, ['assistants' => [$inactive->id]]))
            ->assertJsonFragment(["{$inactive->full_name}: Está inactivo en el personal y no se le puede asignar."]);
    }

    public function test_the_zone_must_be_active_and_the_vehicle_available(): void
    {
        $group = $this->group();
        $group->zone->update(['status' => false]);
        $group->vehicle->update(['status' => Vehicle::STATUS_MAINTENANCE]);

        $this->validatePlan($this->planFor($group))
            ->assertJsonFragment(["La zona «{$group->zone->name}» está inactiva: no se puede programar."])
            ->assertJsonFragment(["El vehículo {$group->vehicle->name} ({$group->vehicle->plate}) no está disponible: en mantenimiento."]);
    }

    public function test_the_basic_data_is_checked_before_the_availability(): void
    {
        $group = $this->group();

        $this->validatePlan([])
            ->assertJsonPath('ok', false)
            ->assertJsonFragment(['Elija un grupo de personal.'])
            ->assertJsonFragment(['Indique la fecha de inicio.'])
            ->assertJsonFragment(['Indique la fecha de fin.'])
            ->assertJsonFragment(['Marque al menos un día de trabajo.'])
            ->assertJsonFragment(['Elija el turno.'])
            ->assertJsonFragment(['Elija el vehículo.']);

        $this->validatePlan($this->planFor($group, ['start_date' => '2027-03-10', 'end_date' => '2027-03-01']))
            ->assertJsonFragment(['La fecha de fin no puede ser anterior a la de inicio.']);

        $this->validatePlan($this->planFor($group, ['end_date' => '2029-01-01']))
            ->assertJsonFragment(['El rango no puede pasar de 366 días.']);

        $inactive = $this->group(['status' => false]);
        $this->validatePlan($this->planFor($inactive))->assertJsonFragment(['Elija un grupo de personal activo.']);
    }

    // ---- Guardar ----------------------------------------------------------------------------------------------------

    public function test_it_creates_one_programming_per_working_day_with_the_crew_and_a_history_entry(): void
    {
        $group = $this->group();

        $this->postJson('/admin/programmings', $this->planFor($group, ['notes' => 'Llevar guantes']))
            ->assertOk()->assertJson(['message' => 'Se registraron 3 programaciones']);

        $rows = Programming::with('assistants', 'changes')->orderBy('date')->get();
        $this->assertSame(['2027-03-01', '2027-03-03', '2027-03-05'], $rows->map(fn ($row) => $row->date->toDateString())->all());

        foreach ($rows as $row) {
            $this->assertSame($group->id, $row->staffgroup_id);
            $this->assertSame($group->zone_id, $row->zone_id);
            $this->assertSame($group->schedule_id, $row->schedule_id);
            $this->assertSame($group->vehicle_id, $row->vehicle_id);
            $this->assertSame($group->driver_id, $row->driver_id);
            $this->assertSame(Programming::SCHEDULED, $row->status);
            $this->assertSame('Llevar guantes', $row->notes);
            $this->assertSame($group->assistants->pluck('id')->all(), $row->assistants->pluck('id')->all());
            $this->assertSame([ProgrammingChange::CREATED], $row->changes->pluck('action')->all());
            $this->assertSame(auth()->id(), $row->changes->first()->user_id);
        }
    }

    public function test_a_single_programming_uses_the_singular_in_its_message(): void
    {
        $group = $this->group();

        $this->postJson('/admin/programmings', $this->planFor($group, ['end_date' => '2027-03-01']))
            ->assertOk()->assertJson(['message' => 'Se registró 1 programación']);
    }

    public function test_the_turn_and_the_vehicle_of_the_group_can_be_changed_for_this_programming_only(): void
    {
        $group = $this->group();
        $afternoon = $this->schedule('Tarde', '12:00', '20:00');
        $bigger = $this->vehicle(4);
        $second = $this->assistant();

        $this->postJson('/admin/programmings', $this->planFor($group, [
            'schedule_id' => $afternoon->id, 'vehicle_id' => $bigger->id,
            'assistants' => [$group->assistants->first()->id, $second->id],
        ]))->assertOk();

        $row = Programming::first();
        $this->assertSame($afternoon->id, $row->schedule_id);
        $this->assertSame($bigger->id, $row->vehicle_id);
        $this->assertCount(2, $row->assistants);

        $group->refresh();
        $this->assertNotSame($afternoon->id, $group->schedule_id, 'La plantilla no cambia');
        $this->assertNotSame($bigger->id, $group->vehicle_id);
    }

    public function test_the_days_and_the_crew_of_the_group_can_be_changed_before_saving(): void
    {
        $group = $this->group();
        $other = $this->driver(['name' => 'Suplente']);

        $this->postJson('/admin/programmings', $this->planFor($group, ['days' => [2, 4], 'driver_id' => $other->id]))->assertOk();

        $this->assertSame(['2027-03-02', '2027-03-04'], Programming::orderBy('date')->get()->map(fn ($row) => $row->date->toDateString())->all());
        $this->assertSame([$other->id], Programming::pluck('driver_id')->unique()->values()->all());
    }

    public function test_saving_validates_again_even_if_the_button_was_never_pressed(): void
    {
        $group = $this->group();
        Vacation::create(['user_id' => $group->driver_id, 'start_date' => '2027-03-01', 'end_date' => '2027-03-02', 'days' => 2, 'status' => Vacation::APPROVED]);

        $this->postJson('/admin/programmings', $this->planFor($group))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Hay errores que corregir')
            ->assertJsonPath('plan.ok', false)
            ->assertJsonPath('plan.errors.0', "{$group->driver->full_name}: Tiene vacaciones aprobadas (afecta 01/03/2027).");

        $this->assertSame(0, Programming::count());
    }

    public function test_the_same_group_cannot_be_scheduled_twice_for_the_same_days(): void
    {
        $group = $this->group();
        $this->postJson('/admin/programmings', $this->planFor($group))->assertOk();

        $this->postJson('/admin/programmings', $this->planFor($group))->assertStatus(422);

        $this->assertSame(3, Programming::count());
    }

    // ---- Modificar -------------------------------------------------------------------------------------------------

    public function test_the_edit_form_loads_the_programming(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, '2027-03-03', ['notes' => 'Revisar la ruta']);

        $this->get("/admin/programmings/{$programming->id}/edit")
            ->assertOk()
            ->assertSee('2027-03-03')
            ->assertSee($group->name)
            ->assertSee($group->zone->name)
            ->assertSee($group->driver->full_name)
            ->assertSee('Revisar la ruta')
            ->assertSee('Validar disponibilidad');
    }

    public function test_validating_an_edit_ignores_the_programming_itself(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, '2027-03-03');

        // Con la misma fecha, vehículo y personal no hay choque consigo misma.
        $this->validatePlan(['date' => '2027-03-03', 'schedule_id' => $group->schedule_id, 'vehicle_id' => $group->vehicle_id,
            'driver_id' => $group->driver_id, 'assistants' => $group->assistants->pluck('id')->all()], "/{$programming->id}")
            ->assertJson(['ok' => true, 'count' => 1]);
    }

    public function test_a_programming_can_be_modified_and_every_change_is_logged(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, '2027-03-03');
        $newDriver = $this->driver(['name' => 'Nuevo']);
        $newVehicle = $this->vehicle(3);
        $night = $this->schedule('Noche', '20:00', '04:00');

        $this->putJson("/admin/programmings/{$programming->id}", [
            'date' => '2027-03-04', 'schedule_id' => $night->id, 'vehicle_id' => $newVehicle->id,
            'driver_id' => $newDriver->id, 'assistants' => $group->assistants->pluck('id')->all(), 'notes' => 'Cambio por falla',
        ])->assertOk()->assertJson(['message' => 'Programación actualizada']);

        $programming->refresh();
        $this->assertSame('2027-03-04', $programming->date->toDateString());
        $this->assertSame($night->id, $programming->schedule_id);
        $this->assertSame($newVehicle->id, $programming->vehicle_id);
        $this->assertSame($newDriver->id, $programming->driver_id);
        $this->assertSame('Cambio por falla', $programming->notes);
        $this->assertSame($group->zone_id, $programming->zone_id, 'La zona no cambia');

        $change = $programming->changes()->first();
        $this->assertSame(ProgrammingChange::UPDATED, $change->action);
        $labels = collect($change->changes)->pluck('label')->all();
        $this->assertSame(['Fecha', 'Turno', 'Vehículo', 'Conductor', 'Observaciones'], $labels);
        $this->assertSame(['label' => 'Conductor', 'from' => $group->driver->full_name, 'to' => $newDriver->full_name], collect($change->changes)->firstWhere('label', 'Conductor'));
        $this->assertSame(['label' => 'Fecha', 'from' => '03/03/2027', 'to' => '04/03/2027'], collect($change->changes)->firstWhere('label', 'Fecha'));
    }

    public function test_replacing_an_assistant_is_logged_with_the_names(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, '2027-03-03');
        $replacement = $this->assistant(['name' => 'Reemplazo']);

        $this->putJson("/admin/programmings/{$programming->id}", [
            'date' => '2027-03-03', 'schedule_id' => $group->schedule_id, 'vehicle_id' => $group->vehicle_id,
            'driver_id' => $group->driver_id, 'assistants' => [$replacement->id],
        ])->assertOk();

        $change = $programming->changes()->first();
        $this->assertSame([['label' => 'Ayudantes', 'from' => $group->assistants->first()->full_name, 'to' => $replacement->full_name]], $change->changes);
    }

    public function test_saving_without_changes_leaves_no_history_entry(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, '2027-03-03');

        $this->putJson("/admin/programmings/{$programming->id}", [
            'date' => '2027-03-03', 'schedule_id' => $group->schedule_id, 'vehicle_id' => $group->vehicle_id,
            'driver_id' => $group->driver_id, 'assistants' => $group->assistants->pluck('id')->all(),
        ])->assertOk()->assertJson(['message' => 'No hubo cambios que guardar']);

        $this->assertSame(0, $programming->changes()->count());
    }

    public function test_a_modification_is_validated_like_a_new_programming(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, '2027-03-03');
        $other = $this->otherGroup();
        $this->programming($other, '2027-03-04');

        // La misma persona (conductor del otro grupo) ya sale el día 4.
        $this->putJson("/admin/programmings/{$programming->id}", [
            'date' => '2027-03-04', 'schedule_id' => $group->schedule_id, 'vehicle_id' => $group->vehicle_id,
            'driver_id' => $other->driver_id, 'assistants' => $group->assistants->pluck('id')->all(),
        ])->assertStatus(422)->assertJsonPath('plan.ok', false);

        $this->assertSame('2027-03-03', $programming->fresh()->date->toDateString());
    }

    public function test_a_modification_can_move_a_programming_onto_a_holiday_on_purpose(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, '2027-03-03');
        Holiday::create(['date' => '2027-03-04', 'description' => 'Día local', 'status' => true]);

        // Al modificar se elige una fecha concreta a propósito: el feriado no la descarta, solo se avisa.
        $body = [
            'date' => '2027-03-04', 'schedule_id' => $group->schedule_id, 'vehicle_id' => $group->vehicle_id,
            'driver_id' => $group->driver_id, 'assistants' => $group->assistants->pluck('id')->all(),
        ];

        $this->postJson("/admin/programmings/validate/{$programming->id}", $body)
            ->assertJson(['ok' => true, 'count' => 1])
            ->assertJsonPath('warnings.0', 'Se programan también 1 feriado: 04/03/2027 (Día local).');
        $this->putJson("/admin/programmings/{$programming->id}", $body)->assertOk();
        $this->assertSame('2027-03-04', $programming->fresh()->date->toDateString());
    }

    public function test_a_modification_cannot_land_on_a_day_the_zone_already_has_in_that_shift(): void
    {
        $first = $this->group();
        $this->programming($first, '2027-03-03');
        $second = $this->otherGroup(['zone_id' => $first->zone_id]);
        $programming = $this->programming($second, '2027-03-04');

        // Al modificar un día no se puede omitir ese día: chocar con otra programación de la zona es un error.
        $this->putJson("/admin/programmings/{$programming->id}", [
            'date' => '2027-03-03', 'schedule_id' => $second->schedule_id, 'vehicle_id' => $second->vehicle_id,
            'driver_id' => $second->driver_id, 'assistants' => $second->assistants->pluck('id')->all(),
        ])->assertStatus(422)->assertJsonPath('plan.errors.0', "La zona «{$first->zone->name}» ya tiene una programación en ese turno (afecta 03/03/2027).");
    }

    public function test_a_finished_programming_cannot_be_edited_or_modified(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, '2027-03-03', ['status' => Programming::FINISHED]);

        $this->get("/admin/programmings/{$programming->id}/edit")->assertStatus(409);
        $this->putJson("/admin/programmings/{$programming->id}", [
            'date' => '2027-03-03', 'schedule_id' => $group->schedule_id, 'vehicle_id' => $group->vehicle_id, 'driver_id' => $group->driver_id,
        ])->assertStatus(409)->assertJson(['message' => 'Una programación finalizada ya no se puede modificar.']);
    }

    // ---- Eliminar ----------------------------------------------------------------------------------------------------

    public function test_a_scheduled_programming_can_be_deleted_with_its_history(): void
    {
        $programming = $this->programming($this->group());
        $programming->logChange(ProgrammingChange::CREATED);

        $this->deleteJson("/admin/programmings/{$programming->id}")->assertOk()->assertJson(['message' => 'Programación eliminada']);

        $this->assertSame(0, Programming::count());
        $this->assertSame(0, ProgrammingChange::count());
    }

    public function test_a_finished_programming_cannot_be_deleted(): void
    {
        $programming = $this->programming($this->group(), '2027-03-01', ['status' => Programming::FINISHED]);

        $this->deleteJson("/admin/programmings/{$programming->id}")->assertStatus(409)
            ->assertJson(['message' => 'Una programación finalizada no se puede eliminar.']);
        $this->assertSame(1, Programming::count());
    }

    public function test_things_used_by_a_programming_cannot_be_deleted(): void
    {
        $group = $this->group();
        $this->programming($group);

        $this->deleteJson("/admin/zones/{$group->zone_id}")->assertStatus(409);
        $this->deleteJson("/admin/schedules/{$group->schedule_id}")->assertStatus(409);
        $this->deleteJson("/admin/vehicles/{$group->vehicle_id}")->assertStatus(409);
        $this->deleteJson("/admin/personnel/{$group->driver_id}")->assertStatus(409);
    }

    // ---- Finalizar ---------------------------------------------------------------------------------------------------

    private function attend(Programming $programming, ?User $user = null): void
    {
        foreach ($user ? [$user] : $programming->load('driver', 'assistants')->crew() as $person) {
            Attendance::create([
                'user_id' => $person->id, 'marked_at' => $programming->date->copy()->setTime(5, 0),
                'type' => Attendance::IN, 'status' => Attendance::PRESENT,
            ]);
        }
    }

    public function test_a_programming_is_finished_when_everyone_attended_that_day(): void
    {
        $programming = $this->programming($this->group(), '2026-03-02');
        $this->attend($programming);

        $this->postJson("/admin/programmings/{$programming->id}/finish")->assertOk()->assertJson(['message' => 'Programación finalizada']);

        $programming->refresh();
        $this->assertTrue($programming->isFinished());
        $this->assertNotNull($programming->finished_at);
        $this->assertSame(ProgrammingChange::FINISHED, $programming->changes()->first()->action);
    }

    public function test_it_cannot_be_finished_if_someone_has_no_attendance(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, '2026-03-02');
        $this->attend($programming, $group->driver);

        $this->postJson("/admin/programmings/{$programming->id}/finish")
            ->assertStatus(409)
            ->assertJsonPath('message', "No se puede finalizar: {$group->assistants->first()->full_name} no registra asistencia el 02/03/2026. Regístrela en Asistencias o reemplace al personal con «Modificar».");

        $this->assertFalse($programming->fresh()->isFinished());
    }

    public function test_absent_marks_do_not_count_as_attendance(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, '2026-03-02');
        $this->attend($programming);
        Attendance::where('user_id', $group->driver_id)->update(['status' => Attendance::ABSENT]);

        $this->postJson("/admin/programmings/{$programming->id}/finish")->assertStatus(409);
    }

    public function test_a_future_programming_cannot_be_finished_yet(): void
    {
        $programming = $this->programming($this->group(), now()->addDays(3)->toDateString());
        $this->attend($programming);

        $this->postJson("/admin/programmings/{$programming->id}/finish")
            ->assertStatus(409)
            ->assertJsonPath('message', 'Todavía no se puede finalizar: la programación es del ' . now()->addDays(3)->format('d/m/Y') . '.');
    }

    public function test_a_finished_programming_cannot_be_finished_again(): void
    {
        $programming = $this->programming($this->group(), '2026-03-02', ['status' => Programming::FINISHED]);

        $this->postJson("/admin/programmings/{$programming->id}/finish")->assertStatus(409)->assertJson(['message' => 'La programación ya está finalizada.']);
    }

    // ---- Detalle e historial -------------------------------------------------------------------------------------

    public function test_the_detail_shows_the_data_and_the_history_of_changes(): void
    {
        $group = $this->group();
        $this->postJson('/admin/programmings', $this->planFor($group, ['end_date' => '2027-03-01', 'notes' => 'Con lluvia']))->assertOk();
        $programming = Programming::first();
        $replacement = $this->driver(['name' => 'Suplente']);

        $this->putJson("/admin/programmings/{$programming->id}", [
            'date' => '2027-03-01', 'schedule_id' => $group->schedule_id, 'vehicle_id' => $group->vehicle_id,
            'driver_id' => $replacement->id, 'assistants' => $group->assistants->pluck('id')->all(), 'notes' => 'Con lluvia',
        ])->assertOk();

        $this->get("/admin/programmings/{$programming->id}")
            ->assertOk()
            ->assertSee('Programado')
            ->assertSee($group->name)
            ->assertSee($group->zone->name)
            ->assertSee($replacement->full_name)
            ->assertSee('Con lluvia')
            ->assertSee('Historial de cambios')
            ->assertSeeInOrder(['Programación modificada', 'Conductor:', $group->driver->full_name, $replacement->full_name, 'Programación creada']);
    }
}
