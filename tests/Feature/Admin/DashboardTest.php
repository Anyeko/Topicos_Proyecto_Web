<?php

namespace Tests\Feature\Admin;

use App\Models\Attendance;
use App\Models\Profile;
use App\Models\Programming;
use App\Models\User;
use Illuminate\Support\Carbon;

/** Dashboard: el monitoreo de un día (quién está presente, qué programaciones están completas) y el cambio de personal desde su detalle. */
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

    /** Hoy a las 10:00, con un grupo del turno de la mañana (ya en curso) y otro de la tarde (14:00, todavía no empieza). */
    private function morningAndAfternoon(): array
    {
        $this->travelTo(Carbon::parse(self::DAY . ' 10:00:00'));
        $afternoon = $this->schedule('Tarde', '14:00', '18:00');

        $running = $this->group();
        $upcoming = $this->group(['zone_id' => $this->zone('Zona Sur')->id, 'vehicle_id' => $this->vehicle(3)->id, 'schedule_id' => $afternoon->id]);

        return [$this->programming($running, self::DAY), $this->programming($upcoming, self::DAY)];
    }

    public function test_a_shift_that_has_not_started_today_does_not_count_anyone_as_missing(): void
    {
        [$running, $upcoming] = $this->morningAndAfternoon();

        $this->board()
            ->assertJsonPath('totals', ['programmings' => 2, 'complete' => 0, 'incomplete' => 1, 'pending' => 1, 'missing' => 2])
            ->assertJsonPath('items.0.state', 'incomplete')
            ->assertJsonPath('items.0.missing', 2)
            ->assertJsonPath('items.1.state', 'pending')
            ->assertJsonPath('items.1.missing', 0)
            ->assertJsonPath('items.1.present', 0)
            ->assertJsonPath('items.1.total', 2)
            ->assertJsonPath('items.1.crew.0.present', null)
            ->assertJsonPath('items.1.crew.1.present', null)
            ->assertJsonPath('items.1.schedule.timing.key', 'upcoming');
    }

    public function test_someone_who_arrives_within_the_tolerance_before_the_shift_starts_already_shows_as_present(): void
    {
        [$running, $upcoming] = $this->morningAndAfternoon();
        $this->mark($upcoming, $upcoming->driver, '13:40');

        $this->board()
            ->assertJsonPath('items.1.state', 'pending')
            ->assertJsonPath('items.1.present', 1)
            ->assertJsonPath('items.1.missing', 0)
            ->assertJsonPath('items.1.crew.0.present', true)
            ->assertJsonPath('items.1.crew.0.mark', ['state' => 'in', 'time' => '13:40'])
            ->assertJsonPath('items.1.crew.1.present', null)
            ->assertJsonPath('totals.pending', 1);
    }

    public function test_a_mark_earlier_than_the_tolerance_does_not_count_for_the_shift(): void
    {
        [$running, $upcoming] = $this->morningAndAfternoon();
        $assistant = $upcoming->assistants->first();
        $this->mark($upcoming, $upcoming->driver, '08:30');   // marcó en otro momento del día: no es de este turno
        $this->mark($upcoming, $assistant, '13:29');          // un minuto antes de que abra la ventana (13:30)

        $this->board()
            ->assertJsonPath('items.1.state', 'pending')
            ->assertJsonPath('items.1.present', 0)
            ->assertJsonPath('items.1.crew.0.present', null)
            ->assertJsonPath('items.1.crew.0.mark', ['state' => 'none', 'time' => null])
            ->assertJsonPath('items.1.crew.1.present', null);

        $this->mark($upcoming, $assistant, '13:30');          // justo en el límite: ya vale

        $this->board()->assertJsonPath('items.1.present', 1)->assertJsonPath('items.1.crew.1.present', true);
    }

    public function test_an_early_mark_shows_the_shift_as_incomplete_once_it_has_started(): void
    {
        [$running, $upcoming] = $this->morningAndAfternoon();
        $this->attend($upcoming, null, '09:00');              // los dos marcaron, pero muy temprano para el turno de las 14:00

        $this->travelTo(Carbon::parse(self::DAY . ' 14:30:00'));

        $this->board()
            ->assertJsonPath('items.1.state', 'incomplete')
            ->assertJsonPath('items.1.missing', 2)
            ->assertJsonPath('items.1.crew.0.present', false);
    }

    public function test_a_shift_that_has_not_started_is_complete_once_everyone_already_arrived(): void
    {
        [$running, $upcoming] = $this->morningAndAfternoon();
        $this->attend($upcoming, null, '13:40');

        $this->board()->assertJsonPath('items.1.state', 'complete')->assertJsonPath('items.1.present', 2)->assertJsonPath('totals.pending', 0);
    }

    public function test_the_same_shift_counts_as_missing_once_it_has_started(): void
    {
        [$running, $upcoming] = $this->morningAndAfternoon();

        $this->travelTo(Carbon::parse(self::DAY . ' 14:30:00'));

        $this->board()
            ->assertJsonPath('items.1.state', 'incomplete')
            ->assertJsonPath('items.1.missing', 2)
            ->assertJsonPath('items.1.crew.0.present', false)
            ->assertJsonPath('totals.pending', 0);
    }

    // ---- Marcar asistencia desde el detalle (atajo de Asistencias) ------------------------------------------------------

    private function markUrl(Programming $programming): string
    {
        return "/admin/dashboard/{$programming->id}/attendance";
    }

    /** Entra con una cuenta de perfil con exactamente esos permisos. */
    private function signInWith(array $permissions): void
    {
        $profile = Profile::create(['name' => 'Prueba atajo ' . Profile::count()]);
        $profile->syncPermissions($permissions);

        $this->actingAs(User::factory()->withProfile($profile->name)->create()->fresh());
    }

    public function test_the_shortcut_marks_the_entry_of_one_person(): void
    {
        [$running] = $this->morningAndAfternoon();                       // hoy 10:00; el turno de la mañana (04:00) ya está en curso

        $this->postJson($this->markUrl($running), ['user_id' => $running->driver_id])
            ->assertOk()
            ->assertJsonPath('message', 'Entrada registrada: ' . $running->driver->full_name . '.')
            ->assertJsonPath('warnings', []);

        $this->assertDatabaseHas('attendances', [
            'user_id' => $running->driver_id, 'type' => Attendance::IN, 'status' => Attendance::PRESENT,
            'schedule_id' => $running->schedule_id, 'source' => Attendance::SOURCE_ADMIN, 'notes' => 'Registrada desde el dashboard.',
        ]);
        $this->assertSame('2026-03-02 10:00:00', Attendance::where('user_id', $running->driver_id)->first()->marked_at->format('Y-m-d H:i:s'));

        $this->board()
            ->assertJsonPath('items.0.crew.0.present', true)
            ->assertJsonPath('items.0.crew.1.present', false);
    }

    public function test_the_shortcut_marks_everyone_who_is_missing_and_then_says_nobody_is_left(): void
    {
        [$running] = $this->morningAndAfternoon();
        $assistant = $running->assistants->first();
        $this->mark($running, $running->driver, '05:00');                // el conductor ya llegó: solo falta el ayudante

        $this->postJson($this->markUrl($running))
            ->assertOk()
            ->assertJsonPath('message', 'Entrada registrada: ' . $assistant->full_name . '.');

        $this->assertSame(1, Attendance::where('user_id', $running->driver_id)->count(), 'Quien ya estaba presente no se vuelve a marcar');
        $this->board()->assertJsonPath('items.0.state', 'complete');

        $this->postJson($this->markUrl($running))->assertStatus(422)->assertJsonPath('message', 'Todo el personal ya está presente.');
    }

    public function test_the_shortcut_registers_the_exit_of_someone_who_is_present(): void
    {
        [$running] = $this->morningAndAfternoon();
        $this->mark($running, $running->driver, '05:00');

        $this->postJson($this->markUrl($running), ['user_id' => $running->driver_id])
            ->assertOk()
            ->assertJsonPath('message', 'Salida registrada: ' . $running->driver->full_name . '.');

        $this->assertSame(Attendance::OUT, Attendance::where('user_id', $running->driver_id)->orderByDesc('id')->first()->type);
        $this->board()->assertJsonPath('items.0.crew.0.present', false)->assertJsonPath('items.0.crew.0.mark.state', 'out');
    }

    public function test_the_shortcut_does_not_register_twice_in_the_same_minute(): void
    {
        [$running] = $this->morningAndAfternoon();

        $this->postJson($this->markUrl($running), ['user_id' => $running->driver_id])->assertOk();
        $this->postJson($this->markUrl($running), ['user_id' => $running->driver_id])
            ->assertStatus(422)
            ->assertJsonPath('message', 'No se registró ninguna asistencia: ' . $running->driver->full_name . ' ya tiene un registro a las 10:00.');

        $this->assertSame(1, Attendance::where('user_id', $running->driver_id)->count());
    }

    public function test_an_early_mark_does_not_turn_the_shortcut_entry_into_an_exit(): void
    {
        [, $upcoming] = $this->morningAndAfternoon();                    // turno de la tarde: 14:00, la asistencia vale desde las 13:30
        $this->mark($upcoming, $upcoming->driver, '08:30');              // marcó muy temprano, por error
        $this->travelTo(Carbon::parse(self::DAY . ' 13:50:00'));

        $this->postJson($this->markUrl($upcoming), ['user_id' => $upcoming->driver_id])
            ->assertOk()
            ->assertJsonPath('message', 'Entrada registrada: ' . $upcoming->driver->full_name . '.');

        $this->board()->assertJsonPath('items.1.crew.0.present', true)->assertJsonPath('items.1.crew.0.mark', ['state' => 'in', 'time' => '13:50']);
    }

    public function test_the_open_entry_of_an_earlier_turn_is_only_closed_when_no_turn_opened_in_between(): void
    {
        [, $upcoming] = $this->morningAndAfternoon();
        $other = $this->driver();                                        // sin programaciones: se rige solo por el orden de las marcaciones
        $this->mark($upcoming, $upcoming->driver, '08:30');
        $this->mark($upcoming, $other, '08:30');
        $at = Carbon::parse(self::DAY . ' 13:50:00');

        $this->assertSame(Attendance::IN, Attendance::resolveType($upcoming->driver_id, $at), 'Se abrió su turno de las 14:00: es una llegada');
        $this->assertSame(Attendance::OUT, Attendance::resolveType($other->id, $at), 'Sin turno de por medio es la salida de siempre');

        // Una corrección posterior no la voltea a «salida».
        Attendance::create(['user_id' => $upcoming->driver_id, 'marked_at' => $at, 'type' => Attendance::IN, 'status' => Attendance::PRESENT]);
        Attendance::resequence($upcoming->driver_id, Carbon::parse(self::DAY . ' 08:30:00'));
        $this->assertSame([Attendance::IN, Attendance::IN], Attendance::where('user_id', $upcoming->driver_id)->orderBy('marked_at')->pluck('type')->all());
    }

    public function test_the_shortcut_is_refused_before_the_attendance_of_the_shift_opens(): void
    {
        [, $upcoming] = $this->morningAndAfternoon();                    // son las 10:00 y el turno de las 14:00 vale desde las 13:30

        $this->postJson($this->markUrl($upcoming), ['user_id' => $upcoming->driver_id])
            ->assertStatus(422)
            ->assertJsonPath('message', 'La asistencia de este turno se puede marcar desde las 13:30.');

        $this->postJson($this->markUrl($upcoming))->assertStatus(422);
        $this->assertSame(0, Attendance::count());
    }

    public function test_the_shortcut_is_refused_for_another_day_and_for_a_finished_programming(): void
    {
        [$running] = $this->morningAndAfternoon();
        $tomorrow = $this->programming($this->group(['zone_id' => $this->zone('Zona Este')->id, 'vehicle_id' => $this->vehicle(3)->id]), '2026-03-03');
        $finished = $this->programming($this->group(['zone_id' => $this->zone('Zona Oeste')->id, 'vehicle_id' => $this->vehicle(3)->id]), self::DAY, ['status' => Programming::FINISHED]);

        $this->postJson($this->markUrl($tomorrow))->assertStatus(422)
            ->assertJsonPath('message', 'Desde el dashboard solo se marca la asistencia de hoy. Para otro día use Asistencias.');
        $this->postJson($this->markUrl($finished))->assertStatus(422)->assertJsonPath('message', 'La programación ya está finalizada.');
        $this->assertSame(0, Attendance::count());
    }

    public function test_the_shortcut_only_marks_people_of_that_crew(): void
    {
        [$running] = $this->morningAndAfternoon();
        $stranger = $this->driver();

        $this->postJson($this->markUrl($running), ['user_id' => $stranger->id])
            ->assertStatus(422)->assertJsonPath('message', 'Esa persona no está en el personal de esta programación.');
        $this->assertSame(0, Attendance::count());
    }

    public function test_the_shortcut_needs_an_active_contract(): void
    {
        $this->travelTo(Carbon::parse(self::DAY . ' 10:00:00'));
        $group = $this->group(['driver_id' => $this->driver(withContract: false)->id]);
        $programming = $this->programming($group, self::DAY);

        $this->postJson($this->markUrl($programming), ['user_id' => $programming->driver_id])
            ->assertStatus(422)
            ->assertJsonPath('message', 'No se registró ninguna asistencia: ' . $programming->driver->full_name . ' no tiene un contrato vigente hoy.');
        $this->assertSame(0, Attendance::count());
    }

    public function test_in_bulk_the_people_who_can_be_marked_are_marked_and_the_rest_are_reported(): void
    {
        $this->travelTo(Carbon::parse(self::DAY . ' 10:00:00'));
        $group = $this->group(['driver_id' => $this->driver(withContract: false)->id]);
        $group->syncAssistants([$this->assistant()->id]);
        $programming = $this->programming($group, self::DAY);

        $this->postJson($this->markUrl($programming))
            ->assertOk()
            ->assertJsonPath('message', 'Entrada registrada: ' . $programming->assistants->first()->full_name . '.')
            ->assertJsonPath('warnings.0', $programming->driver->full_name . ' no tiene un contrato vigente hoy');

        $this->assertSame(1, Attendance::count());
    }

    public function test_the_shortcut_asks_for_the_permission_to_create_attendances(): void
    {
        [$running] = $this->morningAndAfternoon();

        $this->signInWith(['dashboard.view']);
        $this->postJson($this->markUrl($running))->assertForbidden();
        $this->get("/admin/dashboard/{$running->id}")->assertOk()->assertDontSee('Marcar entrada')->assertDontSee('dd-do', false);

        $this->signInWith(['dashboard.view', 'attendances.view', 'attendances.create']);
        $this->postJson($this->markUrl($running), ['user_id' => $running->driver_id])->assertOk();
    }

    public function test_the_detail_offers_the_shortcut_only_when_it_can_be_used(): void
    {
        [$running, $upcoming] = $this->morningAndAfternoon();
        $this->mark($running, $running->driver, '05:00');

        $this->get("/admin/dashboard/{$running->id}")->assertOk()
            ->assertSee('Marcar entrada')                                 // el ayudante todavía no llegó
            ->assertSee('Marcar salida')                                  // el conductor está presente
            ->assertDontSee('btnMarkAll', false);                         // falta uno solo: no hace falta el botón de todos

        $this->get("/admin/dashboard/{$upcoming->id}")->assertOk()
            ->assertDontSee('Marcar entrada')
            ->assertSee('se puede marcar desde las 13:30');

        $this->travelTo(Carbon::parse(self::DAY . ' 13:40:00'));
        $this->get("/admin/dashboard/{$upcoming->id}")->assertOk()
            ->assertSee('Marcar entrada')
            ->assertSee('Marcar la entrada de los 2 que faltan', false)
            ->assertSee('btnMarkAll', false);

        $running->update(['status' => Programming::FINISHED]);
        $this->get("/admin/dashboard/{$running->id}")->assertOk()->assertDontSee('Marcar entrada')->assertDontSee('Marcar salida');
    }

    public function test_the_detail_of_a_shift_that_has_not_started_does_not_show_absences(): void
    {
        [$running, $upcoming] = $this->morningAndAfternoon();

        $this->get("/admin/dashboard/{$upcoming->id}")
            ->assertOk()
            ->assertSee('Por iniciar')
            ->assertSee('Su turno aún no empieza')
            ->assertSee('El turno empieza a las 14:00')
            ->assertDontSee('Sin asistencia', false)
            ->assertDontSee('is-absent', false)
            ->assertSee('dd-change', false);

        $this->get("/admin/dashboard/{$running->id}")->assertOk()->assertSee('Sin asistencia')->assertSee('Incompleta');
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

    // ---- Presencia: la última marcación del día manda --------------------------------------------------------------------

    public function test_a_person_who_marks_the_exit_is_no_longer_present(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, self::DAY);
        $this->attend($programming);

        $this->board()->assertJsonPath('items.0.state', 'complete');

        $this->mark($programming, $group->driver, '13:00', Attendance::OUT);

        $this->board()
            ->assertJsonPath('items.0.state', 'incomplete')
            ->assertJsonPath('items.0.present', 1)
            ->assertJsonPath('items.0.missing', 1)
            ->assertJsonPath('totals.missing', 1)
            ->assertJsonPath('items.0.crew.0.present', false)
            ->assertJsonPath('items.0.crew.0.mark', ['state' => 'out', 'time' => '13:00'])
            ->assertJsonPath('items.0.crew.1.present', true);
    }

    public function test_marking_the_entry_again_makes_the_person_present_again(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, self::DAY);
        $this->mark($programming, $group->driver, '05:00');
        $this->mark($programming, $group->assistants->first(), '05:00');
        $this->mark($programming, $group->driver, '12:00', Attendance::OUT);
        $this->mark($programming, $group->driver, '12:30');   // vuelve a entrar

        $this->board()
            ->assertJsonPath('items.0.state', 'complete')
            ->assertJsonPath('items.0.crew.0.present', true)
            ->assertJsonPath('items.0.crew.0.mark', ['state' => 'in', 'time' => '12:30']);
    }

    public function test_an_absence_mark_does_not_change_who_is_present(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, self::DAY);
        $this->mark($programming, $group->driver, '05:00');
        $this->mark($programming, $group->driver, '09:00', status: Attendance::ABSENT);

        $this->board()->assertJsonPath('items.0.crew.0.present', true)->assertJsonPath('items.0.crew.0.mark', ['state' => 'in', 'time' => '05:00']);
    }

    public function test_the_board_tells_what_each_person_marked(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, self::DAY);
        $this->mark($programming, $group->driver, '05:10');

        $this->board()
            ->assertJsonPath('items.0.crew.0.mark', ['state' => 'in', 'time' => '05:10'])
            ->assertJsonPath('items.0.crew.1.mark', ['state' => 'none', 'time' => null]);
    }

    public function test_a_finished_programming_stays_complete_even_after_the_exits(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, self::DAY, ['status' => Programming::FINISHED]);
        $this->mark($programming, $group->driver, '05:00');
        $this->mark($programming, $group->driver, '13:00', Attendance::OUT);

        $this->board()->assertJsonPath('items.0.state', 'finished')->assertJsonPath('items.0.crew.0.present', true)->assertJsonPath('totals.missing', 0);
    }

    public function test_the_attendance_presence_helper_gives_the_state_time_and_first_entry(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, self::DAY);
        $assistant = $group->assistants->first();
        $this->mark($programming, $group->driver, '05:00');
        $this->mark($programming, $group->driver, '13:00', Attendance::OUT);
        $this->mark($programming, $assistant, '06:30');

        $presence = Attendance::presenceOn(self::DAY, [$group->driver_id, $assistant->id, 999999]);

        $this->assertSame(['state' => 'out', 'time' => '13:00', 'since' => '05:00'], $presence[$group->driver_id]);
        $this->assertSame(['state' => 'in', 'time' => '06:30', 'since' => '06:30'], $presence[$assistant->id]);
        $this->assertSame(['state' => 'none', 'time' => null, 'since' => null], $presence[999999]);
        $this->assertSame([], Attendance::presenceOn(self::DAY, []));
    }

    // ---- Detalle de una programación ----------------------------------------------------------------------------------------

    public function test_the_detail_shows_each_persons_state_and_a_change_button(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, self::DAY);
        $assistant = $group->assistants->first();
        $this->mark($programming, $group->driver, '05:10');
        $this->mark($programming, $group->driver, '13:00', Attendance::OUT);
        $this->mark($programming, $assistant, '06:30');

        $this->get("/admin/dashboard/{$programming->id}")
            ->assertOk()
            ->assertSee($group->zone->name)
            ->assertSee($group->driver->full_name)
            ->assertSee('Salida a las 13:00')
            ->assertSee($assistant->full_name)
            ->assertSee('Entrada a las 06:30')
            ->assertSee('data-staff="' . $group->driver_id . '"', false)
            ->assertSee('data-staff="' . $assistant->id . '"', false)
            ->assertSee('data-edit-url="' . route('admin.programmings.edit', $programming) . '"', false)
            ->assertSee('Cambiar turno, vehículo o personal')
            ->assertDontSee('Registrar reemplazos');
    }

    public function test_someone_who_never_marked_shows_as_without_attendance(): void
    {
        $programming = $this->programming($this->group(), self::DAY);

        $this->get("/admin/dashboard/{$programming->id}")->assertOk()->assertSee('Sin asistencia')->assertSee('use «Cambiar» en su fila', false);
    }

    public function test_a_complete_programming_says_the_zone_can_start(): void
    {
        $programming = $this->programming($this->group(), self::DAY);
        $this->attend($programming);

        $this->get("/admin/dashboard/{$programming->id}")->assertOk()->assertSee('Todo el personal está presente')->assertSee('dd-change', false);
    }

    public function test_a_future_programming_can_still_be_changed_in_advance(): void
    {
        $programming = $this->programming($this->group(), self::FUTURE);

        $this->get("/admin/dashboard/{$programming->id}")
            ->assertOk()
            ->assertSee('todavía no llega')
            ->assertSee('Sin asistencias aún')
            ->assertSee('dd-change', false);
    }

    public function test_a_finished_programming_has_no_change_buttons(): void
    {
        $programming = $this->programming($this->group(), self::DAY, ['status' => Programming::FINISHED]);

        $this->get("/admin/dashboard/{$programming->id}")
            ->assertOk()
            ->assertSee('ya se hizo')
            ->assertDontSee('dd-change', false)
            ->assertDontSee('Cambiar turno, vehículo o personal');
    }

    public function test_the_old_inline_replacement_endpoint_is_gone(): void
    {
        $programming = $this->programming($this->group(), self::DAY);

        $this->postJson("/admin/dashboard/{$programming->id}/replace", [])->assertNotFound();
    }

    // ---- El editor: persona elegida, círculos y aviso ------------------------------------------------------------------------

    /** Lo que el editor lleva en su bloque JSON (la persona preseleccionada y cómo está cada una ese día). */
    private function editor(Programming $programming, string $query = ''): array
    {
        $html = $this->get("/admin/programmings/{$programming->id}/edit{$query}")->assertOk()->getContent();

        $this->assertSame(1, preg_match('#<script type="application/json" id="modifyData">(.*?)</script>#s', $html, $match));

        return json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_the_editor_comes_with_the_chosen_person_already_selected(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, self::DAY);
        $assistant = $group->assistants->first();

        $this->assertSame($group->driver_id, $this->editor($programming, "?staff={$group->driver_id}")['preselect']);
        $this->assertSame($assistant->id, $this->editor($programming, "?staff={$assistant->id}")['preselect']);
        $this->assertNull($this->editor($programming)['preselect'], 'Sin «Cambiar» no hay nadie elegido');
        $this->assertNull($this->editor($programming, '?staff=' . $this->driver()->id)['preselect'], 'Quien no está en la programación no se puede elegir');
        $this->assertNull($this->editor($programming, '?staff=abc')['preselect']);
    }

    public function test_each_person_comes_with_a_dot_and_a_label_for_that_day(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, self::DAY);
        $here = $this->driver(['name' => 'Presente']);
        $left = $this->driver(['name' => 'Salio']);
        $never = $this->driver(['name' => 'Nunca']);
        $this->mark($programming, $here, '05:00');
        $this->mark($programming, $left, '05:00');
        $this->mark($programming, $left, '13:00', Attendance::OUT);

        $drivers = collect($this->editor($programming)['drivers'])->keyBy('id');

        $this->assertSame(['state' => 'in', 'dot' => '🟢', 'label' => 'presente', 'warning' => null], $drivers[$here->id]['presence']);
        $this->assertSame(
            ['state' => 'out', 'dot' => '🔴', 'label' => 'salió a las 13:00', 'warning' => 'ya marcó su salida el 02/03/2026 a las 13:00'],
            $drivers[$left->id]['presence'],
        );
        $this->assertSame(
            ['state' => 'none', 'dot' => '🔴', 'label' => 'sin asistencia', 'warning' => 'no registra asistencia el 02/03/2026'],
            $drivers[$never->id]['presence'],
        );
    }

    public function test_the_warning_for_today_says_that_the_person_has_not_marked_yet(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, now()->toDateString());
        $never = $this->driver(['name' => 'Nunca']);
        $left = $this->driver(['name' => 'Salio']);
        $this->mark($programming, $left, '05:00');
        $this->mark($programming, $left, '06:00', Attendance::OUT);

        $drivers = collect($this->editor($programming)['drivers'])->keyBy('id');

        $this->assertSame('aún no ha marcado asistencia hoy', $drivers[$never->id]['presence']['warning']);
        $this->assertSame('ya marcó su salida hoy a las 06:00', $drivers[$left->id]['presence']['warning']);
    }

    public function test_a_day_that_has_not_come_has_a_neutral_dot_and_no_warning(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, self::FUTURE);
        $other = $this->driver(['name' => 'Otro']);

        $presence = collect($this->editor($programming)['drivers'])->keyBy('id')[$other->id]['presence'];

        $this->assertSame(['state' => 'future', 'dot' => '⚪', 'label' => 'aún sin asistencias', 'warning' => null], $presence);
    }

    public function test_the_current_staff_list_also_shows_the_dots(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, self::DAY);
        $this->mark($programming, $group->driver, '05:00');

        $this->get("/admin/programmings/{$programming->id}/edit")
            ->assertOk()
            ->assertSee('🟢 Conductor — ' . $group->driver->full_name . ' · presente')
            ->assertSee('🔴 Ayudante — ' . $group->assistants->first()->full_name . ' · sin asistencia')
            ->assertSee('cc-warning', false);
    }

    public function test_choosing_someone_who_has_not_marked_is_only_a_warning_and_the_change_goes_through(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, self::DAY);
        $nobody = $this->driver(['name' => 'SinMarcar']);   // contrato vigente, pero no marcó asistencia
        $change = ['type' => 'staff', 'old_id' => $group->driver_id, 'new_id' => $nobody->id, 'reason_id' => '', 'description' => 'Faltó el conductor'];

        $this->postJson("/admin/programmings/validate/{$programming->id}", ['changes' => [$change]])->assertOk()->assertJsonPath('ok', true);
        $this->putJson("/admin/programmings/{$programming->id}", ['changes' => [$change]])->assertOk();

        $this->assertSame($nobody->id, $programming->fresh()->driver_id);
        $this->assertSame(Programming::RESCHEDULED, $programming->fresh()->status);
        $this->assertSame('driver', $programming->changes()->first()->type);
    }
}
