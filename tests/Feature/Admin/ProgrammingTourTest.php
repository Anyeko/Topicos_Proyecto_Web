<?php

namespace Tests\Feature\Admin;

use App\Models\ChangeReason;
use App\Models\Programming;
use App\Models\ProgrammingChange;
use App\Models\Tour;
use App\Support\ProgrammingChanger;

/**
 * Qué pasa en el panel con una programación cuyo recorrido el conductor ya inició desde la app: el conductor y su vehículo
 * están en la calle, así que no se reprograma ni se elimina, y si el panel la finaliza el recorrido se cierra con ella.
 */
class ProgrammingTourTest extends ProgrammingTestCase
{
    private const STARTED = 'El conductor ya inició el recorrido de esta programación: ya no se puede modificar.';

    /** Una programación con el recorrido ya iniciado por el conductor. */
    private function withTour(string $date = '2027-03-03', array $tour = []): Programming
    {
        $programming = $this->programming($this->group(), $date);
        Tour::create(array_merge([
            'programming_id' => $programming->id, 'driver_id' => $programming->driver_id, 'started_at' => $programming->date->copy()->setTime(6, 10),
        ], $tour));

        return $programming;
    }

    private function change(int $scheduleId): array
    {
        return ['type' => 'schedule', 'new_id' => $scheduleId, 'reason_id' => '', 'description' => 'Por una razón'];
    }

    public function test_a_programming_with_a_started_tour_cannot_be_deleted(): void
    {
        $programming = $this->withTour();

        $this->deleteJson("/admin/programmings/{$programming->id}")->assertStatus(409)
            ->assertJson(['message' => 'El conductor ya inició el recorrido de esta programación: ya no se puede eliminar.']);

        $this->assertSame(1, Programming::count());
        $this->assertSame(1, Tour::count());
    }

    public function test_a_programming_with_a_started_tour_cannot_be_modified(): void
    {
        $programming = $this->withTour();
        $night = $this->schedule('Noche', '20:00', '04:00');

        $this->get("/admin/programmings/{$programming->id}/edit")->assertStatus(409)->assertJson(['message' => self::STARTED]);

        $this->putJson("/admin/programmings/{$programming->id}", ['changes' => [$this->change($night->id)]])
            ->assertStatus(422)->assertJsonPath('plan.errors.0', self::STARTED);
        $this->postJson("/admin/programmings/validate/{$programming->id}", ['changes' => [$this->change($night->id)]])
            ->assertOk()->assertJsonPath('errors.0', self::STARTED);

        $this->assertSame(Programming::SCHEDULED, $programming->fresh()->status);
        $this->assertSame(0, ProgrammingChange::where('action', ProgrammingChange::UPDATED)->count());
    }

    public function test_a_mass_change_skips_a_programming_with_a_started_tour(): void
    {
        $programming = $this->withTour();
        $night = $this->schedule('Noche', '20:00', '04:00');

        $built = (new ProgrammingChanger)->swap($programming, 'schedule', $programming->schedule_id, $night->id, null, null);

        $this->assertSame([self::STARTED], $built['result']['errors']);
    }

    public function test_a_change_made_before_the_tour_started_can_no_longer_be_reverted(): void
    {
        $programming = $this->programming($this->group(), '2027-03-03');
        $night = $this->schedule('Noche', '20:00', '04:00');
        $reason = ChangeReason::create(['name' => 'Obras o cierre de vías', 'status' => true]);

        $this->putJson("/admin/programmings/{$programming->id}", ['changes' => [array_merge($this->change($night->id), ['reason_id' => $reason->id])]])->assertOk();
        $change = $programming->changes()->where('action', ProgrammingChange::UPDATED)->first();

        Tour::create(['programming_id' => $programming->id, 'driver_id' => $programming->driver_id, 'started_at' => now()]);

        $this->deleteJson("/admin/changes/{$change->id}")->assertStatus(409)->assertJson(['message' => self::STARTED]);
        $this->assertSame($night->id, $programming->fresh()->schedule_id, 'La programación conserva el cambio');
    }

    public function test_finishing_from_the_panel_also_closes_the_tour_in_progress(): void
    {
        $programming = $this->withTour('2026-03-02');
        $this->attend($programming);

        $this->postJson("/admin/programmings/{$programming->id}/finish")->assertOk()->assertJson(['message' => 'Programación finalizada']);

        $programming->refresh();
        $tour = $programming->tour;
        $this->assertTrue($programming->isFinished());
        $this->assertTrue($tour->isFinished());
        $this->assertSame('Recorrido cerrado desde el panel al finalizar la programación.', $tour->observation);
        $this->assertSame(0, $tour->distance_m);
        $this->assertSame(1, $programming->changes()->where('action', ProgrammingChange::FINISHED)->count());
        $this->assertSame($this->admin->id, $programming->changes()->first()->user_id);
    }

    public function test_finishing_from_the_panel_leaves_an_already_finished_tour_alone(): void
    {
        $programming = $this->withTour('2026-03-02', ['finished_at' => '2026-03-02 14:00:00', 'observation' => 'Sin incidencias.']);
        $this->attend($programming);

        $this->postJson("/admin/programmings/{$programming->id}/finish")->assertOk();

        $this->assertSame('Sin incidencias.', $programming->fresh()->tour->observation);
    }

    public function test_the_programming_detail_still_opens_with_a_tour(): void
    {
        $programming = $this->withTour();

        $this->get("/admin/programmings/{$programming->id}")->assertOk();
    }
}
