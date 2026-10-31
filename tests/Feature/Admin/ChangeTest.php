<?php

namespace Tests\Feature\Admin;

use App\Models\ChangeBatch;
use App\Models\ChangeReason;
use App\Models\Programming;
use App\Models\ProgrammingChange;
use App\Models\Vacation;
use Illuminate\Testing\TestResponse;

/** Gestión de cambios: la lista de cambios, su detalle y el cambio masivo (con su resumen y confirmación). */
class ChangeTest extends ProgrammingTestCase
{
    private ChangeReason $reason;

    protected function setUp(): void
    {
        parent::setUp();

        $this->reason = ChangeReason::create(['name' => 'Obras o cierre de vías', 'description' => 'Hay obras', 'status' => true]);
    }

    /** Un grupo con una programación el lunes, el miércoles y el viernes de la semana de prueba. */
    private function week(array $groupOverrides = []): array
    {
        $group = $this->group($groupOverrides);
        $programmings = collect([self::MONDAY, '2027-03-03', '2027-03-05'])->map(fn (string $date) => $this->programming($group, $date));

        return [$group, $programmings];
    }

    /** El cuerpo de «Nuevo cambio masivo». */
    private function mass(string $type, int $oldId, int $newId, array $overrides = []): array
    {
        return array_merge([
            'date_from' => self::MONDAY, 'date_to' => self::SUNDAY, 'type' => $type, 'old_id' => $oldId, 'new_id' => $newId,
            'reason_id' => $this->reason->id, 'description' => 'Obras en la municipalidad',
        ], $overrides);
    }

    private function preview(array $body): TestResponse
    {
        return $this->postJson('/admin/changes/validate', $body);
    }

    private function apply(array $body): TestResponse
    {
        return $this->postJson('/admin/changes', $body + ['confirmed' => 1]);
    }

    /** Un cambio individual (lo que hace «Modificar» en Programación). */
    private function change(Programming $programming, string $type, int $newId, array $extra = []): void
    {
        $this->putJson("/admin/programmings/{$programming->id}", ['changes' => [array_merge(
            ['type' => $type, 'new_id' => $newId, 'reason_id' => $this->reason->id, 'description' => ''], $extra,
        )]])->assertOk();
    }

    // ---- La pantalla ----------------------------------------------------------------------------------------------------

    public function test_the_list_page_has_the_filters_and_the_columns(): void
    {
        $this->get('/admin/changes')
            ->assertOk()
            ->assertSee('Cambios de programaciones')
            ->assertSee('Fecha de inicio')
            ->assertSee('Fecha de fin')
            ->assertSee('Tipo de cambio')
            ->assertSee('Nuevo cambio masivo')
            ->assertSee('Fecha del cambio')
            ->assertSee('Realizado por');
    }

    public function test_the_menu_groups_the_reasons_and_the_changes_under_change_management(): void
    {
        $this->get('/admin')->assertOk()->assertSee('Gestión de cambios')->assertSee(route('admin.changes.index'), false)->assertSee(route('admin.changereasons.index'), false);
    }

    public function test_the_list_shows_each_change_with_its_old_and_new_value_and_who_made_it(): void
    {
        [$group, $programmings] = $this->week();
        $night = $this->schedule('Noche', '20:00', '04:00');
        $this->change($programmings[0], 'schedule', $night->id);

        $row = $this->rows('/admin/changes')[0];

        $this->assertStringContainsString('#' . ProgrammingChange::first()->id, $row['id']);
        $this->assertStringContainsString('Turno', $row['type']);
        $this->assertStringContainsString('Mañana (04:00 - 12:00)', $row['before']);
        $this->assertStringContainsString('Noche (20:00 - 04:00)', $row['after']);
        $this->assertStringContainsString('01/03/2027', $row['programming']);
        $this->assertStringContainsString($group->zone->name, $row['programming']);
        $this->assertStringContainsString(auth()->user()->name, $row['by']);
        $this->assertStringContainsString('Individual', $row['by']);
        $this->assertStringContainsString('btnDetalle', $row['actions']);
        $this->assertStringContainsString('frmRevert', $row['actions']);
    }

