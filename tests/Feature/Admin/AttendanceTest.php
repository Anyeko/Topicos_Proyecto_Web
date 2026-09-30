<?php

namespace Tests\Feature\Admin;

use App\Models\Attendance;
use App\Models\User;
use Carbon\Carbon;

class AttendanceTest extends AdminTestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function mark(User $person, string $password = 'clave123')
    {
        return $this->postJson('/marcacion', ['dni' => $person->dni, 'password' => $password]);
    }

    public function test_the_marking_page_is_public(): void
    {
        auth()->logout();

        $this->get('/marcacion')->assertOk()->assertSee('Marcar asistencia');
    }

    public function test_the_first_mark_registers_the_check_in(): void
    {
        Carbon::setTestNow('2026-10-05 04:07:00');
        $person = $this->makePerson();

        $this->mark($person)->assertOk()->assertJson(['type' => 'check_in', 'time' => '04:07', 'name' => $person->name]);

        $this->assertDatabaseHas('attendances', [
            'user_id' => $person->id, 'date' => '2026-10-05', 'check_in' => '04:07:00', 'source' => Attendance::SOURCE_WEB,
        ]);
    }

    public function test_the_second_mark_registers_the_check_out(): void
    {
        $person = $this->makePerson();

        Carbon::setTestNow('2026-10-05 04:00:00');
        $this->mark($person)->assertOk();

        Carbon::setTestNow('2026-10-05 12:03:00');
        $this->mark($person)->assertOk()->assertJson(['type' => 'check_out', 'time' => '12:03']);

        $attendance = Attendance::firstOrFail();
        $this->assertSame('04:00:00', $attendance->check_in);
        $this->assertSame('12:03:00', $attendance->check_out);
        $this->assertSame(1, Attendance::count());
    }

    public function test_marking_twice_in_a_row_does_not_register_a_check_out(): void
    {
        $person = $this->makePerson();

        Carbon::setTestNow('2026-10-05 04:00:00');
        $this->mark($person)->assertOk();

        Carbon::setTestNow('2026-10-05 04:02:00');
        $this->mark($person)->assertStatus(409);

        $this->assertNull(Attendance::firstOrFail()->check_out);
    }

    public function test_a_third_mark_on_the_same_day_is_rejected(): void
    {
        $person = $this->makePerson();

        Carbon::setTestNow('2026-10-05 04:00:00');
        $this->mark($person)->assertOk();
        Carbon::setTestNow('2026-10-05 12:00:00');
        $this->mark($person)->assertOk();

        Carbon::setTestNow('2026-10-05 13:00:00');
        $this->mark($person)->assertStatus(409);

        $this->assertSame('12:00:00', Attendance::firstOrFail()->check_out);
    }

    public function test_a_night_shift_check_out_after_midnight_closes_the_same_record(): void
    {
        $person = $this->makePerson();

        Carbon::setTestNow('2026-10-05 20:00:00');
        $this->mark($person)->assertOk()->assertJson(['type' => 'check_in']);

        Carbon::setTestNow('2026-10-06 04:00:00');
        $this->mark($person)->assertOk()->assertJson(['type' => 'check_out']);

        $this->assertSame(1, Attendance::count());
        $attendance = Attendance::firstOrFail();
        $this->assertSame('2026-10-05', $attendance->date->toDateString());
        $this->assertSame('04:00:00', $attendance->check_out);
    }

    public function test_a_forgotten_check_out_does_not_block_the_next_day(): void
    {
        $person = $this->makePerson();

        Carbon::setTestNow('2026-10-05 04:00:00');
        $this->mark($person)->assertOk();

        // Al día siguiente, más de 16 h después: es una nueva entrada, no la salida de ayer.
        Carbon::setTestNow('2026-10-06 04:00:00');
        $this->mark($person)->assertOk()->assertJson(['type' => 'check_in']);

        $this->assertSame(2, Attendance::count());
        $this->assertSame(1, Attendance::whereNull('check_out')->whereDate('date', '2026-10-05')->count());
    }

    public function test_the_password_must_match(): void
    {
        $person = $this->makePerson();

        $this->mark($person, 'incorrecta')->assertStatus(422)->assertJson(['message' => 'DNI o clave incorrectos.']);

        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_an_unknown_dni_gets_the_same_message_as_a_wrong_password(): void
    {
        $this->postJson('/marcacion', ['dni' => '99999999', 'password' => 'clave123'])
            ->assertStatus(422)
            ->assertJson(['message' => 'DNI o clave incorrectos.']);
    }

    public function test_system_accounts_cannot_mark_attendance(): void
    {
        $admin = User::factory()->create(['dni' => '11112222', 'password' => 'clave123']); // sin función

        $this->postJson('/marcacion', ['dni' => '11112222', 'password' => 'clave123'])->assertStatus(422);
    }

    public function test_the_dni_must_have_eight_digits(): void
    {
        $this->postJson('/marcacion', ['dni' => '123', 'password' => 'x'])->assertJsonValidationErrors('dni');
    }

    public function test_repeated_wrong_passwords_lock_the_dni_temporarily(): void
    {
        $person = $this->makePerson();

        foreach (range(1, 5) as $ignored) {
            $this->mark($person, 'incorrecta')->assertStatus(422);
        }

        // Ni siquiera la clave correcta funciona mientras dure el bloqueo.
        $this->mark($person)->assertStatus(429);
        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_a_successful_mark_resets_the_failed_attempts(): void
    {
        $person = $this->makePerson();

        foreach (range(1, 4) as $ignored) {
            $this->mark($person, 'incorrecta')->assertStatus(422);
        }
        Carbon::setTestNow('2026-10-05 04:00:00');
        $this->mark($person)->assertOk();

        foreach (range(1, 4) as $ignored) {
            $this->mark($person, 'incorrecta')->assertStatus(422);
        }
    }

    public function test_attendance_can_be_registered_manually_once_per_day(): void
    {
        $person = $this->makePerson();
        $data = ['user_id' => $person->id, 'date' => now()->subDay()->toDateString(), 'check_in' => '04:00', 'check_out' => '12:00'];

        $this->postJson('/admin/attendances', $data)->assertOk();
        $this->assertDatabaseHas('attendances', ['user_id' => $person->id, 'source' => Attendance::SOURCE_MANUAL]);

        $this->postJson('/admin/attendances', $data)->assertJsonValidationErrors('date');
    }

    public function test_manual_attendance_cannot_be_in_the_future(): void
    {
        $this->postJson('/admin/attendances', [
            'user_id' => $this->makePerson()->id, 'date' => now()->addDay()->toDateString(), 'check_in' => '04:00',
        ])->assertJsonValidationErrors('date');
    }

    public function test_manual_attendance_can_be_corrected_without_conflicting_with_itself(): void
    {
        $person = $this->makePerson();
        $this->postJson('/admin/attendances', ['user_id' => $person->id, 'date' => now()->toDateString(), 'check_in' => '04:00'])->assertOk();
        $attendance = Attendance::firstOrFail();

        $this->putJson("/admin/attendances/{$attendance->id}", [
            'user_id' => $person->id, 'date' => now()->toDateString(), 'check_in' => '04:30', 'check_out' => '12:30',
        ])->assertOk();

        $this->assertSame('04:30', $attendance->fresh()->check_in_short);
    }

    public function test_the_list_can_be_filtered_by_person_and_date_range(): void
    {
        $ana = $this->makePerson(['name' => 'Ana']);
        $beto = $this->makePerson(['name' => 'Beto']);
        foreach ([[$ana, '2026-10-01'], [$ana, '2026-10-05'], [$ana, '2026-10-20'], [$beto, '2026-10-05']] as [$person, $date]) {
            Attendance::create(['user_id' => $person->id, 'date' => $date, 'check_in' => '04:00:00', 'source' => Attendance::SOURCE_MANUAL]);
        }

        $list = fn (array $filters) => $this->getJson(
            '/admin/attendances?' . http_build_query($filters + [
                'draw' => 1, 'start' => 0, 'length' => 50,
                'columns' => [['data' => 'date', 'searchable' => 'true', 'orderable' => 'true']],
            ]),
            ['X-Requested-With' => 'XMLHttpRequest']
        )->assertOk()->json('recordsFiltered');

        $this->assertSame(4, $list([]));
        $this->assertSame(3, $list(['user_id' => $ana->id]));
        $this->assertSame(2, $list(['user_id' => $ana->id, 'from' => '2026-10-02', 'to' => '2026-10-31']));
        $this->assertSame(2, $list(['from' => '2026-10-05', 'to' => '2026-10-05']));
        $this->assertSame(1, $list(['user_id' => $beto->id, 'from' => '2026-10-01', 'to' => '2026-10-31']));
    }
}
