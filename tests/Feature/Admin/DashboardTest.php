<?php

namespace Tests\Feature\Admin;

use App\Models\Attendance;
use App\Models\ChangeReason;
use App\Models\Programming;
use App\Models\ProgrammingChange;
use App\Models\Vacation;
use Illuminate\Support\Carbon;

/** Dashboard: el monitoreo de un día (quién asistió, qué programaciones están completas) y el reemplazo del personal que faltó. */
class DashboardTest extends ProgrammingTestCase
{
    /** Un lunes pasado: la programación ya es «de hoy o anterior», así que hay asistencias que mirar. */
    private const DAY = '2026-03-02';

    /** Un lunes que todavía no llega. */
    private const FUTURE = '2030-03-04';

    private function board(string $date = self::DAY, string $query = ''): \Illuminate\Testing\TestResponse
    {
        return $this->getJson("/admin/dashboard/data?date={$date}{$query}")->assertOk();
    }

    /** Un grupo con su programación del día en la que el conductor faltó y el ayudante asistió. */
    private function driverAbsent(string $date = self::DAY): array
    {
        $group = $this->group();
        $programming = $this->programming($group, $date);
        $this->attend($programming, $group->assistants->first());

        return [$group, $programming];
    }

    private function reason(string $name = 'Inasistencia del personal'): ChangeReason
    {
        return ChangeReason::create(['name' => $name, 'description' => 'La persona no asistió', 'status' => true]);
    }

    /** El cuerpo de «Registrar reemplazos» para un solo reemplazo. */
    private function replacement(int $oldId, int $newId, array $overrides = []): array
    {
        return ['replacements' => [array_merge(['old_id' => $oldId, 'new_id' => $newId, 'reason_id' => '', 'description' => 'No asistió'], $overrides)]];
    }

    // ---- La pantalla --------------------------------------------------------------------------------------------------

    public function test_the_dashboard_page_has_the_day_the_shift_and_the_state_filters(): void
    {
        $this->schedule('Mañana');
        $this->schedule('Tarde', '14:00', '18:00');

        $this->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('Dashboard')
            ->assertSee('id="dbDate"', false)
            ->assertSee('Mañana')
            ->assertSee('Tarde')
            ->assertSee('Incompletas')
            ->assertSee('Completas')
            ->assertSee(route('admin.programmings.index'), false);
    }

    public function test_the_dashboard_requires_an_administrator_session(): void
    {
        auth()->logout();

        $this->get('/admin/dashboard')->assertRedirect();
        $this->getJson('/admin/dashboard/data')->assertUnauthorized();
    }

    public function test_the_menu_and_the_home_page_link_to_the_dashboard(): void
    {
        $this->get('/admin')->assertOk()->assertSee(route('admin.dashboard'), false)->assertSee('Dashboard');
    }

    // ---- El tablero del día ---------------------------------------------------------------------------------------------

    public function test_a_day_without_programmings_is_empty(): void
    {
        $this->board()->assertJsonPath('totals.programmings', 0)->assertJsonPath('items', []);
    }

    public function test_a_programming_is_complete_when_everyone_in_the_crew_attended(): void
    {
        $programming = $this->programming($this->group(), self::DAY);
        $this->attend($programming);

        $this->board()
            ->assertJsonPath('totals', ['programmings' => 1, 'complete' => 1, 'incomplete' => 0, 'pending' => 0, 'missing' => 0])
            ->assertJsonPath('items.0.state', 'complete')
            ->assertJsonPath('items.0.present', 2)
            ->assertJsonPath('items.0.total', 2)
            ->assertJsonPath('items.0.missing', 0);
    }

    public function test_a_programming_is_incomplete_when_someone_did_not_attend(): void
    {
        [$group, $programming] = $this->driverAbsent();

        $this->board()
            ->assertJsonPath('totals', ['programmings' => 1, 'complete' => 0, 'incomplete' => 1, 'pending' => 0, 'missing' => 1])
            ->assertJsonPath('items.0.state', 'incomplete')
            ->assertJsonPath('items.0.present', 1)
            ->assertJsonPath('items.0.missing', 1)
            ->assertJsonPath('items.0.zone', $group->zone->name)
            ->assertJsonPath('items.0.group', $group->name)
            ->assertJsonPath('items.0.vehicle.plate', $group->vehicle->plate)
            ->assertJsonPath('items.0.crew.0.role', 'driver')
            ->assertJsonPath('items.0.crew.0.present', false)
            ->assertJsonPath('items.0.crew.1.role', 'assistant')
            ->assertJsonPath('items.0.crew.1.present', true);
    }