    public function test_the_list_only_has_changes_not_creations_or_completions(): void
    {
        [$group, $programmings] = $this->week();
        $programmings[0]->logChange(ProgrammingChange::CREATED, [['label' => 'Zona', 'from' => null, 'to' => 'X']]);
        $programmings[0]->logChange(ProgrammingChange::FINISHED);

        $this->assertSame([], $this->rows('/admin/changes'));

        $this->change($programmings[1], 'schedule', $this->schedule('Noche', '20:00', '04:00')->id);

        $this->assertCount(1, $this->rows('/admin/changes'));
    }

    public function test_the_list_can_be_filtered_by_type_and_by_the_dates_of_the_change(): void
    {
        [$group, $programmings] = $this->week();
        $night = $this->schedule('Noche', '20:00', '04:00');
        $vehicle = $this->vehicle(3);
        $this->change($programmings[0], 'schedule', $night->id);
        $this->change($programmings[1], 'vehicle', $vehicle->id);

        ProgrammingChange::where('type', 'schedule')->update(['created_at' => '2026-01-10 09:00:00']);
        ProgrammingChange::where('type', 'vehicle')->update(['created_at' => '2026-02-20 09:00:00']);

        $this->assertCount(2, $this->rows('/admin/changes'));
        $this->assertCount(1, $this->rows('/admin/changes?type=vehicle'));
        $this->assertStringContainsString('Vehículo', $this->rows('/admin/changes?type=vehicle')[0]['type']);
        $this->assertCount(1, $this->rows('/admin/changes?from=2026-02-01'));
        $this->assertCount(1, $this->rows('/admin/changes?to=2026-01-31'));
        $this->assertCount(1, $this->rows('/admin/changes?from=2026-01-01&to=2026-01-31&type=schedule'));
        $this->assertCount(0, $this->rows('/admin/changes?from=2026-01-01&to=2026-01-31&type=vehicle'));
    }

    public function test_the_list_filters_are_validated(): void
    {
        $this->getJson('/admin/changes?type=otro', ['X-Requested-With' => 'XMLHttpRequest'])->assertStatus(422)->assertJsonValidationErrors('type');
        $this->getJson('/admin/changes?from=ayer', ['X-Requested-With' => 'XMLHttpRequest'])->assertStatus(422)->assertJsonValidationErrors('from');
    }

    public function test_the_search_looks_at_the_zone_the_person_and_the_number(): void
    {
        [, $programmings] = $this->week();
        $this->change($programmings[0], 'schedule', $this->schedule('Noche', '20:00', '04:00')->id);
        $id = ProgrammingChange::value('id');

        $this->assertCount(1, $this->rows('/admin/changes?search[value]=' . urlencode(Programming::first()->zone->name)));
        $this->assertCount(0, $this->rows('/admin/changes?search[value]=Inexistente'));
        $this->assertCount(1, $this->rows('/admin/changes?search[value]=' . urlencode(auth()->user()->name)));
        $this->assertCount(1, $this->rows('/admin/changes?search[value]=%23' . $id));
    }

    public function test_the_detail_shows_the_values_the_type_who_when_the_programming_and_the_reason(): void
    {
        [$group, $programmings] = $this->week();
        $night = $this->schedule('Noche', '20:00', '04:00');
        $this->change($programmings[0], 'schedule', $night->id, ['description' => 'Por las obras']);
        $change = ProgrammingChange::first();

        $this->get("/admin/changes/{$change->id}")
            ->assertOk()
            ->assertSee("Cambio #{$change->id}")
            ->assertSee('Valor anterior')
            ->assertSee('Mañana (04:00 - 12:00)')
            ->assertSee('Valor nuevo')
            ->assertSee('Noche (20:00 - 04:00)')
            ->assertSee(auth()->user()->name)
            ->assertSee('Individual')
            ->assertSee("#{$programmings[0]->id}")
            ->assertSee('01/03/2027')
            ->assertSee($group->zone->name)
            ->assertSee('Obras o cierre de vías')
            ->assertSee('Por las obras')
            ->assertSee('Eliminar cambio')
            ->assertDontSee('Revertir todo el cambio masivo');
    }

