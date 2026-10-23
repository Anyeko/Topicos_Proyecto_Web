<?php

namespace Tests\Feature\Admin;

use App\Models\Attendance;
use App\Models\Schedule;
use Database\Seeders\ScheduleSeeder;

/** Turnos: la asistencia elige el turno según la hora, así que dos turnos no pueden cruzarse. */
class ScheduleTest extends AdminTestCase
{
    private function create(string $name, string $start, string $end)
    {
        return $this->postJson('/admin/schedules', ['name' => $name, 'time_start' => $start, 'time_end' => $end]);
    }

    public function test_the_guide_example_shifts_do_not_overlap_and_can_all_be_created(): void
    {
        // Mañana 6-14, Tarde 14-18, Noche 18-22 y Madrugada 22-6: terminan y empiezan a la misma hora, y eso no es un cruce.
        $this->create('Mañana', '06:00', '14:00')->assertOk();
        $this->create('Tarde', '14:00', '18:00')->assertOk();
        $this->create('Noche', '18:00', '22:00')->assertOk();
        $this->create('Madrugada', '22:00', '06:00')->assertOk();

        $this->assertSame(4, Schedule::count());
        $this->assertSame('Madrugada', Schedule::forTime('03:00')->name);
        $this->assertSame('Mañana', Schedule::forTime('06:00')->name);
    }

    public function test_a_start_time_inside_another_shift_is_rejected_on_the_start_field(): void
    {
        $this->seed(ScheduleSeeder::class); // Mañana 04-12, Tarde 12-20, Noche 20-04

        $this->create('Extra', '10:00', '11:00')->assertJsonValidationErrors('time_start');
        $this->create('Madrugada', '02:00', '05:00')->assertJsonValidationErrors('time_start'); // dentro de la noche (cruza medianoche)
        $this->create('Extra', '12:00', '13:00')->assertJsonValidationErrors('time_start'); // empieza donde empieza otro

        $message = $this->create('Extra', '10:00', '11:00')->json('errors.time_start.0');
        $this->assertStringContainsString('«Mañana» (04:00 – 12:00)', $message);
        $this->assertSame(3, Schedule::count());
    }

    public function test_an_end_time_that_runs_into_another_shift_is_rejected_on_the_end_field(): void
    {
        Schedule::create(['name' => 'Mañana', 'time_start' => '06:00', 'time_end' => '14:00']);

        // Empieza libre (4:00) pero termina dentro de la mañana.
        $this->create('Madrugada', '04:00', '07:00')->assertJsonValidationErrors('time_end')->assertJsonMissingValidationErrors('time_start');
        // Rodea por completo a otro turno.
        $this->create('Largo', '05:00', '15:00')->assertJsonValidationErrors('time_end');
        // Termina justo cuando empieza otro: permitido.
        $this->create('Madrugada', '04:00', '06:00')->assertOk();
    }

    public function test_the_start_is_validated_first_and_hides_the_end_error(): void
    {
        Schedule::create(['name' => 'Mañana', 'time_start' => '06:00', 'time_end' => '14:00']);

        $response = $this->create('Cruzado', '08:00', '16:00')->assertStatus(422);

        $this->assertSame(['time_start'], array_keys($response->json('errors')));
    }

    public function test_a_shift_can_be_edited_without_clashing_with_itself(): void
    {
        $this->seed(ScheduleSeeder::class);
        $morning = Schedule::where('name', 'Mañana')->firstOrFail();

        $this->putJson("/admin/schedules/{$morning->id}", ['name' => 'Mañana', 'time_start' => '05:00', 'time_end' => '12:00'])->assertOk();
        $this->putJson("/admin/schedules/{$morning->id}", ['name' => 'Mañana', 'time_start' => '05:00', 'time_end' => '13:00'])
            ->assertJsonValidationErrors('time_end'); // invade la tarde
    }

    public function test_the_live_check_reports_overlaps_before_saving(): void
    {
        $this->seed(ScheduleSeeder::class);

        $this->postJson('/admin/schedules/check', ['time_start' => '10:00', 'time_end' => '11:00'])->assertJsonValidationErrors('time_start');
        $this->postJson('/admin/schedules/check', ['time_start' => '03:00'])->assertJsonValidationErrors('time_start'); // sin fin todavía
        $this->postJson('/admin/schedules/check', [])->assertOk(); // nada escrito: nada que avisar

        // Sin cruces, la hora de término igual a la de inicio también se avisa (la noche ocupa de 20:00 a 04:00; no hay turnos de 4 a 4).
        Schedule::query()->delete();
        $this->postJson('/admin/schedules/check', ['time_start' => '15:00', 'time_end' => '15:00'])->assertJsonValidationErrors('time_end');
    }

    public function test_the_live_check_on_edit_ignores_the_shift_itself(): void
    {
        $this->seed(ScheduleSeeder::class);
        $afternoon = Schedule::where('name', 'Tarde')->firstOrFail();

        $this->postJson("/admin/schedules/check/{$afternoon->id}", ['time_start' => '13:00', 'time_end' => '19:00'])->assertOk();
    }

    public function test_the_edit_form_warns_when_the_shift_already_has_attendances(): void
    {
        $this->seed(ScheduleSeeder::class);
        $morning = Schedule::where('name', 'Mañana')->firstOrFail();
        $afternoon = Schedule::where('name', 'Tarde')->firstOrFail();

        $this->get("/admin/schedules/{$morning->id}/edit")->assertOk()->assertDontSee('ya tiene asistencias');

        foreach ([1, 2] as $n) {
            Attendance::create(['user_id' => $this->makePerson()->id, 'schedule_id' => $morning->id, 'marked_at' => now()->subDays($n), 'type' => 'entrada', 'status' => 'presente']);
        }

        $this->get("/admin/schedules/{$morning->id}/edit")
            ->assertOk()
            ->assertSee('ya tiene asistencias')
            ->assertSee('<b>2</b> asistencias registradas', false)
            ->assertSee('conservan este turno');

        // Otro turno sin asistencias no muestra el aviso.
        $this->get("/admin/schedules/{$afternoon->id}/edit")->assertOk()->assertDontSee('ya tiene asistencias');
    }

    public function test_existing_attendances_keep_their_shift_when_the_hours_change(): void
    {
        $this->seed(ScheduleSeeder::class);
        $morning = Schedule::where('name', 'Mañana')->firstOrFail();
        $attendance = Attendance::create(['user_id' => $this->makePerson()->id, 'schedule_id' => $morning->id, 'marked_at' => now()->setTime(5, 0), 'type' => 'entrada', 'status' => 'presente']);

        $this->putJson("/admin/schedules/{$morning->id}", ['name' => 'Mañana', 'time_start' => '06:00', 'time_end' => '12:00'])->assertOk();

        $this->assertSame($morning->id, $attendance->fresh()->schedule_id);
    }

    public function test_the_form_labels_follow_the_guide(): void
    {
        $this->get('/admin/schedules/create')
            ->assertOk()
            ->assertSee('Nombre del turno')
            ->assertSee('Hora de inicio')
            ->assertSee('Hora de t&eacute;rmino', false) // las etiquetas del formulario salen con las tildes codificadas
            ->assertSee('Descripci&oacute;n', false)
            ->assertSee('data-live-url', false);
    }
}
