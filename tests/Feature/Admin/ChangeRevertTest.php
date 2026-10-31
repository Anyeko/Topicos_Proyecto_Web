<?php

namespace Tests\Feature\Admin;

use App\Models\ChangeBatch;
use App\Models\ChangeReason;
use App\Models\Programming;
use App\Models\ProgrammingChange;
use App\Models\Vacation;

/** Eliminar un cambio: la programación vuelve a su valor anterior (solo si todavía se puede) y queda constancia. */
class ChangeRevertTest extends ProgrammingTestCase
{
    private ChangeReason $reason;

    protected function setUp(): void
    {
        parent::setUp();

        $this->reason = ChangeReason::create(['name' => 'Obras o cierre de vías', 'status' => true]);
    }

    private function week(): array
    {
        $group = $this->group();
        $programmings = collect([self::MONDAY, '2027-03-03', '2027-03-05'])->map(fn (string $date) => $this->programming($group, $date));

        return [$group, $programmings];
    }

    /** Un cambio individual (lo que hace «Modificar» en Programación); devuelve el registro del cambio. */
    private function change(Programming $programming, string $type, int $newId, array $extra = []): ProgrammingChange
    {
        $this->putJson("/admin/programmings/{$programming->id}", ['changes' => [array_merge(
            ['type' => $type, 'new_id' => $newId, 'reason_id' => $this->reason->id, 'description' => ''], $extra,
        )]])->assertOk();

        return $programming->changes()->where('action', ProgrammingChange::UPDATED)->first();
    }

    private function massChange(string $type, int $oldId, int $newId): void
    {
        $this->postJson('/admin/changes', [
            'date_from' => self::MONDAY, 'date_to' => self::SUNDAY, 'type' => $type, 'old_id' => $oldId, 'new_id' => $newId,
            'reason_id' => $this->reason->id, 'confirmed' => 1,
        ])->assertOk();
    }

    private function revert(ProgrammingChange $change): \Illuminate\Testing\TestResponse
    {
        return $this->deleteJson("/admin/changes/{$change->id}");
    }

    // ---- Un cambio ------------------------------------------------------------------------------------------------------

    public function test_deleting_a_shift_change_returns_the_programming_to_its_previous_shift(): void
    {
        [$group, $programmings] = $this->week();
        $night = $this->schedule('Noche', '20:00', '04:00');
        $change = $this->change($programmings[0], 'schedule', $night->id);

        $this->revert($change)->assertOk()->assertJson(['message' => 'Cambio eliminado: la programación volvió a su valor anterior']);

        $programming = $programmings[0]->fresh();
        $this->assertSame($group->schedule_id, $programming->schedule_id);
        $this->assertSame(Programming::SCHEDULED, $programming->status, 'Sin más cambios vuelve a «programado»');
        $this->assertNull(ProgrammingChange::find($change->id), 'El cambio desaparece de la lista');
        $this->assertCount(0, $this->rows('/admin/changes'));
    }

    public function test_the_programming_keeps_a_record_that_the_change_was_undone(): void
    {
        [$group, $programmings] = $this->week();
        $night = $this->schedule('Noche', '20:00', '04:00');
        $change = $this->change($programmings[0], 'schedule', $night->id);

        $this->revert($change)->assertOk();

        $event = $programmings[0]->changes()->first();
        $this->assertSame(ProgrammingChange::REVERTED, $event->action);
        $this->assertSame('schedule', $event->type);
        $this->assertSame(['Noche (20:00 - 04:00)', 'Mañana (04:00 - 12:00)'], [$event->item['from'], $event->item['to']]);
        $this->assertSame("Se eliminó el cambio #{$change->id} (Obras o cierre de vías)", $event->item['description']);
        $this->assertSame(auth()->id(), $event->user_id);

        $this->get("/admin/programmings/{$programmings[0]->id}")->assertOk()->assertSee('Cambio revertido')->assertSee('Mañana (04:00 - 12:00)');
        $this->assertCount(0, $this->rows('/admin/changes'), 'El movimiento de reversión no es un cambio de la lista');
    }

    public function test_a_vehicle_change_is_undone(): void
    {
        [$group, $programmings] = $this->week();
        $change = $this->change($programmings[0], 'vehicle', $this->vehicle(3)->id);

        $this->revert($change)->assertOk();

        $this->assertSame($group->vehicle_id, $programmings[0]->fresh()->vehicle_id);
    }

    public function test_a_driver_change_is_undone(): void
    {
        [$group, $programmings] = $this->week();
        $new = $this->driver(['name' => 'Nuevo']);
        $change = $this->change($programmings[0], 'staff', $new->id, ['old_id' => $group->driver_id]);

        $this->assertSame($new->id, $programmings[0]->fresh()->driver_id);
        $this->revert($change)->assertOk();

        $this->assertSame($group->driver_id, $programmings[0]->fresh()->driver_id);
    }