    public function test_the_detail_of_a_mass_change_shows_its_batch(): void
    {
        [$group, $programmings] = $this->week();
        $night = $this->schedule('Noche', '20:00', '04:00');
        $this->apply($this->mass('schedule', $group->schedule_id, $night->id))->assertOk();
        $change = ProgrammingChange::first();

        $this->get("/admin/changes/{$change->id}")
            ->assertOk()
            ->assertSee('Masivo')
            ->assertSee("Cambio masivo #{$change->change_batch_id}")
            ->assertSee('Todas las zonas')
            ->assertSee('3 programaciones modificadas')
            ->assertSee('Revertir todo el cambio masivo');
    }

    public function test_only_changes_have_a_detail(): void
    {
        [, $programmings] = $this->week();
        $event = $programmings[0]->logChange(ProgrammingChange::FINISHED);

        $this->get("/admin/changes/{$event->id}")->assertNotFound();
    }

    public function test_the_mass_form_offers_the_zones_the_four_types_and_only_active_reasons(): void
    {
        $this->zone('Zona Norte');
        ChangeReason::create(['name' => 'Motivo viejo', 'status' => false]);

        $this->get('/admin/changes/create')
            ->assertOk()
            ->assertSee('Fecha de inicio')
            ->assertSee('Fecha de fin')
            ->assertSee('Zona Norte')
            ->assertSee('value="schedule"', false)
            ->assertSee('value="driver"', false)
            ->assertSee('value="assistant"', false)
            ->assertSee('value="vehicle"', false)
            ->assertSee('Obras o cierre de vías')
            ->assertDontSee('Motivo viejo')
            ->assertSee('Descripción completa del cambio')
            ->assertSee('Revisar cambios')
            ->assertSee('Confirmo que deseo aplicar este cambio');
    }

    // ---- Revisar el cambio masivo ------------------------------------------------------------------------------------------

    public function test_the_preview_counts_the_programmings_that_would_change_without_saving_anything(): void
    {
        [$group] = $this->week();
        $night = $this->schedule('Noche', '20:00', '04:00');

        $this->preview($this->mass('schedule', $group->schedule_id, $night->id))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('total', 3)
            ->assertJsonPath('changeable', 3)
            ->assertJsonPath('blocked', 0)
            ->assertJsonPath('summary.type_label', 'Turno')
            ->assertJsonPath('summary.from', 'Mañana (04:00 - 12:00)')
            ->assertJsonPath('summary.to', 'Noche (20:00 - 04:00)')
            ->assertJsonPath('summary.reason', 'Obras o cierre de vías')
            ->assertJsonPath('summary.description', 'Obras en la municipalidad')
            ->assertJsonPath('summary.zone_names', [])
            ->assertJsonPath('items.0', 'lunes 01/03/2027 · ' . $group->zone->name . ' · turno Mañana');

        $this->assertSame(0, ProgrammingChange::count());
        $this->assertSame(0, ChangeBatch::count());
        $this->assertSame(3, Programming::where('schedule_id', $group->schedule_id)->count());
    }

    public function test_only_the_pending_programmings_of_the_range_with_that_value_are_considered(): void
    {
        [$group] = $this->week();
        $night = $this->schedule('Noche', '20:00', '04:00');
        $this->programming($group, '2027-03-08');                                          // fuera del rango
        $this->programming($group, '2027-03-02', ['status' => Programming::FINISHED]);    // finalizada
        $this->programming($group, '2027-03-04', ['schedule_id' => $night->id]);          // ya es del turno nuevo (otro valor)
        $reprogrammed = $this->programming($group, '2027-03-06', ['status' => Programming::RESCHEDULED]);

        $this->preview($this->mass('schedule', $group->schedule_id, $night->id))
            ->assertOk()
            ->assertJsonPath('total', 4)   // lunes, miércoles, viernes y la reprogramada del sábado
            ->assertJsonPath('changeable', 4);

        $this->assertNotNull($reprogrammed);
    }

