<?php

namespace Tests\Feature\Api;

use App\Models\Tour;
use App\Models\TourPause;
use App\Models\User;

/** Pausar y reanudar el recorrido (almuerzo, avería...): la pausa queda registrada y no cuenta como tiempo en movimiento. */
class TourPauseTest extends ApiTestCase
{
    /** @return array{0: Tour, 1: User} un recorrido en curso (iniciado a las 06:00) y su conductor */
    private function runningTour(): array
    {
        [$programming, $driver] = $this->scheduledFor();
        $this->attend($programming);

        return [$this->tourOf($programming, ['started_at' => '2027-03-01 06:00:00']), $driver];
    }

    private function pauseUrl(Tour $tour): string
    {
        return "/api/v1/tours/{$tour->id}/pause";
    }

    private function resumeUrl(Tour $tour): string
    {
        return "/api/v1/tours/{$tour->id}/resume";
    }

    public function test_the_driver_pauses_the_tour_with_a_reason(): void
    {
        [$tour, $driver] = $this->runningTour();
        $this->travelTo(now()->setTime(9, 30));

        $this->asDriver($driver)->postJson($this->pauseUrl($tour), ['reason' => 'almuerzo'])
            ->assertCreated()
            ->assertJsonPath('data.id', $tour->id)
            ->assertJsonPath('data.paused_at', '2027-03-01T09:30:00-05:00')
            ->assertJsonPath('data.pause_reason', 'almuerzo')
            ->assertJsonPath('data.paused_s', 0);

        $this->assertSame(1, TourPause::count());
        $this->assertNull(TourPause::first()->ended_at);
    }

    public function test_pausing_again_returns_the_same_pause_without_opening_another(): void
    {
        [$tour, $driver] = $this->runningTour();
        $this->asDriver($driver)->postJson($this->pauseUrl($tour), ['reason' => 'almuerzo'])->assertCreated();
        $this->travelTo(now()->addMinutes(5));

        $this->asDriver($driver)->postJson($this->pauseUrl($tour), ['reason' => 'averia'])
            ->assertOk()
            ->assertJsonPath('data.pause_reason', 'almuerzo')   // sigue la primera
            ->assertJsonPath('data.paused_s', 300);

        $this->assertSame(1, TourPause::count());
    }

    public function test_resuming_closes_the_pause_and_adds_it_to_the_paused_time(): void
    {
        [$tour, $driver] = $this->runningTour();
        $this->travelTo(now()->setTime(9, 30));
        $this->asDriver($driver)->postJson($this->pauseUrl($tour), ['reason' => 'almuerzo'])->assertCreated();

        $this->travelTo(now()->setTime(10, 15));
        $this->asDriver($driver)->postJson($this->resumeUrl($tour))
            ->assertOk()
            ->assertJsonPath('data.paused_at', null)
            ->assertJsonPath('data.pause_reason', null)
            ->assertJsonPath('data.paused_s', 45 * 60);

        $pause = TourPause::first();
        $this->assertSame('2027-03-01 10:15:00', $pause->ended_at->format('Y-m-d H:i:s'));
    }

    public function test_resuming_a_tour_that_is_not_paused_changes_nothing(): void
    {
        [$tour, $driver] = $this->runningTour();

        $this->asDriver($driver)->postJson($this->resumeUrl($tour))
            ->assertOk()->assertJsonPath('data.paused_at', null)->assertJsonPath('data.paused_s', 0);

        $this->assertSame(0, TourPause::count());
    }

    public function test_a_tour_can_be_paused_several_times_and_the_time_adds_up(): void
    {
        [$tour, $driver] = $this->runningTour();

        $this->travelTo(now()->setTime(8, 0));
        $this->asDriver($driver)->postJson($this->pauseUrl($tour), ['reason' => 'combustible'])->assertCreated();
        $this->travelTo(now()->setTime(8, 10));
        $this->asDriver($driver)->postJson($this->resumeUrl($tour))->assertOk();

        $this->travelTo(now()->setTime(11, 0));
        $this->asDriver($driver)->postJson($this->pauseUrl($tour), ['reason' => 'averia'])->assertCreated();
        $this->travelTo(now()->setTime(11, 25));
        $this->asDriver($driver)->postJson($this->resumeUrl($tour))->assertOk()->assertJsonPath('data.paused_s', 35 * 60);

        $this->assertSame(2, TourPause::count());
    }

    public function test_the_reason_is_required_and_must_be_one_of_the_offered(): void
    {
        [$tour, $driver] = $this->runningTour();

        $this->asDriver($driver)->postJson($this->pauseUrl($tour))->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->asDriver($driver)->postJson($this->pauseUrl($tour), ['reason' => 'paseo'])->assertUnprocessable()->assertJsonValidationErrors('reason');

        $this->assertSame(0, TourPause::count());
    }

