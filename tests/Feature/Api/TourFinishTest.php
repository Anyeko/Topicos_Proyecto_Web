<?php

namespace Tests\Feature\Api;

use App\Models\Attendance;
use App\Models\Programming;
use App\Models\ProgrammingChange;
use App\Models\Tour;
use App\Models\TourPoint;
use App\Models\User;

class TourFinishTest extends ApiTestCase
{
    /** @return array{0: Tour, 1: User, 2: Programming} el recorrido en curso, su conductor y su programación */
    private function runningTour(): array
    {
        [$programming, $driver] = $this->scheduledFor();
        $this->attend($programming);

        return [$this->tourOf($programming, ['started_at' => '2027-03-01 06:00:00']), $driver, $programming];
    }

    private function finishUrl(Tour $tour): string
    {
        return "/api/v1/tours/{$tour->id}/finish";
    }

    private function addPoint(Tour $tour, float $longitude, string $time): void
    {
        TourPoint::create(['tour_id' => $tour->id, 'latitude' => -6.7835, 'longitude' => $longitude, 'recorded_at' => "2027-03-01 {$time}"]);
    }

    public function test_the_driver_finishes_the_tour_with_his_observation(): void
    {
        [$tour, $driver, $programming] = $this->runningTour();
        $this->travelTo(now()->setTime(13, 57, 30));

        $this->asDriver($driver)->postJson($this->finishUrl($tour), ['observation' => 'Sin incidencias.'])
            ->assertOk()
            ->assertJsonPath('data.id', $tour->id)
            ->assertJsonPath('data.started_at', '2027-03-01T06:00:00-05:00')
            ->assertJsonPath('data.finished_at', '2027-03-01T13:57:30-05:00')
            ->assertJsonPath('data.observation', 'Sin incidencias.');

        $tour->refresh();
        $this->assertTrue($tour->isFinished());
        $this->assertSame(7 * 3600 + 57 * 60 + 30, $tour->durationSeconds());

        // La programación también queda finalizada y con su historial.
        $programming->refresh();
        $this->assertSame(Programming::FINISHED, $programming->status);
        $this->assertNotNull($programming->finished_at);
        $change = $programming->changes()->first();
        $this->assertSame(ProgrammingChange::FINISHED, $change->action);
        $this->assertSame($driver->id, $change->user_id);
    }

    public function test_the_distance_is_calculated_from_the_points_in_the_order_they_were_captured(): void
    {
        [$tour, $driver] = $this->runningTour();
        // Fuera de orden a propósito: 0,001° de longitud en Chiclayo son unos 110,4 m.
        $this->addPoint($tour, -79.8456, '06:00:05.000');
        $this->addPoint($tour, -79.8466, '06:00:00.000');
        $this->addPoint($tour, -79.8446, '06:00:10.000');

        $this->asDriver($driver)->postJson($this->finishUrl($tour), ['observation' => 'Listo'])
            ->assertOk()->assertJsonPath('data.distance_m', 221);

        $this->assertSame(221, $tour->fresh()->distance_m);
    }

    public function test_a_tour_without_points_has_zero_distance(): void
    {
        [$tour, $driver] = $this->runningTour();

        $this->asDriver($driver)->postJson($this->finishUrl($tour), ['observation' => 'Listo'])
            ->assertOk()->assertJsonPath('data.distance_m', 0);
    }

    public function test_the_observation_is_required_and_has_a_limit(): void
    {
        [$tour, $driver] = $this->runningTour();
        $this->asDriver($driver);

        $this->postJson($this->finishUrl($tour), [])->assertStatus(422)->assertJsonValidationErrors('observation');
        $this->postJson($this->finishUrl($tour), ['observation' => '   '])->assertStatus(422)->assertJsonValidationErrors('observation');
        $this->postJson($this->finishUrl($tour), ['observation' => str_repeat('a', 501)])->assertStatus(422)->assertJsonValidationErrors('observation');
        $this->postJson($this->finishUrl($tour), ['observation' => str_repeat('a', 500)])->assertOk();
    }

    public function test_a_finished_tour_cannot_be_finished_again(): void
    {
        [$tour, $driver] = $this->runningTour();
        $this->asDriver($driver);

        $this->postJson($this->finishUrl($tour), ['observation' => 'Listo'])->assertOk();
        $this->postJson($this->finishUrl($tour), ['observation' => 'Otra vez'])
            ->assertStatus(422)->assertJsonPath('message', 'El recorrido ya fue finalizado.');

        $this->assertSame('Listo', $tour->fresh()->observation);
        $this->assertSame(1, ProgrammingChange::where('action', ProgrammingChange::FINISHED)->count());
    }

    public function test_it_cannot_be_finished_if_someone_has_no_attendance_that_day(): void
    {
        [$tour, $driver, $programming] = $this->runningTour();
        $assistant = $programming->assistants->first();
        Attendance::where('user_id', $assistant->id)->delete();

        $this->asDriver($driver)->postJson($this->finishUrl($tour), ['observation' => 'Listo'])
            ->assertStatus(422)
            ->assertJsonPath('message', "No se puede finalizar: {$assistant->full_name} no registra asistencia el 01/03/2027. Avise a la municipalidad.");

        $this->assertFalse($tour->fresh()->isFinished());
        $this->assertSame(Programming::SCHEDULED, $programming->fresh()->status);
    }

    public function test_someone_who_already_left_still_counts_as_having_attended(): void
    {
        [$tour, $driver, $programming] = $this->runningTour();
        $this->mark($programming, $programming->assistants->first(), '05:45', Attendance::OUT);

        $this->asDriver($driver)->postJson($this->finishUrl($tour), ['observation' => 'Listo'])->assertOk();
    }

    public function test_the_tour_of_another_driver_answers_as_if_it_did_not_exist(): void
    {
        [$tour] = $this->runningTour();

        $this->asDriver($this->driver())->postJson($this->finishUrl($tour), ['observation' => 'Listo'])
            ->assertNotFound()->assertJsonPath('message', 'No se encontró lo que busca.');

        $this->assertFalse($tour->fresh()->isFinished());
    }
}