    public function test_the_zones_limit_the_change(): void
    {
        [$north] = $this->week();
        $south = $this->group(['zone_id' => $this->zone('Zona Sur')->id, 'vehicle_id' => $this->vehicle(3)->id]);
        $this->programming($south, self::MONDAY);
        $night = $this->schedule('Noche', '20:00', '04:00');

        $this->preview($this->mass('schedule', $north->schedule_id, $night->id))->assertJsonPath('total', 4);
        $this->preview($this->mass('schedule', $north->schedule_id, $night->id, ['zones' => [$south->zone_id]]))
            ->assertJsonPath('total', 1)
            ->assertJsonPath('summary.zone_names', ['Zona Sur']);
    }

    public function test_programmings_that_break_the_availability_rules_are_listed_apart(): void
    {
        [$group, $programmings] = $this->week();
        $night = $this->schedule('Noche', '20:00', '04:00');
        // El lunes la zona ya tiene el turno de noche con otro grupo: ese día no se puede pasar a la noche.
        $other = $this->group(['zone_id' => $group->zone_id, 'schedule_id' => $night->id, 'vehicle_id' => $this->vehicle(3)->id]);
        $this->programming($other, self::MONDAY);

        $this->preview($this->mass('schedule', $group->schedule_id, $night->id))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('total', 3)
            ->assertJsonPath('changeable', 2)
            ->assertJsonPath('blocked', 1)
            ->assertJsonPath('blocked_items.0.label', 'lunes 01/03/2027 · ' . $group->zone->name . ' · turno Mañana')
            ->assertJsonPath('blocked_items.0.errors.0', "La zona «{$group->zone->name}» ya tiene una programación en ese turno (afecta 01/03/2027).");
    }

    public function test_with_nothing_to_change_the_preview_says_why(): void
    {
        [$group] = $this->week();
        $night = $this->schedule('Noche', '20:00', '04:00');

        $this->preview($this->mass('schedule', $night->id, $group->schedule_id))
            ->assertOk()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('errors.0', 'No hay programaciones pendientes entre el 01/03/2027 y el 07/03/2027 que sean del turno «Noche (20:00 - 04:00)». Las finalizadas no se modifican.');
    }

    public function test_the_data_is_validated(): void
    {
        [$group] = $this->week();
        $night = $this->schedule('Noche', '20:00', '04:00');
        $ok = $this->mass('schedule', $group->schedule_id, $night->id);

        $this->preview([])->assertStatus(422)->assertJsonValidationErrors(['date_from', 'date_to', 'type', 'old_id', 'new_id', 'reason_id']);
        $this->preview(array_merge($ok, ['date_from' => '', 'date_to' => '']))->assertStatus(422)->assertJsonValidationErrors(['date_from' => 'Indique la fecha de inicio.', 'date_to' => 'Indique la fecha de fin.']);
        $this->preview(array_merge($ok, ['date_to' => '2027-02-01']))->assertStatus(422)->assertJsonValidationErrors(['date_to' => 'La fecha de fin no puede ser anterior a la de inicio.']);
        $this->preview(array_merge($ok, ['date_to' => '2028-12-31']))->assertStatus(422)->assertJsonValidationErrors(['date_to' => 'El rango no puede pasar de 366 días.']);
        $this->preview(array_merge($ok, ['type' => 'zona']))->assertStatus(422)->assertJsonValidationErrors(['type' => 'Elija el tipo de cambio.']);
        $this->preview(array_merge($ok, ['old_id' => '']))->assertStatus(422)->assertJsonValidationErrors(['old_id' => 'Elija lo que se va a reemplazar.']);
        $this->preview(array_merge($ok, ['new_id' => $group->schedule_id]))->assertStatus(422)->assertJsonValidationErrors(['new_id' => 'El nuevo valor debe ser distinto del que se reemplaza.']);
        $this->preview(array_merge($ok, ['reason_id' => '']))->assertStatus(422)->assertJsonValidationErrors(['reason_id' => 'Elija un motivo predefinido.']);
        $this->preview(array_merge($ok, ['description' => str_repeat('a', 501)]))->assertStatus(422)->assertJsonValidationErrors(['description' => 'El detalle del motivo no puede pasar de 500 caracteres.']);
        $this->preview(array_merge($ok, ['zones' => [9999]]))->assertStatus(422)->assertJsonValidationErrors('zones.0');
    }

