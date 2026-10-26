<?php

namespace Tests\Feature\Admin;

use App\Models\Programming;
use App\Models\StaffGroup;
use App\Models\Vehicle;
use App\Models\Zone;

class StaffGroupTest extends ProgrammingTestCase
{
    private ?Zone $zoneModel = null;
    private ?Vehicle $vehicleModel = null;

    /** Datos válidos de un grupo nuevo; crea la zona, el vehículo (capacidad 3) y el personal que hacen falta. */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Grupo A',
            'schedule_id' => $this->schedule()->id,
            'zone_id' => ($this->zoneModel ??= $this->zone())->id,
            'vehicle_id' => ($this->vehicleModel ??= $this->vehicle(3))->id,
            'days' => [5, 1, 3],
            'driver_id' => $this->driver()->id,
            'assistants' => [$this->assistant()->id, $this->assistant()->id],
            'status' => 1,
        ], $overrides);
    }

    public function test_the_list_page_has_its_columns(): void
    {
        $this->get('/admin/staffgroups')
            ->assertOk()
            ->assertSee('Nuevo grupo')
            ->assertSeeInOrder(['Nombre', 'Turno', 'Zona', 'Vehículo', 'Conductor', 'Ayudantes', 'Días', 'Estado', 'Registro', 'Modificación']);
    }

    public function test_the_list_data_shows_the_template_of_each_group(): void
    {
        $group = $this->group(['days' => [5, 1, 3]]);

        $row = $this->rows('/admin/staffgroups')[0];

        $this->assertSame($group->name, $row['name']);
        $this->assertStringContainsString('Mañana', $row['schedule']);
        $this->assertSame($group->zone->name, $row['zone']);
        $this->assertStringContainsString($group->vehicle->plate, $row['vehicle']);
        $this->assertStringContainsString($group->driver->full_name, $row['driver']);
        $this->assertStringContainsString($group->assistants->first()->full_name, $row['assistants']);
        // Los días salen en orden de la semana, no en el que se marcaron.
        $this->assertSame(['Lun', 'Mié', 'Vie'], $this->dayLabels($row['days']));
        $this->assertStringContainsString('Activo', $row['status']);
    }

    /** @return array<int, string> */
    private function dayLabels(string $html): array
    {
        preg_match_all('/<span class="day-chip"[^>]*>([^<]+)<\/span>/u', $html, $matches);

        return $matches[1];
    }

    public function test_a_group_can_be_created_with_its_template(): void
    {
        $payload = $this->payload();

        $this->postJson('/admin/staffgroups', $payload)->assertOk()->assertJson(['message' => 'Grupo de personal registrado']);

        $group = StaffGroup::with('assistants')->first();
        $this->assertSame('Grupo A', $group->name);
        $this->assertSame([1, 3, 5], $group->days, 'Los días se guardan ordenados');
        $this->assertSame($payload['driver_id'], $group->driver_id);
        $this->assertSame($payload['assistants'], $group->assistants->pluck('id')->all(), 'Los ayudantes conservan su orden');
        $this->assertTrue($group->status);
    }

    public function test_the_personnel_is_optional_because_the_group_is_only_a_template(): void
    {
        $this->postJson('/admin/staffgroups', $this->payload(['driver_id' => null, 'assistants' => []]))->assertOk();

        $group = StaffGroup::first();
        $this->assertNull($group->driver_id);
        $this->assertCount(0, $group->assistants);
    }

    public function test_blank_assistant_slots_are_ignored(): void
    {
        $assistant = $this->assistant();

        $this->postJson('/admin/staffgroups', $this->payload(['assistants' => [0 => '', 1 => $assistant->id]]))->assertOk();

        $this->assertSame([$assistant->id], StaffGroup::first()->assistants->pluck('id')->all());
    }

    public function test_name_schedule_zone_vehicle_days_and_status_are_required(): void
    {
        $this->postJson('/admin/staffgroups', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'schedule_id', 'zone_id', 'vehicle_id', 'days', 'status'])
            ->assertJsonPath('errors.days.0', 'Marque al menos un día de trabajo.');
    }

    public function test_the_name_must_be_unique(): void
    {
        $this->group(['name' => 'Grupo A']);

        $this->postJson('/admin/staffgroups', $this->payload(['name' => 'Grupo A']))->assertJsonValidationErrors('name');
    }

    public function test_the_days_must_be_weekdays(): void
    {
        $this->postJson('/admin/staffgroups', $this->payload(['days' => [0, 8]]))->assertJsonValidationErrors(['days.0', 'days.1']);
    }

    public function test_the_driver_must_be_an_active_driver(): void
    {
        $assistant = $this->assistant();
        $inactive = $this->driver(['status' => false]);

        $this->postJson('/admin/staffgroups', $this->payload(['driver_id' => $assistant->id]))
            ->assertJsonPath('errors.driver_id.0', 'Elija un conductor activo del personal.');
        $this->postJson('/admin/staffgroups', $this->payload(['driver_id' => $inactive->id]))->assertJsonValidationErrors('driver_id');
    }

    public function test_the_assistants_must_be_active_assistants(): void
    {
        $driver = $this->driver();

        $errors = $this->postJson('/admin/staffgroups', $this->payload(['assistants' => [$driver->id]]))->assertStatus(422)->json('errors');

        $this->assertSame('Elija un ayudante activo del personal.', $errors['assistants.0'][0]);
    }

    public function test_a_person_cannot_fill_two_places_of_the_same_group(): void
    {
        $driver = $this->driver();
        $assistant = $this->assistant();

        $errors = $this->postJson('/admin/staffgroups', $this->payload(['driver_id' => $driver->id, 'assistants' => [$assistant->id, $assistant->id]]))
            ->assertStatus(422)->json('errors');

        $this->assertSame('Esta persona ya está en el grupo como ayudante.', $errors['assistants.1'][0]);
    }

    public function test_the_assistants_must_fit_in_the_vehicle(): void
    {
        $small = $this->vehicle(2);

        // Capacidad 2 = 1 conductor + 1 ayudante: con dos ayudantes sobra uno.
        $this->postJson('/admin/staffgroups', $this->payload(['vehicle_id' => $small->id]))
            ->assertStatus(422)
            ->assertJsonPath('errors.assistants.0', "El vehículo {$small->name} admite 2 personas (1 conductor + 1 ayudante): quite ayudantes o elija otro vehículo.");
    }

    public function test_only_available_vehicles_and_active_zones_can_be_chosen(): void
    {
        $maintenance = $this->vehicle(3, ['status' => Vehicle::STATUS_MAINTENANCE]);
        $inactiveZone = $this->zone('Zona inactiva', active: false);

        $this->postJson('/admin/staffgroups', $this->payload(['vehicle_id' => $maintenance->id]))
            ->assertJsonPath('errors.vehicle_id.0', 'Elija un vehículo disponible.');
        $this->postJson('/admin/staffgroups', $this->payload(['zone_id' => $inactiveZone->id]))
            ->assertJsonPath('errors.zone_id.0', 'Elija una zona activa.');
    }

    public function test_a_group_keeps_its_zone_and_vehicle_even_if_they_stop_being_available(): void
    {
        $group = $this->group();
        $group->vehicle->update(['status' => Vehicle::STATUS_MAINTENANCE]);
        $group->zone->update(['status' => false]);

        $this->putJson("/admin/staffgroups/{$group->id}", $this->payload([
            'name' => 'Grupo editado', 'zone_id' => $group->zone_id, 'vehicle_id' => $group->vehicle_id,
            'driver_id' => null, 'assistants' => [],
        ]))->assertOk();

        $this->assertSame('Grupo editado', $group->fresh()->name);
    }

    public function test_two_active_groups_of_the_same_zone_cannot_share_shift_and_days(): void
    {
        $this->postJson('/admin/staffgroups', $this->payload(['name' => 'Grupo A', 'days' => [1, 3]]))->assertOk();

        // Misma zona, mismo turno y el miércoles en común: al programar se cruzarían.
        $errors = $this->postJson('/admin/staffgroups', $this->payload(['name' => 'Grupo B', 'days' => [3, 4]]))
            ->assertStatus(422)->json('errors');

        $this->assertSame('Ya existe el grupo «Grupo A» para esta zona en el turno Mañana con días en común (Lun, Mié): dos grupos de una misma zona no pueden cruzarse en turno y días.', $errors['zone_id'][0]);
        $this->assertSame(1, StaffGroup::count());
    }

    public function test_a_zone_can_have_other_groups_on_other_days_or_in_another_shift(): void
    {
        $this->postJson('/admin/staffgroups', $this->payload(['name' => 'Grupo A', 'days' => [1, 3, 5]]))->assertOk();

        // Mismo turno, otros días.
        $this->postJson('/admin/staffgroups', $this->payload(['name' => 'Grupo B', 'days' => [2, 4, 6]]))->assertOk();
        // Mismos días, otro turno.
        $night = $this->schedule('Noche', '20:00', '04:00');
        $this->postJson('/admin/staffgroups', $this->payload(['name' => 'Grupo C', 'days' => [1, 3, 5], 'schedule_id' => $night->id]))->assertOk();

        $this->assertSame(3, StaffGroup::count());
    }

    public function test_an_inactive_group_of_the_same_zone_does_not_block_and_an_inactive_new_one_is_not_checked(): void
    {
        $this->postJson('/admin/staffgroups', $this->payload(['name' => 'Viejo', 'days' => [1, 3], 'status' => 0]))->assertOk();
        $this->postJson('/admin/staffgroups', $this->payload(['name' => 'Nuevo', 'days' => [1, 3]]))->assertOk();

        // Con uno activo en la zona, otro grupo que quede inactivo puede repetir turno y días.
        $this->postJson('/admin/staffgroups', $this->payload(['name' => 'Reserva', 'days' => [1, 3], 'status' => 0]))->assertOk();

        $this->assertSame(3, StaffGroup::count());
    }

    public function test_the_zone_rule_is_reported_by_the_live_check(): void
    {
        $this->postJson('/admin/staffgroups', $this->payload(['name' => 'Grupo A', 'days' => [1, 3]]))->assertOk();

        $this->postJson('/admin/staffgroups/check', $this->payload(['name' => 'Grupo B', 'days' => [3]]))
            ->assertOk()->assertJsonStructure(['errors' => ['zone_id'], 'notes']);
        $this->postJson('/admin/staffgroups/check', $this->payload(['name' => 'Grupo B', 'days' => [2]]))
            ->assertOk()->assertJsonPath('errors', []);
    }

    public function test_a_person_in_two_groups_of_the_same_shift_and_days_only_gets_a_warning(): void
    {
        $driver = $this->driver();
        $south = $this->zone('Zona Sur');
        $this->postJson('/admin/staffgroups', $this->payload(['name' => 'Grupo A', 'days' => [1, 3], 'driver_id' => $driver->id, 'assistants' => []]))->assertOk();

        // Otra zona, mismo conductor, mismo turno y el miércoles en común: se puede guardar (es solo una plantilla)...
        $other = $this->payload(['name' => 'Grupo B', 'zone_id' => $south->id, 'days' => [3, 4], 'driver_id' => $driver->id, 'assistants' => []]);
        $response = $this->postJson('/admin/staffgroups/check', $other)->assertOk()->assertJsonPath('errors', []);

        // ...pero se avisa, porque programar los dos el mismo día chocaría.
        $this->assertSame('warn', $response->json('notes.driver_id.state'));
        $this->assertStringContainsString('También está en el grupo «Grupo A» (turno Mañana, Lun, Mié)', $response->json('notes.driver_id.text'));
        $this->postJson('/admin/staffgroups', $other)->assertOk();
    }

    public function test_the_same_people_can_work_other_days_or_another_shift(): void
    {
        $driver = $this->driver();
        $this->postJson('/admin/staffgroups', $this->payload(['name' => 'Grupo A', 'days' => [1, 3], 'driver_id' => $driver->id, 'assistants' => []]))->assertOk();

        // Otros días: el conductor del audio del docente trabaja en dos grupos con días distintos.
        $this->postJson('/admin/staffgroups', $this->payload(['name' => 'Grupo B', 'days' => [2, 4], 'driver_id' => $driver->id, 'assistants' => [], 'vehicle_id' => $this->vehicle(3)->id]))->assertOk();
        // Mismo día, otro turno.
        $night = $this->schedule('Noche', '20:00', '04:00');
        $this->postJson('/admin/staffgroups', $this->payload(['name' => 'Grupo C', 'days' => [1, 3], 'driver_id' => $driver->id, 'assistants' => [], 'schedule_id' => $night->id]))->assertOk();

        $this->assertSame(3, StaffGroup::count());
    }

    public function test_an_inactive_group_does_not_block_anyone(): void
    {
        $driver = $this->driver();
        $this->group(['name' => 'Viejo', 'driver_id' => $driver->id, 'status' => false]);

        $this->postJson('/admin/staffgroups', $this->payload(['driver_id' => $driver->id, 'assistants' => []]))->assertOk();
    }

    public function test_a_vehicle_can_be_in_several_groups_because_programming_checks_it_day_by_day(): void
    {
        $vehicle = $this->vehicle(3);
        $south = $this->zone('Zona Sur');
        $this->postJson('/admin/staffgroups', $this->payload(['name' => 'Grupo A', 'vehicle_id' => $vehicle->id, 'driver_id' => null, 'assistants' => []]))->assertOk();

        $this->postJson('/admin/staffgroups', $this->payload(['name' => 'Grupo B', 'zone_id' => $south->id, 'vehicle_id' => $vehicle->id, 'driver_id' => null, 'assistants' => []]))->assertOk();
    }

    public function test_editing_a_group_does_not_conflict_with_itself(): void
    {
        $payload = $this->payload();
        $this->postJson('/admin/staffgroups', $payload)->assertOk();
        $group = StaffGroup::first();

        $this->putJson("/admin/staffgroups/{$group->id}", array_merge($payload, ['name' => 'Grupo A2']))->assertOk()->assertJson(['message' => 'Grupo de personal actualizado']);

        $this->assertSame('Grupo A2', $group->fresh()->name);
    }

    public function test_the_live_check_reports_errors_and_notes_without_saving(): void
    {
        $withoutContract = $this->assistant([], withContract: false);
        $available = $this->driver();

        $response = $this->postJson('/admin/staffgroups/check', $this->payload([
            'driver_id' => $available->id, 'assistants' => [$withoutContract->id], 'name' => '',
        ]))->assertOk();

        // «Sin nombre» no es error en la validación en vivo: solo se avisa de lo ya escrito.
        $response->assertJsonPath('notes.driver_id.state', 'ok')
            ->assertJsonPath('notes.driver_id.text', 'Disponible para los días seleccionados');
        $this->assertSame('warn', $response->json('notes')['assistants.0']['state'], 'Sin contrato vigente: aviso, no error');
        $this->assertSame(0, StaffGroup::count());
    }

    public function test_the_live_check_warns_about_a_person_already_in_another_group(): void
    {
        $other = $this->group(['name' => 'Grupo A']);
        $south = $this->zone('Zona Sur');

        $this->postJson('/admin/staffgroups/check', $this->payload(['name' => 'Grupo B', 'zone_id' => $south->id, 'driver_id' => $other->driver_id, 'assistants' => []]))
            ->assertOk()
            ->assertJsonPath('errors', [])
            ->assertJsonPath('notes.driver_id.state', 'warn');
    }

    public function test_the_edit_form_loads_the_group_with_its_personnel(): void
    {
        $group = $this->group(['name' => 'Grupo Norte', 'days' => [2, 4]]);

        $this->get("/admin/staffgroups/{$group->id}/edit")
            ->assertOk()
            ->assertSee('Grupo Norte')
            ->assertSee($group->driver->full_name)
            ->assertSee($group->assistants->first()->full_name)
            ->assertSee('Capacidad: 3')
            ->assertSee('Estos datos son para preconfigurar el grupo');
    }

    public function test_a_group_can_be_deleted_and_its_programmings_are_kept(): void
    {
        $group = $this->group();
        $programming = $this->programming($group);

        $this->deleteJson("/admin/staffgroups/{$group->id}")->assertOk()->assertJson(['message' => 'Grupo de personal eliminado']);

        $this->assertSame(0, StaffGroup::count());
        $this->assertNull($programming->fresh()->staffgroup_id);
    }

    public function test_the_personnel_search_can_be_limited_to_drivers_or_assistants(): void
    {
        $driver = $this->driver(['name' => 'Camilo']);
        $assistant = $this->assistant(['name' => 'Camila']);

        $names = fn (string $type) => collect($this->getJson("/admin/personnel/search?q=Cami&type={$type}")->assertOk()->json())->pluck('name')->all();

        $this->assertSame([$driver->full_name], $names('driver'));
        $this->assertSame([$assistant->full_name], $names('assistant'));
        $this->assertCount(2, collect($this->getJson('/admin/personnel/search?q=Cami')->json()));
    }

    // ---- Detalle del grupo -------------------------------------------------------------------------------------------

    public function test_the_list_offers_the_detail_button(): void
    {
        $group = $this->group();

        $row = collect($this->rows('/admin/staffgroups'))->firstWhere('name', $group->name);

        $this->assertStringContainsString('btnDetalle', $row['actions']);
        $this->assertStringContainsString('btnEditar', $row['actions']);
    }

    public function test_the_detail_shows_the_group_and_its_programmings_by_origin_and_state(): void
    {
        $group = $this->group(['name' => 'Grupo Norte']);
        $this->postJson('/admin/programmings/mass', ['start_date' => self::MONDAY, 'end_date' => self::SUNDAY, 'groups' => [$group->id]])->assertOk();
        $this->postJson('/admin/programmings', $this->planFor($group, ['start_date' => '2027-03-08', 'end_date' => '2027-03-08']))->assertOk();
        Programming::where('date', '2027-03-03')->update(['status' => Programming::RESCHEDULED]);

        $response = $this->get("/admin/staffgroups/{$group->id}")->assertOk()
            ->assertSee('Grupo Norte')
            ->assertSee($group->zone->name)
            ->assertSee('Lunes, Miércoles, Viernes')
            ->assertSee($group->driver->full_name)
            ->assertSee('Programaciones de este grupo')
            ->assertSee('Todavía no se cambió el turno, el vehículo ni el personal');

        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/<b>4<\/b><span>En total<\/span>/', $html);
        $this->assertMatchesRegularExpression('/<b>1<\/b><span>Reprogramadas<\/span>/', $html);
        $this->assertMatchesRegularExpression('/<b>3<\/b><span>Generadas de forma masiva<\/span>/', $html);
        $this->assertMatchesRegularExpression('/<b>1<\/b><span>Generadas de forma individual<\/span>/', $html);
    }

    public function test_the_detail_lists_the_changes_of_all_its_programmings(): void
    {
        $group = $this->group(['name' => 'Grupo Norte']);
        $first = $this->programming($group, '2027-03-01');
        $second = $this->programming($group, '2027-03-03');
        $other = $this->group(['name' => 'Otro grupo', 'zone_id' => $this->zone('Zona Sur')->id, 'vehicle_id' => $this->vehicle(3)->id]);
        $foreign = $this->programming($other, '2027-03-01');
        $night = $this->schedule('Noche', '20:00', '04:00');
        $vehicle = $this->vehicle(3);

        $this->putJson("/admin/programmings/{$first->id}", ['changes' => [['type' => 'schedule', 'new_id' => $night->id, 'description' => 'Habrá obras']]])->assertOk();
        $this->putJson("/admin/programmings/{$second->id}", ['changes' => [['type' => 'vehicle', 'new_id' => $vehicle->id, 'description' => 'Se malogró']]])->assertOk();
        $this->putJson("/admin/programmings/{$foreign->id}", ['changes' => [['type' => 'schedule', 'new_id' => $night->id, 'description' => 'Cambio de otro grupo']]])->assertOk();

        $this->get("/admin/staffgroups/{$group->id}")->assertOk()
            ->assertSee('Historial de cambios')
            ->assertSee('Habrá obras')
            ->assertSee('Se malogró')
            ->assertSee('Noche (20:00 - 04:00)')
            ->assertSee('Individual')
            ->assertDontSee('Cambio de otro grupo');
    }

    public function test_an_unknown_group_has_no_detail(): void
    {
        $this->get('/admin/staffgroups/999')->assertNotFound();
    }
}