    public function test_a_finished_tour_cannot_be_paused_or_resumed(): void
    {
        [$programming, $driver] = $this->scheduledFor();
        $this->attend($programming);
        $tour = $this->finishedTourOf($programming);

        $this->asDriver($driver)->postJson($this->pauseUrl($tour), ['reason' => 'almuerzo'])
            ->assertUnprocessable()->assertJsonPath('message', 'El recorrido ya fue finalizado.');
        $this->asDriver($driver)->postJson($this->resumeUrl($tour))
            ->assertUnprocessable()->assertJsonPath('message', 'El recorrido ya fue finalizado.');
    }

    public function test_another_drivers_tour_answers_as_if_it_did_not_exist(): void
    {
        [$tour] = $this->runningTour();

        $this->asDriver($this->driver())->postJson($this->pauseUrl($tour), ['reason' => 'almuerzo'])->assertNotFound();
        $this->asDriver($this->driver())->postJson($this->resumeUrl($tour))->assertNotFound();
    }

    public function test_finishing_a_paused_tour_closes_the_pause(): void
    {
        [$tour, $driver] = $this->runningTour();
        $this->travelTo(now()->setTime(12, 0));
        $this->asDriver($driver)->postJson($this->pauseUrl($tour), ['reason' => 'almuerzo'])->assertCreated();

        $this->travelTo(now()->setTime(12, 40));
        $this->asDriver($driver)->postJson("/api/v1/tours/{$tour->id}/finish", ['observation' => 'Listo'])
            ->assertOk()->assertJsonPath('data.paused_at', null)->assertJsonPath('data.paused_s', 40 * 60);

        $this->assertNotNull(TourPause::first()->ended_at);
    }

    public function test_today_and_active_report_the_pause_in_course(): void
    {
        [$tour, $driver] = $this->runningTour();
        $this->travelTo(now()->setTime(9, 0));
        $this->asDriver($driver)->postJson($this->pauseUrl($tour), ['reason' => 'averia'])->assertCreated();

        // La app retoma el recorrido al abrirse: tiene que saber que sigue en pausa.
        $this->asDriver($driver)->getJson('/api/v1/programmings/today')
            ->assertOk()
            ->assertJsonPath('data.tour.pause_reason', 'averia')
            ->assertJsonPath('data.tour.paused_at', '2027-03-01T09:00:00-05:00');

        $this->asDriver($driver)->getJson('/api/v1/tours/active')
            ->assertOk()->assertJsonPath('data.pause_reason', 'averia');
    }

    public function test_the_tour_reports_how_many_incidents_were_reported(): void
    {
        [$tour, $driver] = $this->runningTour();
        $tour->incidents()->create(['type' => 'otro', 'reported_at' => '2027-03-01 08:00:00']);
        $tour->incidents()->create(['type' => 'accidente', 'reported_at' => '2027-03-01 08:30:00']);

        $this->asDriver($driver)->getJson('/api/v1/programmings/today')->assertOk()->assertJsonPath('data.tour.incidents_count', 2);
        $this->asDriver($driver)->getJson('/api/v1/tours/active')->assertOk()->assertJsonPath('data.incidents_count', 2);
    }

    public function test_the_detail_has_the_pauses_and_the_moving_time(): void
    {
        [$programming, $driver] = $this->scheduledFor();
        $this->attend($programming);
        $tour = $this->finishedTourOf($programming, ['started_at' => '2027-03-01 06:00:00', 'finished_at' => '2027-03-01 14:00:00']);
        $tour->pauses()->create(['reason' => 'almuerzo', 'started_at' => '2027-03-01 11:00:00', 'ended_at' => '2027-03-01 11:45:00']);
        $tour->pauses()->create(['reason' => 'averia', 'started_at' => '2027-03-01 12:30:00', 'ended_at' => '2027-03-01 12:45:00']);

        $this->asDriver($driver)->getJson("/api/v1/tours/{$tour->id}")
            ->assertOk()
            ->assertJsonPath('data.duration_s', 8 * 3600)
            ->assertJsonPath('data.paused_s', 60 * 60)
            ->assertJsonPath('data.moving_s', 7 * 3600)
            ->assertJsonCount(2, 'data.pauses')
            ->assertJsonPath('data.pauses.0.reason', 'almuerzo')
            ->assertJsonPath('data.pauses.0.reason_label', 'Almuerzo o descanso')
            ->assertJsonPath('data.pauses.0.seconds', 45 * 60)
            ->assertJsonPath('data.pauses.1.reason_label', 'Avería del vehículo');
    }
}