    public function test_an_inactive_or_unknown_reason_is_not_accepted(): void
    {
        [$group] = $this->week();
        $night = $this->schedule('Noche', '20:00', '04:00');
        $inactive = ChangeReason::create(['name' => 'Apagado', 'status' => false]);

        $this->preview($this->mass('schedule', $group->schedule_id, $night->id, ['reason_id' => $inactive->id]))->assertStatus(422)->assertJsonValidationErrors(['reason_id' => 'El motivo elegido no existe o está inactivo.']);
        $this->preview($this->mass('schedule', $group->schedule_id, $night->id, ['reason_id' => 9999]))->assertStatus(422)->assertJsonValidationErrors(['reason_id' => 'El motivo elegido no existe o está inactivo.']);
    }

    public function test_the_new_person_must_be_active_and_of_the_right_kind_of_staff(): void
    {
        [$group] = $this->week();
        $assistant = $this->assistant(['name' => 'Ayudante']);
        $inactive = $this->driver(['name' => 'Inactivo', 'status' => false]);

        $this->preview($this->mass('driver', $group->driver_id, $assistant->id))->assertStatus(422)->assertJsonValidationErrors(['new_id' => 'Elija el nuevo valor.']);
        $this->preview($this->mass('driver', $group->driver_id, $inactive->id))->assertStatus(422)->assertJsonValidationErrors(['new_id' => 'Elija el nuevo valor.']);
        $this->preview($this->mass('driver', $assistant->id, $this->driver()->id))->assertStatus(422)->assertJsonValidationErrors(['old_id' => 'Elija lo que se va a reemplazar.']);
    }

    // ---- Aplicar el cambio masivo ------------------------------------------------------------------------------------------

    public function test_the_change_needs_to_be_confirmed(): void
    {
        [$group] = $this->week();
        $night = $this->schedule('Noche', '20:00', '04:00');

        $this->postJson('/admin/changes', $this->mass('schedule', $group->schedule_id, $night->id))
            ->assertStatus(422)
            ->assertJsonValidationErrors('confirmed');

        $this->assertSame(3, Programming::where('schedule_id', $group->schedule_id)->count());
        $this->assertSame(0, ChangeBatch::count());
    }

    public function test_a_shift_change_reprograms_every_programming_of_the_range_and_logs_each_one(): void
    {
        [$group, $programmings] = $this->week();
        $night = $this->schedule('Noche', '20:00', '04:00');
        $outside = $this->programming($group, '2027-03-08');

        $this->apply($this->mass('schedule', $group->schedule_id, $night->id))
            ->assertOk()
            ->assertJson(['message' => 'Cambio masivo aplicado: se modificaron 3 programaciones', 'blocked' => []]);

        foreach ($programmings as $programming) {
            $programming->refresh();
            $this->assertSame($night->id, $programming->schedule_id);
            $this->assertSame(Programming::RESCHEDULED, $programming->status);

            $event = $programming->changes()->first();
            $this->assertSame(ProgrammingChange::UPDATED, $event->action);
            $this->assertSame(ProgrammingChange::MASS, $event->origin);
            $this->assertSame('schedule', $event->type);
            $this->assertSame(auth()->id(), $event->user_id);
            $this->assertSame(['Mañana (04:00 - 12:00)', 'Noche (20:00 - 04:00)'], [$event->item['from'], $event->item['to']]);
            $this->assertSame([$group->schedule_id, $night->id], [$event->item['from_id'], $event->item['to_id']]);
            $this->assertSame(['Obras o cierre de vías', 'Obras en la municipalidad'], [$event->item['reason'], $event->item['description']]);
        }

        $this->assertSame($group->schedule_id, $outside->fresh()->schedule_id, 'Fuera del rango no se toca');
        $this->assertSame(Programming::SCHEDULED, $outside->fresh()->status);

        $batch = ChangeBatch::sole();
        $this->assertSame(['schedule', 3, 0, 'Obras o cierre de vías'], [$batch->type, $batch->affected, $batch->skipped, $batch->reason]);
        $this->assertSame([self::MONDAY, self::SUNDAY], [$batch->date_from->toDateString(), $batch->date_to->toDateString()]);
        $this->assertNull($batch->zones);
        $this->assertSame(3, $batch->changes()->count());
        $this->assertSame(auth()->id(), $batch->user_id);
    }

