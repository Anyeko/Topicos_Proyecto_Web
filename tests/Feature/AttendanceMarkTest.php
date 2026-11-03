<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Contract;
use App\Models\Schedule;
use App\Models\User;
use App\Models\UserType;
use Database\Seeders\ScheduleSeeder;
use Database\Seeders\UserTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/** Módulo de marcación: el personal registra su asistencia con DNI y contraseña, sin iniciar sesión. */
class AttendanceMarkTest extends TestCase
{
    use RefreshDatabase;

    private User $person;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([UserTypeSeeder::class, ScheduleSeeder::class]);
        Carbon::setTestNow('2026-10-05 08:00:00');
        RateLimiter::clear('attendance-mark:40000001|127.0.0.1');

        $this->person = User::factory()->create([
            'name' => 'Alejandro',
            'lastname' => 'Pérez Marrufo',
            'dni' => '40000001',
            'password' => 'clave123',
            'usertype_id' => UserType::where('name', UserType::DRIVER)->value('id'),
            'status' => true,
        ]);

        // Solo marca quien tiene un contrato vigente y en curso.
        Contract::create(['user_id' => $this->person->id, 'type' => Contract::PERMANENT, 'start_date' => '2026-01-01', 'salary' => 1500]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function mark(array $data = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/marcacion', array_merge(['dni' => '40000001', 'password' => 'clave123'], $data));
    }

    public function test_the_mark_page_is_public(): void
    {
        $this->get('/marcacion')
            ->assertOk()
            ->assertSee('Marcación de asistencia')
            ->assertSee('id="dni"', false)
            ->assertSee('id="password"', false);
    }

    public function test_the_first_mark_is_an_entry_with_the_current_date_time_and_schedule(): void
    {
        $this->mark()
            ->assertOk()
            ->assertJsonPath('message', 'Entrada registrada')
            ->assertJsonPath('type', 'entrada')
            ->assertJsonPath('name', 'Alejandro Pérez Marrufo')
            ->assertJsonPath('time', '08:00')
            ->assertJsonPath('schedule', 'Mañana');

        $this->assertDatabaseHas('attendances', [
            'user_id' => $this->person->id,
            'marked_at' => '2026-10-05 08:00:00',
            'type' => 'entrada',
            'status' => 'presente',
            'source' => 'marcacion',
        ]);
    }

    public function test_the_next_marks_alternate_between_exit_and_entry(): void
    {
        $this->mark()->assertOk()->assertJsonPath('type', 'entrada');

        Carbon::setTestNow('2026-10-05 12:30:00');
        $this->mark()->assertOk()->assertJsonPath('type', 'salida')->assertJsonPath('schedule', 'Tarde');

        Carbon::setTestNow('2026-10-05 14:00:00');
        $this->mark()->assertOk()->assertJsonPath('type', 'entrada');

        $this->assertSame(['entrada', 'salida', 'entrada'], Attendance::orderBy('marked_at')->pluck('type')->all());
    }

    public function test_marking_twice_in_a_row_by_accident_is_blocked(): void
    {
        $this->mark()->assertOk();

        Carbon::setTestNow('2026-10-05 08:00:30');
        $this->mark()->assertStatus(409);

        $this->assertDatabaseCount('attendances', 1);
    }

    public function test_a_wrong_password_or_unknown_dni_is_rejected_with_the_same_message(): void
    {
        $this->mark(['password' => 'incorrecta'])->assertStatus(422)->assertJsonPath('message', 'DNI o contraseña incorrectos.');
        $this->mark(['dni' => '99999999'])->assertStatus(422)->assertJsonPath('message', 'DNI o contraseña incorrectos.');

        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_the_dni_must_have_eight_digits(): void
    {
        $this->mark(['dni' => '1234'])->assertJsonValidationErrors('dni');
        $this->mark(['dni' => '1234567a'])->assertJsonValidationErrors('dni'); // solo números
        $this->mark(['dni' => '12 34 56'])->assertJsonValidationErrors('dni');
        $this->mark(['dni' => '1234'])->assertJsonPath('errors.dni.0', 'El DNI debe tener 8 dígitos y solo números.');
        $this->mark(['password' => ''])->assertJsonValidationErrors('password');
    }

    public function test_repeated_failures_are_temporarily_blocked(): void
    {
        foreach (range(1, 5) as $attempt) {
            $this->mark(['password' => 'incorrecta'])->assertStatus(422);
        }

        // Aun con la contraseña correcta, se bloquea un momento.
        $this->mark()->assertStatus(429);
        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_inactive_personnel_cannot_mark(): void
    {
        $this->person->update(['status' => false]);

        $this->mark()->assertStatus(403);
        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_system_accounts_cannot_mark(): void
    {
        $admin = User::factory()->create(['dni' => '40000002', 'password' => 'clave123', 'usertype_id' => null]);

        $this->mark(['dni' => $admin->dni])->assertStatus(422);
    }

    public function test_someone_without_a_current_contract_cannot_mark(): void
    {
        Contract::query()->delete();

        $this->mark()
            ->assertStatus(403)
            ->assertJsonPath('message', 'No tiene un contrato vigente: no puede marcar asistencia. Consulte con su supervisor.')
            ->assertJsonPath('name', 'Alejandro Pérez Marrufo');

        $this->assertDatabaseCount('attendances', 0);

        Contract::create(['user_id' => $this->person->id, 'type' => Contract::PERMANENT, 'start_date' => '2026-01-01', 'salary' => 1500]);
        $this->mark()->assertOk();
    }

    public function test_an_expired_inactive_or_not_yet_started_contract_cannot_mark(): void
    {
        foreach ([
            ['type' => Contract::TEMPORARY, 'start_date' => '2026-07-01', 'end_date' => '2026-09-30'],   // ya terminó
            ['type' => Contract::TEMPORARY, 'start_date' => '2026-10-20', 'end_date' => '2026-12-01'],   // todavía no empieza
            ['type' => Contract::PERMANENT, 'start_date' => '2026-01-01', 'is_active' => false],         // desactivado
        ] as $contract) {
            Contract::query()->delete();
            Contract::create($contract + ['user_id' => $this->person->id, 'salary' => 1200]);

            $this->mark()->assertStatus(403);
        }

        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_the_response_warns_when_no_shift_covers_the_hour(): void
    {
        Contract::create(['user_id' => $this->person->id, 'type' => Contract::PERMANENT, 'start_date' => '2026-01-01', 'salary' => 1500]);
        Schedule::query()->delete(); // sin turnos creados

        $this->mark()
            ->assertOk()
            ->assertJsonPath('schedule', null)
            ->assertJsonPath('warning', 'No hay un turno configurado para esta hora: la asistencia se registró sin turno. Avise a su supervisor.');

        $this->assertDatabaseHas('attendances', ['user_id' => $this->person->id, 'schedule_id' => null, 'status' => 'presente']);
    }

    public function test_a_gap_between_shifts_is_reported_too(): void
    {
        // Mañana 6-7: a las 8:00 no hay turno.
        Schedule::query()->delete();
        Schedule::create(['name' => 'Mañana', 'time_start' => '06:00', 'time_end' => '07:00']);

        $this->mark()->assertOk()->assertJsonPath('schedule', null);
    }

    public function test_the_marks_show_up_in_the_admin_attendance_list(): void
    {
        $this->mark()->assertOk();

        $this->actingAs(User::factory()->administrator()->create());

        $row = $this->getJson(
            '/admin/attendances?draw=1&start=0&length=10&from=2026-10-05&to=2026-10-05',
            ['X-Requested-With' => 'XMLHttpRequest']
        )->assertOk()->json('data.0');

        $this->assertStringContainsString('Alejandro Pérez Marrufo', $row['person']);
        $this->assertStringContainsString('Entrada', $row['type']);
        $this->assertStringContainsString('Mañana', $row['schedule']);
    }
}