    public function test_an_assistant_change_is_undone_in_the_same_place(): void
    {
        $group = $this->group();
        $second = $this->assistant(['name' => 'Segundo']);
        $group->syncAssistants([$group->assistants->first()->id, $second->id]);
        $group = $group->fresh();
        $programming = $this->programming($group, self::MONDAY, ['vehicle_id' => $this->vehicle(4)->id]);
        $first = $group->assistants->first();
        $new = $this->assistant(['name' => 'Nuevo']);

        $change = $this->change($programming, 'staff', $new->id, ['old_id' => $first->id]);
        $this->assertSame([$new->id, $second->id], $programming->fresh()->assistants->pluck('id')->all());

        $this->revert($change)->assertOk();

        $this->assertSame([$first->id, $second->id], $programming->fresh()->assistants->pluck('id')->all());
    }

    public function test_it_stays_rescheduled_while_other_changes_remain(): void
    {
        [$group, $programmings] = $this->week();
        $night = $this->schedule('Noche', '20:00', '04:00');
        $vehicleChange = $this->change($programmings[0], 'vehicle', $this->vehicle(3)->id);
        $scheduleChange = $this->change($programmings[0], 'schedule', $night->id);

        $this->revert($scheduleChange)->assertOk();
        $this->assertSame(Programming::RESCHEDULED, $programmings[0]->fresh()->status);

        $this->revert($vehicleChange)->assertOk();
        $this->assertSame(Programming::SCHEDULED, $programmings[0]->fresh()->status);
    }

    // ---- Cuándo no se puede ------------------------------------------------------------------------------------------------

    public function test_a_change_cannot_be_undone_if_the_value_was_changed_again_afterwards(): void
    {
        [$group, $programmings] = $this->week();
        $night = $this->schedule('Noche', '20:00', '04:00');
        $late = $this->schedule('Tarde', '14:00', '18:00');
        $first = $this->change($programmings[0], 'schedule', $night->id);
        $second = $this->change($programmings[0], 'schedule', $late->id);

        $this->revert($first)
            ->assertStatus(409)
            ->assertJsonPath('message', 'La programación ya no tiene el turno que puso este cambio (ahora es Tarde (14:00 - 18:00)). Revierta primero los cambios más recientes de esa programación.');

        $this->assertNotNull(ProgrammingChange::find($first->id));
        $this->assertSame($late->id, $programmings[0]->fresh()->schedule_id);

        // Al revés sí: primero el más reciente y después el anterior.
        $this->revert($second)->assertOk();
        $this->assertSame($night->id, $programmings[0]->fresh()->schedule_id);
        $this->revert($first)->assertOk();
        $this->assertSame($group->schedule_id, $programmings[0]->fresh()->schedule_id);
    }

    public function test_a_finished_programming_cannot_be_reverted(): void
    {
        [, $programmings] = $this->week();
        $change = $this->change($programmings[0], 'schedule', $this->schedule('Noche', '20:00', '04:00')->id);
        $programmings[0]->update(['status' => Programming::FINISHED]);

        $this->revert($change)->assertStatus(409)->assertJsonPath('message', 'La programación ya está finalizada: sus cambios ya no se pueden revertir.');

        $this->assertNotNull(ProgrammingChange::find($change->id));
    }

    public function test_a_change_that_cannot_return_to_the_previous_value_is_not_undone(): void
    {
        [$group, $programmings] = $this->week();
        $new = $this->driver(['name' => 'Nuevo']);
        $change = $this->change($programmings[0], 'staff', $new->id, ['old_id' => $group->driver_id]);
        // El conductor anterior se va de vacaciones ese día: volver a él ya no es válido.
        Vacation::create(['user_id' => $group->driver_id, 'start_date' => self::MONDAY, 'end_date' => self::MONDAY, 'days' => 1, 'status' => Vacation::APPROVED]);

        $response = $this->revert($change)->assertStatus(409);

        $this->assertStringContainsString('No se puede volver al valor anterior:', $response->json('message'));
        $this->assertStringContainsString('Tiene vacaciones aprobadas (afecta 01/03/2027)', $response->json('message'));
        $this->assertSame($new->id, $programmings[0]->fresh()->driver_id);
        $this->assertNotNull(ProgrammingChange::find($change->id));
    }

    public function test_the_previous_vehicle_must_still_be_free(): void
    {
        [$group, $programmings] = $this->week();
        $change = $this->change($programmings[0], 'vehicle', $this->vehicle(3)->id);
        // Otra zona pasa a usar el vehículo anterior en el mismo turno y día.
        $other = $this->group(['zone_id' => $this->zone('Zona Sur')->id, 'vehicle_id' => $group->vehicle_id]);
        $this->programming($other, self::MONDAY);

        $response = $this->revert($change)->assertStatus(409);

        $this->assertStringContainsString("ya está asignado a la zona «Zona Sur» en ese turno", $response->json('message'));
        $this->assertNotNull(ProgrammingChange::find($change->id));
    }