    public function test_a_vehicle_change(): void
    {
        [$group, $programmings] = $this->week();
        $new = $this->vehicle(3);

        $this->apply($this->mass('vehicle', $group->vehicle_id, $new->id))->assertOk()->assertJsonPath('message', 'Cambio masivo aplicado: se modificaron 3 programaciones');

        $this->assertSame([$new->id], $programmings->map(fn (Programming $p) => $p->fresh()->vehicle_id)->unique()->values()->all());
        $event = $programmings[0]->changes()->first();
        $this->assertSame('vehicle', $event->type);
        $this->assertSame([$group->vehicle_id, $new->id], [$event->item['from_id'], $event->item['to_id']]);
    }

    public function test_a_driver_change(): void
    {
        [$group, $programmings] = $this->week();
        $new = $this->driver(['name' => 'Nuevo']);

        $this->apply($this->mass('driver', $group->driver_id, $new->id))->assertOk();

        $this->assertSame([$new->id], $programmings->map(fn (Programming $p) => $p->fresh()->driver_id)->unique()->values()->all());
        $event = $programmings[0]->changes()->first();
        $this->assertSame('driver', $event->type);
        $this->assertSame([$group->driver->full_name, $new->full_name], [$event->item['from'], $event->item['to']]);
    }

    public function test_an_assistant_change_keeps_the_place_of_the_assistant(): void
    {
        $group = $this->group();
        $second = $this->assistant(['name' => 'Segundo']);
        $group->syncAssistants([$group->assistants->first()->id, $second->id]);
        $group = $group->fresh();
        $vehicle = $this->vehicle(4);
        $programmings = collect([self::MONDAY, '2027-03-03'])->map(fn (string $date) => $this->programming($group, $date, ['vehicle_id' => $vehicle->id]));
        $new = $this->assistant(['name' => 'Nuevo']);
        $first = $group->assistants->first();

        $this->apply($this->mass('assistant', $first->id, $new->id))->assertOk()->assertJsonPath('message', 'Cambio masivo aplicado: se modificaron 2 programaciones');

        foreach ($programmings as $programming) {
            $this->assertSame([$new->id, $second->id], $programming->fresh()->assistants->pluck('id')->all());
        }
        $this->assertSame('assistant', $programmings[0]->changes()->first()->type);
    }

    public function test_only_the_programmings_of_the_chosen_zones_change(): void
    {
        [$north] = $this->week();
        $south = $this->group(['zone_id' => $this->zone('Zona Sur')->id, 'vehicle_id' => $this->vehicle(3)->id]);
        $southProgramming = $this->programming($south, self::MONDAY);
        $night = $this->schedule('Noche', '20:00', '04:00');

        $this->apply($this->mass('schedule', $north->schedule_id, $night->id, ['zones' => [$south->zone_id]]))->assertOk()->assertJsonPath('message', 'Cambio masivo aplicado: se modificaron 1 programación');

        $this->assertSame($night->id, $southProgramming->fresh()->schedule_id);
        $this->assertSame(0, Programming::where('zone_id', $north->zone_id)->where('schedule_id', $night->id)->count());
        $this->assertSame(['Zona Sur'], ChangeBatch::sole()->zones);
    }

