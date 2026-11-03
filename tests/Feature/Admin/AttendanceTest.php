<?php

namespace Tests\Feature\Admin;

use App\Models\Attendance;
use App\Models\Contract;
use App\Models\Schedule;
use App\Models\User;
use Database\Seeders\ScheduleSeeder;
use Illuminate\Support\Carbon;

/** Asistencias del Avance 02: turno automático por hora y tipo (entrada/salida) según el orden de marcación. */
class AttendanceTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ScheduleSeeder::class); // Mañana 04-12, Tarde 12-20, Noche 20-04
        Carbon::setTestNow('2026-10-05 15:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** Personal con un contrato permanente vigente (solo a ellos se les registra asistencia). */
    protected function makePerson(array $overrides = []): User
    {
        $person = parent::makePerson($overrides);
        Contract::create(['user_id' => $person->id, 'type' => Contract::PERMANENT, 'start_date' => '2025-01-01', 'salary' => 1500]);

        return $person;
    }

    private function personWithoutContract(array $overrides = []): User
    {
        return parent::makePerson($overrides);
    }

    private function register(User $person, string $time, array $extra = [], string $date = '2026-10-05')
    {
        return $this->postJson('/admin/attendances', array_merge([
            'user_id' => $person->id, 'date' => $date, 'time' => $time, 'status' => 'presente',
        ], $extra));
    }

    /** @return array<int, string|null> tipos de las marcaciones de la persona en orden cronológico */
    private function types(User $person): array
    {
        return Attendance::where('user_id', $person->id)->orderBy('marked_at')->pluck('type')->all();
    }

    public function test_the_schedule_is_chosen_from_the_time(): void
    {
        $this->assertSame('Mañana', Schedule::forTime('04:00')->name);
        $this->assertSame('Mañana', Schedule::forTime('11:59')->name);
        $this->assertSame('Tarde', Schedule::forTime('12:00')->name);
        $this->assertSame('Noche', Schedule::forTime('20:00')->name);
        $this->assertSame('Noche', Schedule::forTime('23:30')->name); // el turno de noche cruza la medianoche
        $this->assertSame('Noche', Schedule::forTime('02:15')->name);
        $this->assertSame('Noche', Schedule::forTime('03:59')->name);
    }

    public function test_a_registered_attendance_gets_its_schedule_automatically(): void
    {
        $person = $this->makePerson();

        $this->register($person, '08:30')->assertOk();
        $this->register($person, '13:00')->assertOk();

        $this->assertSame(['Mañana', 'Tarde'], Attendance::with('schedule')->orderBy('marked_at')->get()->pluck('schedule.name')->all());
    }

    public function test_the_first_mark_is_an_entry_and_the_next_ones_alternate(): void
    {
        $person = $this->makePerson();

        foreach (['06:00', '09:00', '10:00', '12:30'] as $time) {
            $this->register($person, $time)->assertOk();
        }

        // Turno partido: entrada, salida, entrada, salida.
        $this->assertSame(['entrada', 'salida', 'entrada', 'salida'], $this->types($person));
    }

    public function test_the_type_does_not_depend_on_what_the_client_sends(): void
    {
        $person = $this->makePerson();

        $this->register($person, '06:00', ['type' => 'salida', 'schedule_id' => 99])->assertOk();

        $this->assertSame(['entrada'], $this->types($person));
    }

    public function test_each_day_starts_with_an_entry(): void
    {
        $person = $this->makePerson();

        $this->register($person, '08:00', [], '2026-10-04')->assertOk();
        $this->register($person, '17:00', [], '2026-10-04')->assertOk();
        $this->register($person, '08:00')->assertOk();

        $this->assertSame(['entrada', 'salida', 'entrada'], $this->types($person));
    }

    public function test_a_night_shift_exit_after_midnight_is_an_exit(): void
    {
        $person = $this->makePerson();

        $this->register($person, '22:00', [], '2026-10-03')->assertOk();
        $this->register($person, '03:30', [], '2026-10-04')->assertOk();
        $this->register($person, '22:00', [], '2026-10-04')->assertOk();

        $this->assertSame(['entrada', 'salida', 'entrada'], $this->types($person));
    }

    public function test_a_forgotten_exit_does_not_flip_the_following_days(): void
    {
        $person = $this->makePerson();

        $this->register($person, '08:00', [], '2026-10-03')->assertOk(); // entrada sin salida
        $this->register($person, '08:00', [], '2026-10-04')->assertOk();
        $this->register($person, '16:00', [], '2026-10-04')->assertOk();

        $this->assertSame(['entrada', 'entrada', 'salida'], $this->types($person));
    }

    public function test_the_alternation_is_independent_for_each_person(): void
    {
        $first = $this->makePerson();
        $second = $this->makePerson();

        $this->register($first, '06:00')->assertOk();
        $this->register($second, '06:30')->assertOk();
        $this->register($first, '09:00')->assertOk();

        $this->assertSame(['entrada', 'salida'], $this->types($first));
        $this->assertSame(['entrada'], $this->types($second));
    }

    public function test_an_absence_has_no_type_and_does_not_count_for_the_alternation(): void
    {
        $person = $this->makePerson();

        $this->register($person, '06:00', ['status' => 'ausente', 'notes' => 'Faltó sin aviso'])->assertOk();
        $this->register($person, '07:00')->assertOk();

        $this->assertSame([null, 'entrada'], $this->types($person));
        $this->assertDatabaseHas('attendances', ['status' => 'ausente', 'notes' => 'Faltó sin aviso']);
    }

    public function test_registering_a_mark_in_the_past_fixes_the_marks_that_follow(): void
    {
        $person = $this->makePerson();

        $this->register($person, '09:00')->assertOk(); // entrada
        $this->register($person, '11:00')->assertOk(); // salida
        $this->register($person, '07:00')->assertOk(); // ahora esta es la primera: entrada

        $this->assertSame(['entrada', 'salida', 'entrada'], $this->types($person));
    }

    public function test_deleting_a_wrong_mark_makes_the_rest_alternate_again(): void
    {
        $person = $this->makePerson();

        foreach (['06:00', '06:01', '10:00', '12:00'] as $time) {
            $this->register($person, $time)->assertOk(); // entrada, salida, entrada, salida
        }

        $wrong = Attendance::where('user_id', $person->id)->whereTime('marked_at', '06:01:00')->firstOrFail();
        $this->deleteJson("/admin/attendances/{$wrong->id}")->assertOk();

        // 06:00 entrada, 10:00 salida y 12:00 entrada.
        $this->assertSame(['entrada', 'salida', 'entrada'], $this->types($person));
    }

    public function test_editing_the_time_recalculates_the_schedule_and_the_type(): void
    {
        $person = $this->makePerson();
        $this->register($person, '09:00')->assertOk();
        $this->register($person, '14:00')->assertOk();

        $first = Attendance::where('user_id', $person->id)->orderBy('marked_at')->firstOrFail();

        // Se corrige la primera marcación a la tarde, después de la otra: el orden se invierte.
        $this->putJson("/admin/attendances/{$first->id}", [
            'date' => '2026-10-05', 'time' => '14:30', 'status' => 'presente', 'notes' => 'Corregido',
        ])->assertOk();

        $this->assertSame(['entrada', 'salida'], $this->types($person));

        $first->refresh();
        $this->assertSame('Tarde', $first->schedule->name);
        $this->assertSame('Corregido', $first->notes);
    }

    public function test_the_person_of_an_attendance_cannot_be_changed(): void
    {
        $person = $this->makePerson();
        $this->register($person, '09:00')->assertOk();
        $attendance = Attendance::firstOrFail();

        $this->putJson("/admin/attendances/{$attendance->id}", [
            'user_id' => $this->makePerson()->id, 'date' => '2026-10-05', 'time' => '09:00', 'status' => 'presente',
        ])->assertOk();

        $this->assertSame($person->id, $attendance->fresh()->user_id);
    }

    public function test_future_marks_and_duplicates_are_rejected(): void
    {
        $person = $this->makePerson();

        $this->register($person, '15:30')->assertJsonValidationErrors('time'); // ahora son las 15:00
        $this->register($person, '09:00', [], '2026-10-06')->assertJsonValidationErrors('date'); // día futuro: el aviso va en la fecha

        $this->register($person, '09:00')->assertOk();
        $this->register($person, '09:00')->assertJsonValidationErrors('time');
    }

    public function test_the_live_check_reports_future_dates_and_duplicates_before_saving(): void
    {
        $person = $this->makePerson();
        $this->register($person, '09:00')->assertOk();

        $check = fn (string $date, string $time) => $this->postJson('/admin/attendances/check', [
            'user_id' => $person->id, 'date' => $date, 'time' => $time,
        ]);

        // Día futuro: el aviso va en la fecha. Hoy a una hora que aún no llega: en la hora.
        $check('2026-10-06', '09:00')->assertJsonValidationErrors('date');
        $check('2026-10-05', '16:00')->assertJsonValidationErrors('time');
        $check('2026-10-05', '09:00')->assertJsonValidationErrors('time'); // ya hay un registro a esa hora
        $check('2026-10-05', '09:30')->assertOk();
        $check('2026-10-04', '09:00')->assertOk();

        // Lo incompleto no genera avisos; el formato inválido sí, en español.
        $this->postJson('/admin/attendances/check', ['user_id' => $person->id])->assertOk();
        $this->postJson('/admin/attendances/check', ['date' => 'ayer', 'time' => '09:00'])
            ->assertJsonPath('errors.date.0', 'Ingrese una fecha válida.');
    }

    public function test_the_live_check_on_edit_ignores_the_record_itself(): void
    {
        $person = $this->makePerson();
        $this->register($person, '09:00')->assertOk();
        $attendance = Attendance::firstOrFail();

        $this->postJson("/admin/attendances/check/{$attendance->id}", ['date' => '2026-10-05', 'time' => '09:00'])->assertOk();
    }

    public function test_the_fields_are_validated(): void
    {
        $person = $this->makePerson();

        $this->register($person, '09:00', ['status' => 'tarde'])->assertJsonValidationErrors('status');
        $this->register($person, 'nueve')->assertJsonValidationErrors('time');
        $this->register($person, '09:00', [], '05/10/2026')->assertJsonValidationErrors('date');
        $this->postJson('/admin/attendances', ['date' => '2026-10-05', 'time' => '09:00', 'status' => 'presente'])
            ->assertJsonValidationErrors('user_id');
        $this->register($this->makePerson(['status' => false]), '09:00')->assertJsonValidationErrors('user_id');
    }

    public function test_the_preview_describes_the_person_the_day_marks_and_what_comes_next(): void
    {
        $person = $this->makePerson(['name' => 'Miguel', 'lastname' => 'Díaz Vidarte', 'phone' => '987654321']);
        Contract::create(['user_id' => $person->id, 'type' => Contract::PERMANENT, 'start_date' => '2026-01-01', 'salary' => 1500]);

        $preview = fn (string $time) => $this->getJson('/admin/attendances/preview?' . http_build_query([
            'user_id' => $person->id, 'date' => '2026-10-05', 'time' => $time,
        ]))->assertOk();

        $preview('08:00')
            ->assertJsonPath('person.name', 'Miguel Díaz Vidarte')
            ->assertJsonPath('person.phone', '987654321')
            ->assertJsonPath('type', 'entrada')
            ->assertJsonPath('schedule', 'Mañana (04:00 - 12:00)')
            ->assertJsonPath('marks', [])
            ->assertJsonPath('hint', 'Primer registro del día: será ENTRADA.')
            ->assertJsonPath('contract', 'Permanente · desde el 01/01/2026');

        $this->register($person, '08:00')->assertOk();

        $preview('12:30')
            ->assertJsonPath('type', 'salida')
            ->assertJsonPath('type_label', 'Salida')
            ->assertJsonPath('schedule', 'Tarde (12:00 - 20:00)')
            ->assertJsonPath('marks.0.time', '08:00')
            ->assertJsonPath('marks.0.type', 'Entrada');
    }

    public function test_the_preview_warns_when_there_is_no_contract(): void
    {
        $person = $this->personWithoutContract();

        $this->getJson('/admin/attendances/preview?' . http_build_query([
            'user_id' => $person->id, 'date' => '2026-10-05', 'time' => '08:00',
        ]))->assertOk()->assertJsonPath('contract', null);
    }

    public function test_the_list_is_filtered_by_date_range_and_person(): void
    {
        $miguel = $this->makePerson(['name' => 'Miguel', 'lastname' => 'Díaz Vidarte']);
        $rosa = $this->makePerson(['name' => 'Rosa', 'lastname' => 'Quispe']);

        $this->register($miguel, '08:00', [], '2026-10-05')->assertOk();
        $this->register($rosa, '09:00', [], '2026-10-05')->assertOk();
        $this->register($miguel, '08:00', [], '2026-10-01')->assertOk();

        $count = fn (array $filters) => $this->getJson(
            '/admin/attendances?' . http_build_query(['draw' => 1, 'start' => 0, 'length' => 10] + $filters),
            ['X-Requested-With' => 'XMLHttpRequest']
        )->assertOk()->json('recordsFiltered');

        $this->assertSame(3, $count([]));
        $this->assertSame(2, $count(['from' => '2026-10-05', 'to' => '2026-10-05'])); // el día de hoy
        $this->assertSame(1, $count(['from' => '2026-10-01', 'to' => '2026-10-04']));
        $this->assertSame(1, $count(['from' => '2026-10-05', 'to' => '2026-10-05', 'person' => 'vidarte']));
        $this->assertSame(2, $count(['person' => $miguel->dni]));
    }

    public function test_the_list_shows_the_date_and_time_and_the_badges_as_html(): void
    {
        $this->register($this->makePerson(), '08:30')->assertOk();

        $row = $this->getJson('/admin/attendances?draw=1&start=0&length=10', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->json('data.0');

        // Si las columnas no se declararan como HTML llegarían escapadas (&lt;span ...).
        $this->assertMatchesRegularExpression('/^<span class="when">\d{2} [[:alpha:]]+\.? 2026<small>08:30<\/small><\/span>$/u', $row['marked_at']);
        $this->assertStringContainsString('<span class="pill pill-in">Entrada</span>', $row['type']);
        $this->assertStringContainsString('<span class="status status-ok">Presente</span>', $row['status']);
        $this->assertStringContainsString('<span class="pill pill-muted">Mañana</span>', $row['schedule']);
    }

    public function test_the_list_page_opens_on_today_and_links_to_the_mark_module(): void
    {
        $this->get('/admin/attendances')
            ->assertOk()
            ->assertSee('id="filterFrom"', false)
            ->assertSee('value="2026-10-05"', false)
            ->assertSee(route('attendance.mark'), false);
    }

    public function test_attendance_tells_whether_a_person_came_that_day(): void
    {
        $present = $this->makePerson();
        $absent = $this->makePerson();

        $this->register($present, '08:00')->assertOk();
        $this->register($absent, '08:00', ['status' => 'ausente'])->assertOk();

        $this->assertTrue($present->hasAttendedOn('2026-10-05'));
        $this->assertFalse($present->hasAttendedOn('2026-10-04'));
        $this->assertFalse($absent->hasAttendedOn('2026-10-05'));
    }

    public function test_deleting_personnel_with_attendance_is_blocked(): void
    {
        $person = $this->makePerson();
        $this->register($person, '08:00')->assertOk();

        $this->deleteJson("/admin/personnel/{$person->id}")->assertStatus(409);
        $this->deleteJson('/admin/schedules/' . Schedule::where('name', 'Mañana')->value('id'))->assertStatus(409);
    }

    // ---- Solo personal con contrato vigente y en curso ------------------------------------------------------------------

    public function test_attendance_is_only_registered_for_people_with_a_current_contract(): void
    {
        $without = $this->personWithoutContract();

        $response = $this->register($without, '09:00')->assertStatus(422)->assertJsonValidationErrors('date');

        $this->assertSame("No se puede registrar la asistencia: {$without->full_name} no tiene un contrato vigente el 05/10/2026.", $response->json('errors.date.0'));
        $this->assertDatabaseCount('attendances', 0);

        $this->register($this->makePerson(), '09:00')->assertOk();
    }

    public function test_an_absence_also_needs_a_current_contract(): void
    {
        $this->register($this->personWithoutContract(), '09:00', ['status' => 'ausente'])->assertStatus(422)->assertJsonValidationErrors('date');
        $this->register($this->makePerson(), '09:00', ['status' => 'ausente'])->assertOk();
    }

    public function test_an_inactive_expired_or_not_yet_started_contract_does_not_count(): void
    {
        $inactive = $this->personWithoutContract();
        Contract::create(['user_id' => $inactive->id, 'type' => Contract::PERMANENT, 'start_date' => '2025-01-01', 'salary' => 1500, 'is_active' => false]);

        $expired = $this->personWithoutContract();
        Contract::create(['user_id' => $expired->id, 'type' => Contract::TEMPORARY, 'start_date' => '2026-07-01', 'end_date' => '2026-09-30', 'salary' => 1200]);

        $upcoming = $this->personWithoutContract();
        Contract::create(['user_id' => $upcoming->id, 'type' => Contract::TEMPORARY, 'start_date' => '2026-10-20', 'end_date' => '2026-12-01', 'salary' => 1200]);

        foreach ([$inactive, $expired, $upcoming] as $person) {
            $this->register($person, '09:00')->assertStatus(422)->assertJsonValidationErrors('date');
        }
    }

    public function test_the_contract_is_checked_on_the_date_of_the_attendance_not_today(): void
    {
        $person = $this->personWithoutContract();
        Contract::create(['user_id' => $person->id, 'type' => Contract::TEMPORARY, 'start_date' => '2026-09-01', 'end_date' => '2026-09-30', 'salary' => 1200]);

        // Hoy no tiene contrato, pero un día de septiembre sí.
        $this->register($person, '09:00', date: '2026-09-15')->assertOk();
        $this->register($person, '09:00')->assertStatus(422);
    }

    public function test_an_attendance_cannot_be_edited_to_a_date_without_a_contract(): void
    {
        $person = $this->personWithoutContract();
        Contract::create(['user_id' => $person->id, 'type' => Contract::TEMPORARY, 'start_date' => '2026-09-01', 'end_date' => '2026-09-30', 'salary' => 1200]);
        $this->register($person, '09:00', date: '2026-09-15')->assertOk();
        $attendance = Attendance::first();

        $this->putJson("/admin/attendances/{$attendance->id}", ['date' => '2026-10-02', 'time' => '09:00', 'status' => 'presente'])
            ->assertStatus(422)->assertJsonValidationErrors('date');

        $this->putJson("/admin/attendances/{$attendance->id}", ['date' => '2026-09-20', 'time' => '09:00', 'status' => 'presente'])->assertOk();
    }

    public function test_the_live_check_reports_a_missing_contract(): void
    {
        $without = $this->personWithoutContract();

        $this->postJson('/admin/attendances/check', ['user_id' => $without->id, 'date' => '2026-10-05', 'time' => '09:00'])
            ->assertStatus(422)->assertJsonValidationErrors('date');

        $this->postJson('/admin/attendances/check', ['user_id' => $this->makePerson()->id, 'date' => '2026-10-05', 'time' => '09:00'])->assertOk();
        // Sin elegir todavía a la persona no hay nada que revisar.
        $this->postJson('/admin/attendances/check', ['date' => '2026-10-05', 'time' => '09:00'])->assertOk();
    }
}