    public function test_a_change_recorded_before_reverting_existed_cannot_be_undone(): void
    {
        [, $programmings] = $this->week();
        $legacy = $programmings[0]->logChange(ProgrammingChange::UPDATED, [['type' => 'schedule', 'label' => 'Turno', 'from' => 'Mañana', 'to' => 'Noche']]);

        $this->get("/admin/changes/{$legacy->id}")->assertOk()->assertSee('antes de que se pudieran revertir')->assertDontSee('Eliminar cambio');
        $this->revert($legacy)->assertStatus(409)->assertSee('antes de que se pudieran revertir');
    }

    public function test_only_changes_can_be_deleted(): void
    {
        [, $programmings] = $this->week();
        $event = $programmings[0]->logChange(ProgrammingChange::CREATED);

        $this->revert($event)->assertNotFound();
        $this->assertNotNull(ProgrammingChange::find($event->id));
    }

    // ---- Un cambio masivo ----------------------------------------------------------------------------------------------------

    public function test_the_whole_mass_change_can_be_reverted(): void
    {
        [$group, $programmings] = $this->week();
        $night = $this->schedule('Noche', '20:00', '04:00');
        $this->massChange('schedule', $group->schedule_id, $night->id);
        $batch = ChangeBatch::sole();

        $this->deleteJson("/admin/changes/batch/{$batch->id}")
            ->assertOk()
            ->assertJson(['message' => 'Se revirtieron 3 cambios del cambio masivo', 'failed' => []]);

        foreach ($programmings as $programming) {
            $this->assertSame($group->schedule_id, $programming->fresh()->schedule_id);
            $this->assertSame(Programming::SCHEDULED, $programming->fresh()->status);
        }
        $this->assertSame(0, ChangeBatch::count());
        $this->assertSame(0, ProgrammingChange::where('action', ProgrammingChange::UPDATED)->count());
        $this->assertSame(3, ProgrammingChange::where('action', ProgrammingChange::REVERTED)->count());
    }

    public function test_the_changes_that_cannot_be_reverted_are_reported_and_the_rest_are_undone(): void
    {
        [$group, $programmings] = $this->week();
        $night = $this->schedule('Noche', '20:00', '04:00');
        $this->massChange('schedule', $group->schedule_id, $night->id);
        $programmings[1]->update(['status' => Programming::FINISHED]);
        $batch = ChangeBatch::sole();

        $this->deleteJson("/admin/changes/batch/{$batch->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Se revirtieron 2 cambios del cambio masivo. No se pudieron revertir 1')
            ->assertJsonPath('failed.0.label', 'miércoles 03/03/2027 · ' . $group->zone->name . ' · turno Noche');

        $this->assertSame($group->schedule_id, $programmings[0]->fresh()->schedule_id);
        $this->assertSame($night->id, $programmings[1]->fresh()->schedule_id);
        $this->assertSame($group->schedule_id, $programmings[2]->fresh()->schedule_id);
        $this->assertSame(1, ChangeBatch::count(), 'El lote sigue mientras le quede un cambio');
        $this->assertSame(1, $batch->changes()->count());
    }

    public function test_when_nothing_in_the_batch_can_be_reverted_it_says_so(): void
    {
        [$group, $programmings] = $this->week();
        $night = $this->schedule('Noche', '20:00', '04:00');
        $this->massChange('schedule', $group->schedule_id, $night->id);
        $programmings->each->update(['status' => Programming::FINISHED]);

        $this->deleteJson('/admin/changes/batch/' . ChangeBatch::sole()->id)
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se pudo revertir ninguno de los cambios del lote.')
            ->assertJsonCount(3, 'failed');

        $this->assertSame(3, ProgrammingChange::where('action', ProgrammingChange::UPDATED)->count());
    }

    public function test_deleting_the_last_change_of_a_batch_removes_the_batch(): void
    {
        [$group] = $this->week();
        $night = $this->schedule('Noche', '20:00', '04:00');
        $this->massChange('schedule', $group->schedule_id, $night->id);

        foreach (ProgrammingChange::where('action', ProgrammingChange::UPDATED)->get() as $change) {
            $this->assertSame(1, ChangeBatch::count());
            $this->revert($change)->assertOk();
        }

        $this->assertSame(0, ChangeBatch::count());
    }

    public function test_an_unknown_batch_is_not_found(): void
    {
        $this->deleteJson('/admin/changes/batch/999')->assertNotFound();
    }
}