    public function test_programmings_that_cannot_change_are_skipped_and_reported(): void
    {
        [$group, $programmings] = $this->week();
        $night = $this->schedule('Noche', '20:00', '04:00');
        $other = $this->group(['zone_id' => $group->zone_id, 'schedule_id' => $night->id, 'vehicle_id' => $this->vehicle(3)->id]);
        $this->programming($other, self::MONDAY);

        $response = $this->apply($this->mass('schedule', $group->schedule_id, $night->id))
            ->assertOk()
            ->assertJsonPath('message', 'Cambio masivo aplicado: se modificaron 2 programaciones. No se pudieron modificar 1')
            ->assertJsonPath('blocked.0.label', 'lunes 01/03/2027 · ' . $group->zone->name . ' · turno Mañana');

        $this->assertSame($group->schedule_id, $programmings[0]->fresh()->schedule_id, 'La que no cumple las reglas queda como estaba');
        $this->assertSame(0, $programmings[0]->changes()->count());
        $this->assertSame($night->id, $programmings[1]->fresh()->schedule_id);
        $this->assertSame([2, 1], [ChangeBatch::sole()->affected, ChangeBatch::sole()->skipped]);
        $this->assertNotEmpty($response->json('blocked.0.errors'));
    }

    public function test_when_nothing_can_change_nothing_is_saved(): void
    {
        [$group] = $this->week();
        $new = $this->driver(['name' => 'De vacaciones']);
        Vacation::create(['user_id' => $new->id, 'start_date' => self::MONDAY, 'end_date' => self::SUNDAY, 'days' => 7, 'status' => Vacation::APPROVED]);

        $this->apply($this->mass('driver', $group->driver_id, $new->id))
            ->assertStatus(422)
            ->assertJsonPath('message', 'No se pudo modificar ninguna programación: ya no cumplen las reglas de disponibilidad.');

        $this->assertSame(0, ChangeBatch::count());
        $this->assertSame(0, ProgrammingChange::count());
        $this->assertSame(3, Programming::where('driver_id', $group->driver_id)->count());
    }

    public function test_the_mass_change_follows_the_same_availability_rules_as_the_individual_one(): void
    {
        [$group, $programmings] = $this->week();
        $noContract = $this->driver(['name' => 'SinContrato'], withContract: false);

        $individual = $this->postJson("/admin/programmings/validate/{$programmings[0]->id}", ['changes' => [
            ['type' => 'staff', 'old_id' => $group->driver_id, 'new_id' => $noContract->id, 'reason_id' => '', 'description' => ''],
        ]])->assertOk();

        $mass = $this->preview($this->mass('driver', $group->driver_id, $noContract->id))->assertOk();

        $this->assertFalse($individual->json('ok'));
        $this->assertSame(0, $mass->json('changeable'));
        $this->assertSame($individual->json('errors'), $mass->json('blocked_items.0.errors'), 'Mismo resultado que la modificación de un solo día');
    }

    public function test_a_programming_a_mass_change_does_not_touch_stays_in_its_state(): void
    {
        [$group, $programmings] = $this->week();
        $night = $this->schedule('Noche', '20:00', '04:00');
        $finished = $this->programming($group, '2027-03-02', ['status' => Programming::FINISHED]);

        $this->apply($this->mass('schedule', $group->schedule_id, $night->id))->assertOk();

        $this->assertSame($group->schedule_id, $finished->fresh()->schedule_id);
        $this->assertSame(Programming::FINISHED, $finished->fresh()->status);
        $this->assertSame(0, $finished->changes()->count());
    }

    public function test_the_group_detail_counts_the_mass_changes_as_mass(): void
    {
        [$group, $programmings] = $this->week();
        $night = $this->schedule('Noche', '20:00', '04:00');
        $this->apply($this->mass('schedule', $group->schedule_id, $night->id))->assertOk();

        $this->get("/admin/staffgroups/{$group->id}")->assertOk()->assertSee('Masiva')->assertSee('Obras o cierre de vías');
    }
}