    public function test_when_nobody_attended_the_whole_crew_is_missing(): void
    {
        $this->programming($this->group(), self::DAY);

        $this->board()->assertJsonPath('totals.missing', 2)->assertJsonPath('items.0.state', 'incomplete')->assertJsonPath('items.0.present', 0);
    }

    public function test_absent_marks_and_other_days_do_not_count_as_attendance(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, self::DAY);
        Attendance::create(['user_id' => $group->driver_id, 'marked_at' => self::DAY . ' 05:00:00', 'type' => Attendance::IN, 'status' => Attendance::ABSENT]);
        Attendance::create(['user_id' => $group->assistants->first()->id, 'marked_at' => '2026-03-03 05:00:00', 'type' => Attendance::IN, 'status' => Attendance::PRESENT]);

        $this->board()->assertJsonPath('items.0.state', 'incomplete')->assertJsonPath('items.0.present', 0);
    }

    public function test_a_finished_programming_counts_as_complete(): void
    {
        $programming = $this->programming($this->group(), self::DAY, ['status' => Programming::FINISHED]);

        $this->board()
            ->assertJsonPath('totals.complete', 1)
            ->assertJsonPath('totals.missing', 0)
            ->assertJsonPath('items.0.state', 'finished')
            ->assertJsonPath('items.0.present', 2);
    }

    public function test_a_future_day_has_no_attendance_yet_so_nothing_is_incomplete(): void
    {
        $this->programming($this->group(), self::FUTURE);

        $this->board(self::FUTURE)
            ->assertJsonPath('is_future', true)
            ->assertJsonPath('totals', ['programmings' => 1, 'complete' => 0, 'incomplete' => 0, 'pending' => 1, 'missing' => 0])
            ->assertJsonPath('items.0.state', 'pending')
            ->assertJsonPath('items.0.crew.0.present', null);
    }

    public function test_only_the_programmings_of_that_day_are_shown(): void
    {
        $group = $this->group();
        $this->programming($group, self::DAY);
        $this->programming($group, '2026-03-04');

        $this->board('2026-03-04')->assertJsonPath('totals.programmings', 1)->assertJsonPath('items.0.id', Programming::whereDate('date', '2026-03-04')->value('id'));
    }

    public function test_the_day_defaults_to_today(): void
    {
        $this->programming($this->group(), now()->toDateString());

        $this->getJson('/admin/dashboard/data')->assertOk()->assertJsonPath('is_today', true)->assertJsonPath('date', now()->toDateString())->assertJsonPath('totals.programmings', 1);
    }

    public function test_the_day_must_be_a_valid_date(): void
    {
        $this->getJson('/admin/dashboard/data?date=ayer')->assertStatus(422)->assertJsonValidationErrors('date');
    }

    public function test_the_board_can_be_filtered_by_shift_and_is_ordered_by_shift_time(): void
    {
        $morning = $this->schedule('Mañana');
        $afternoon = $this->schedule('Tarde', '14:00', '18:00');
        $north = $this->group(['name' => 'Grupo Norte', 'schedule_id' => $afternoon->id]);
        $south = $this->group(['name' => 'Grupo Sur', 'schedule_id' => $morning->id, 'zone_id' => $this->zone('Zona Sur')->id, 'vehicle_id' => $this->vehicle(3)->id]);
        $this->programming($north, self::DAY);
        $this->programming($south, self::DAY);

        $this->board()->assertJsonPath('totals.programmings', 2)
            ->assertJsonPath('items.0.schedule.name', 'Mañana')
            ->assertJsonPath('items.1.schedule.name', 'Tarde')
            ->assertJsonPath('items.1.schedule.start', '14:00');

        $this->board(self::DAY, "&schedule={$afternoon->id}")->assertJsonPath('totals.programmings', 1)->assertJsonPath('items.0.group', 'Grupo Norte');
    }

    public function test_today_shows_how_each_shift_is_going(): void
    {
        $this->travelTo(Carbon::parse(self::DAY . ' 10:00:00'));
        $morning = $this->schedule('Mañana');
        $afternoon = $this->schedule('Tarde', '14:00', '18:00');
        $early = $this->schedule('Madrugada', '00:00', '04:00');
        $north = $this->group(['schedule_id' => $morning->id]);
        $south = $this->group(['zone_id' => $this->zone('Zona Sur')->id, 'vehicle_id' => $this->vehicle(3)->id, 'schedule_id' => $afternoon->id]);
        $west = $this->group(['zone_id' => $this->zone('Zona Oeste')->id, 'vehicle_id' => $this->vehicle(3)->id, 'schedule_id' => $early->id]);

        foreach ([$north, $south, $west] as $group) {
            $this->programming($group, self::DAY);
        }

        $board = $this->board()->json('items');
        $byShift = collect($board)->mapWithKeys(fn (array $item) => [$item['schedule']['name'] => $item['schedule']['timing']]);

        $this->assertSame(['key' => 'over', 'text' => 'Terminó'], $byShift['Madrugada']);
        $this->assertSame(['key' => 'running', 'text' => 'En curso'], $byShift['Mañana']);
        $this->assertSame(['key' => 'upcoming', 'text' => 'Empieza a las 14:00'], $byShift['Tarde']);
    }

    public function test_other_days_do_not_show_the_shift_timing(): void
    {
        $this->programming($this->group(), self::FUTURE);

        $this->board(self::FUTURE)->assertJsonPath('items.0.schedule.timing', null);
    }

    // ---- Detalle y candidatos ----------------------------------------------------------------------------------------------

    public function test_the_detail_shows_who_attended_and_who_did_not(): void
    {
        [$group, $programming] = $this->driverAbsent();

        $this->get("/admin/dashboard/{$programming->id}")
            ->assertOk()
            ->assertSee($group->zone->name)
            ->assertSee($group->driver->full_name)
            ->assertSee('Sin asistencia')
            ->assertSee($group->assistants->first()->full_name)
            ->assertSee('Asistió a las 05:00')
            ->assertSee('Reemplazar al personal que no asistió')
            ->assertSee('Cambiar turno, vehículo o personal');
    }

    public function test_a_complete_programming_has_nobody_to_replace(): void
    {
        $programming = $this->programming($this->group(), self::DAY);
        $this->attend($programming);

        $this->get("/admin/dashboard/{$programming->id}")
            ->assertOk()
            ->assertSee('Todo el personal asistió')
            ->assertDontSee('Registrar reemplazos');
    }

    public function test_the_replacement_candidates_attended_have_a_contract_and_are_free(): void
    {
        [$group, $programming] = $this->driverAbsent();
        $this->reason();

        $free = $this->driver(['name' => 'Disponible']);
        $notAttended = $this->driver(['name' => 'Faltó']);
        $noContract = $this->driver(['name' => 'SinContrato'], withContract: false);
        $onVacation = $this->driver(['name' => 'DeVacaciones']);
        $inactive = $this->driver(['name' => 'Inactivo', 'status' => false]);
        $busy = $this->driver(['name' => 'Ocupado']);
        $assistant = $this->assistant(['name' => 'EsAyudante']);
        Vacation::create(['user_id' => $onVacation->id, 'start_date' => self::DAY, 'end_date' => self::DAY, 'days' => 1, 'status' => Vacation::APPROVED]);

        $otherGroup = $this->group(['zone_id' => $this->zone('Zona Sur')->id, 'vehicle_id' => $this->vehicle(3)->id, 'driver_id' => $busy->id]);
        $this->programming($otherGroup, self::DAY);

        foreach ([$free, $noContract, $onVacation, $inactive, $busy, $assistant] as $person) {
            $this->attend($programming, $person);
        }

        $this->get("/admin/dashboard/{$programming->id}")
            ->assertOk()
            ->assertSee($free->full_name)
            ->assertDontSee($notAttended->full_name)
            ->assertDontSee($noContract->full_name)
            ->assertDontSee($onVacation->full_name)
            ->assertDontSee($inactive->full_name)
            ->assertDontSee($busy->full_name)
            ->assertDontSee($assistant->full_name);
    }

    public function test_with_nobody_available_the_detail_says_so(): void
    {
        [, $programming] = $this->driverAbsent();

        $this->get("/admin/dashboard/{$programming->id}")->assertOk()->assertSee('No hay conductor disponible que haya asistido hoy');
    }

    public function test_a_future_programming_cannot_be_replaced_from_the_dashboard(): void
    {
        $programming = $this->programming($this->group(), self::FUTURE);

        $this->get("/admin/dashboard/{$programming->id}")->assertOk()->assertSee('todavía no llega')->assertDontSee('Registrar reemplazos');
    }

    public function test_a_finished_programming_has_nothing_to_replace(): void
    {
        $programming = $this->programming($this->group(), self::DAY, ['status' => Programming::FINISHED]);

        $this->get("/admin/dashboard/{$programming->id}")->assertOk()->assertSee('ya se hizo')->assertDontSee('Registrar reemplazos');
    }

    // ---- Reemplazar al personal que faltó ----------------------------------------------------------------------------------

    public function test_the_driver_who_did_not_attend_is_replaced_by_someone_who_did(): void
    {
        [$group, $programming] = $this->driverAbsent();
        $spare = $this->driver(['name' => 'Suplente']);
        $this->attend($programming, $spare);
        $reason = $this->reason();

        $this->postJson("/admin/dashboard/{$programming->id}/replace", $this->replacement($group->driver_id, $spare->id, ['reason_id' => $reason->id, 'description' => 'La persona no asistió']))
            ->assertOk()
            ->assertJson(['message' => "Se reemplazó a {$group->driver->full_name} por {$spare->full_name}"]);

        $programming->refresh();
        $this->assertSame($spare->id, $programming->driver_id);
        $this->assertSame(Programming::RESCHEDULED, $programming->status);

        $event = $programming->changes()->first();
        $this->assertSame(ProgrammingChange::UPDATED, $event->action);
        $this->assertSame(ProgrammingChange::INDIVIDUAL, $event->origin);
        $this->assertSame('driver', $event->type);
        $this->assertSame([$group->driver->full_name, $spare->full_name], [$event->item['from'], $event->item['to']]);
        $this->assertSame([$group->driver_id, $spare->id], [$event->item['from_id'], $event->item['to_id']]);
        $this->assertSame(['Inasistencia del personal', 'La persona no asistió'], [$event->item['reason'], $event->item['description']]);

        $this->board()->assertJsonPath('items.0.state', 'complete')->assertJsonPath('items.0.status', Programming::RESCHEDULED);
    }

    public function test_the_replacement_appears_in_the_change_history_of_that_day(): void
    {
        [$group, $programming] = $this->driverAbsent();
        $spare = $this->driver(['name' => 'Suplente']);
        $this->attend($programming, $spare);

        $this->postJson("/admin/dashboard/{$programming->id}/replace", $this->replacement($group->driver_id, $spare->id))->assertOk();

        $this->get("/admin/programmings/{$programming->id}")->assertOk()->assertSee('Conductor')->assertSee($spare->full_name)->assertSee('No asistió');
    }

    public function test_an_absent_driver_and_assistant_can_be_replaced_together(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, self::DAY);
        $driver = $this->driver(['name' => 'NuevoConductor']);
        $assistant = $this->assistant(['name' => 'NuevoAyudante']);
        $this->attend($programming, $driver);
        $this->attend($programming, $assistant);

        $this->postJson("/admin/dashboard/{$programming->id}/replace", ['replacements' => [
            ['old_id' => $group->driver_id, 'new_id' => $driver->id, 'description' => 'Faltó el conductor'],
            ['old_id' => $group->assistants->first()->id, 'new_id' => $assistant->id, 'description' => 'Faltó el ayudante'],
        ]])->assertOk()->assertJson(['message' => 'Se registraron 2 reemplazos de personal']);

        $programming->refresh();
        $this->assertSame($driver->id, $programming->driver_id);
        $this->assertSame([$assistant->id], $programming->assistants->pluck('id')->all());
        $this->assertSame(2, $programming->changes()->where('action', ProgrammingChange::UPDATED)->count());
    }

    public function test_someone_who_attended_cannot_be_replaced(): void
    {
        [$group, $programming] = $this->driverAbsent();
        $spare = $this->assistant(['name' => 'Otro']);
        $this->attend($programming, $spare);
        $present = $group->assistants->first();

        $this->postJson("/admin/dashboard/{$programming->id}/replace", $this->replacement($present->id, $spare->id))
            ->assertStatus(422)
            ->assertJsonPath('plan.errors.0', "Cambio 1: {$present->full_name} sí asistió el 02/03/2026: no se lo puede reemplazar.");

        $this->assertSame(0, $programming->changes()->count());
    }

    public function test_the_replacement_must_have_attended(): void
    {
        [$group, $programming] = $this->driverAbsent();
        $spare = $this->driver(['name' => 'SinAsistencia']);

        $this->postJson("/admin/dashboard/{$programming->id}/replace", $this->replacement($group->driver_id, $spare->id))
            ->assertStatus(422)
            ->assertJsonPath('plan.errors.0', "Cambio 1: {$spare->full_name} no registra asistencia el 02/03/2026: solo se puede reemplazar por personal que ya asistió.");

        $this->assertSame($group->driver_id, $programming->fresh()->driver_id);
    }

    public function test_the_replacement_follows_the_usual_availability_rules(): void
    {
        [$group, $programming] = $this->driverAbsent();
        $onVacation = $this->driver(['name' => 'DeVacaciones']);
        $this->attend($programming, $onVacation);
        Vacation::create(['user_id' => $onVacation->id, 'start_date' => self::DAY, 'end_date' => self::DAY, 'days' => 1, 'status' => Vacation::APPROVED]);

        $this->postJson("/admin/dashboard/{$programming->id}/replace", $this->replacement($group->driver_id, $onVacation->id))
            ->assertStatus(422)
            ->assertJsonPath('plan.errors.0', "{$onVacation->full_name}: Tiene vacaciones aprobadas (afecta 02/03/2026).");

        $busy = $this->driver(['name' => 'Ocupado']);
        $other = $this->group(['zone_id' => $this->zone('Zona Sur')->id, 'vehicle_id' => $this->vehicle(3)->id, 'driver_id' => $busy->id]);
        $this->programming($other, self::DAY);
        $this->attend($programming, $busy);

        $this->postJson("/admin/dashboard/{$programming->id}/replace", $this->replacement($group->driver_id, $busy->id))
            ->assertStatus(422)
            ->assertJsonPath('plan.errors.0', "{$busy->full_name}: Ya está programado en Zona Sur (turno Mañana) (afecta 02/03/2026).");
    }

    public function test_the_replacement_must_be_of_the_same_kind_of_staff(): void
    {
        [$group, $programming] = $this->driverAbsent();
        $assistant = $this->assistant(['name' => 'Ayudante']);
        $this->attend($programming, $assistant);

        $this->postJson("/admin/dashboard/{$programming->id}/replace", $this->replacement($group->driver_id, $assistant->id))
            ->assertStatus(422)
            ->assertJsonPath('plan.errors.0', "{$assistant->full_name}: Es Ayudante y aquí se necesita un Conductor.");
    }

    public function test_each_replacement_needs_a_reason(): void
    {
        [$group, $programming] = $this->driverAbsent();
        $spare = $this->driver(['name' => 'Suplente']);
        $this->attend($programming, $spare);

        $this->postJson("/admin/dashboard/{$programming->id}/replace", $this->replacement($group->driver_id, $spare->id, ['description' => '']))
            ->assertStatus(422)
            ->assertJsonPath('plan.errors.0', 'Cambio 1: indique el motivo del cambio (elija uno predefinido o escríbalo).');
    }

    public function test_at_least_one_replacement_is_needed(): void
    {
        [, $programming] = $this->driverAbsent();

        $this->postJson("/admin/dashboard/{$programming->id}/replace", [])
            ->assertStatus(422)
            ->assertJsonPath('plan.errors.0', 'Elija a quién reemplaza a cada persona que no asistió.');
    }

    public function test_a_future_or_finished_programming_cannot_be_replaced(): void
    {
        $future = $this->programming($this->group(), self::FUTURE);
        $finished = $this->programming($this->group(), self::DAY, ['status' => Programming::FINISHED]);
        $spare = $this->driver();

        $this->postJson("/admin/dashboard/{$future->id}/replace", $this->replacement($future->driver_id, $spare->id))
            ->assertStatus(409)
            ->assertJsonPath('message', 'Todavía no hay asistencias: la programación es del 04/03/2030. Para cambiarla con anticipación use «Modificar» en Programación.');
        $this->postJson("/admin/dashboard/{$finished->id}/replace", $this->replacement($finished->driver_id, $spare->id))
            ->assertStatus(409)
            ->assertJsonPath('message', 'La programación ya está finalizada: no se puede modificar.');
    }

    public function test_the_same_programming_can_be_replaced_again_and_stays_rescheduled(): void
    {
        [$group, $programming] = $this->driverAbsent();
        $first = $this->driver(['name' => 'Primero']);
        $second = $this->driver(['name' => 'Segundo']);
        $this->attend($programming, $first);
        $this->attend($programming, $second);

        $this->postJson("/admin/dashboard/{$programming->id}/replace", $this->replacement($group->driver_id, $first->id))->assertOk();
        // El primero tampoco asistió en realidad: se lo quita (su asistencia se anula) y se lo reemplaza por el segundo.
        Attendance::where('user_id', $first->id)->delete();

        $this->postJson("/admin/dashboard/{$programming->id}/replace", $this->replacement($first->id, $second->id))->assertOk();

        $this->assertSame($second->id, $programming->fresh()->driver_id);
        $this->assertSame(Programming::RESCHEDULED, $programming->fresh()->status);
        $this->assertSame(2, $programming->changes()->where('action', ProgrammingChange::UPDATED)->count());
    }
}
