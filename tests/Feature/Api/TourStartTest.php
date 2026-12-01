<?php

namespace Tests\Feature\Api;

use App\Models\Programming;
use App\Models\Tour;
use Illuminate\Support\Carbon;

class TourStartTest extends ApiTestCase
{
    public function test_the_driver_starts_the_tour_when_everyone_is_present(): void
    {
        [$programming, $driver] = $this->scheduledFor();
        $this->attend($programming);

        $this->asDriver($driver)->postJson($this->startUrl($programming))
            ->assertCreated()
            ->assertJsonPath('data.programming_id', $programming->id)
            ->assertJsonPath('data.started_at', '2027-03-01T06:00:00-05:00')
            ->assertJsonPath('data.finished_at', null)
            ->assertJsonPath('data.observation', null)
            ->assertJsonPath('data.distance_m', 0);

        $this->assertDatabaseHas('tours', ['programming_id' => $programming->id, 'driver_id' => $driver->id, 'finished_at' => null]);
        $this->assertSame(Programming::SCHEDULED, $programming->fresh()->status, 'Iniciar no cambia el estado: pasa a finalizado al terminar');
    }

    public function test_it_is_refused_while_someone_has_not_marked_attendance(): void
    {
        [$programming, $driver] = $this->scheduledFor();
        $assistant = $programming->assistants->first();
        $this->attend($programming, $driver);

        $this->asDriver($driver)->postJson($this->startUrl($programming))
            ->assertStatus(422)->assertJsonPath('message', "Falta marcar asistencia: {$assistant->full_name}.");

        $this->assertSame(0, Tour::count());
    }

    public function test_a_mark_made_long_before_the_shift_does_not_let_the_tour_start(): void
    {
        [$programming, $driver] = $this->scheduledFor();           // turno de la mañana: 04:00 – 12:00
        $this->attend($programming, null, '03:29');                // la ventana abre a las 03:30

        $this->asDriver($driver)->postJson($this->startUrl($programming))
            ->assertStatus(422)->assertJsonPath('message', "Falta marcar asistencia: {$driver->full_name}, {$programming->assistants->first()->full_name}.");

        $this->assertSame(0, Tour::count());

        $this->attend($programming, null, '03:30');                // justo en el límite: ya vale

        $this->asDriver($driver)->postJson($this->startUrl($programming))->assertCreated();
    }

    public function test_a_refusal_only_carries_the_message_even_in_debug_mode(): void
    {
        config(['app.debug' => true]);
        [$programming, $driver] = $this->scheduledFor();

        // Falta la asistencia de todos: el JSON no debe traer el rastro de la excepción (rutas del servidor).
        $this->asDriver($driver)->postJson($this->startUrl($programming))
            ->assertStatus(422)
            ->assertJsonStructure(['message'])
            ->assertJsonMissingPath('exception')
            ->assertJsonMissingPath('trace')
            ->assertJsonMissingPath('file');
        $this->asDriver($driver)->getJson('/api/v1/tours/999999')->assertNotFound()->assertJsonMissingPath('trace');
    }

    public function test_starting_twice_returns_the_same_tour(): void
    {
        [$programming, $driver] = $this->scheduledFor();
        $this->attend($programming);

        $first = $this->asDriver($driver)->postJson($this->startUrl($programming))->assertCreated()->json('data.id');
        $this->asDriver($driver)->postJson($this->startUrl($programming))->assertOk()->assertJsonPath('data.id', $first);

        $this->assertSame(1, Tour::count());
    }

    public function test_it_is_refused_once_the_programming_is_finished(): void
    {
        [$programming, $driver] = $this->scheduledFor();
        $this->attend($programming);
        $this->finishedTourOf($programming);

        $this->asDriver($driver)->postJson($this->startUrl($programming))
            ->assertStatus(422)->assertJsonPath('message', 'Esta programación ya fue finalizada.');
    }

    public function test_it_cannot_start_before_or_after_the_programmed_day(): void
    {
        [$future, $driver] = $this->scheduledFor('2027-03-03');
        $past = $this->programming($this->group(['driver_id' => $driver->id]), '2027-02-26');
        $this->attend($future);
        $this->attend($past);

        $this->asDriver($driver)->postJson($this->startUrl($future))
            ->assertStatus(422)->assertJsonPath('message', 'Todavía no se puede iniciar: la programación es del 03/03/2027.');
        $this->asDriver($driver)->postJson($this->startUrl($past))
            ->assertStatus(422)->assertJsonPath('message', 'La fecha de esta programación ya pasó.');

        $this->assertSame(0, Tour::count());
    }

    public function test_a_driver_cannot_have_two_tours_in_progress(): void
    {
        [$first, $driver] = $this->scheduledFor('2027-02-28');
        $second = $this->programming($this->group(['driver_id' => $driver->id]), self::MONDAY);
        $this->tourOf($first);
        $this->attend($second);

        $this->asDriver($driver)->postJson($this->startUrl($second))
            ->assertStatus(422)->assertJsonPath('message', 'Ya tiene otro recorrido en curso. Finalícelo antes de iniciar uno nuevo.');
    }

    public function test_the_programming_of_another_driver_answers_as_if_it_did_not_exist(): void
    {
        [$programming] = $this->scheduledFor();
        $this->attend($programming);
        $intruder = $this->driver();

        $this->asDriver($intruder)->postJson($this->startUrl($programming))
            ->assertNotFound()->assertJsonPath('message', 'No se encontró lo que busca.');
        $this->asDriver($intruder)->postJson('/api/v1/programmings/999999/tour/start')->assertNotFound();

        $this->assertSame(0, Tour::count());
    }

    public function test_the_start_time_is_the_moment_of_the_request(): void
    {
        [$programming, $driver] = $this->scheduledFor();
        $this->attend($programming);
        $this->travelTo(Carbon::parse(self::MONDAY . ' 06:42:30', 'America/Lima'));

        $this->asDriver($driver)->postJson($this->startUrl($programming))->assertCreated()
            ->assertJsonPath('data.started_at', '2027-03-01T06:42:30-05:00');
    }
}
