<?php

namespace Tests\Feature\Api;

use App\Models\Tour;
use App\Models\TourPoint;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

/**
 * El ayudante entra a la misma app que el conductor pero solo consulta: ve las programaciones en las que va, el historial de los
 * recorridos de su cuadrilla y sigue el recorrido en vivo. No inicia, no envía la ruta, no pausa, no reporta ni finaliza (eso es del
 * conductor). Nunca ve lo de otra cuadrilla.
 *
 * «Hoy» es el lunes 1 de marzo de 2027 a las 06:00 (hora de Lima).
 */
class AssistantApiTest extends ApiTestCase
{
    private function asAssistant(User $assistant): static
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($assistant, ['assistant']);

        return $this;
    }

    /** Dos cuadrillas distintas: «mine» (con el ayudante que consulta) y «other». */
    private function crews(): array
    {
        $mine = $this->group();
        $other = $this->group(['vehicle_id' => $this->vehicle()->id]);

        return [$mine, $other, $mine->assistants->first()];
    }

    private function point(Tour $tour, float $lat, float $lng, string $time): TourPoint
    {
        return TourPoint::create(['tour_id' => $tour->id, 'latitude' => $lat, 'longitude' => $lng, 'recorded_at' => self::MONDAY . ' ' . $time]);
    }

    // ---- Programaciones ---------------------------------------------------------------------------------------------------------

    public function test_the_assistant_sees_only_the_programmings_where_they_go(): void
    {
        [$mine, $other, $assistant] = $this->crews();
        $a = $this->programming($mine, '2027-03-01');
        $b = $this->programming($mine, '2027-03-03');
        $this->programming($other, '2027-03-02');                // otra cuadrilla
        $this->programming($mine, '2027-02-26');                  // ya pasó
        $this->finishedTourOf($this->programming($mine, '2027-03-05'));   // finalizada

        $this->asAssistant($assistant)->getJson('/api/v1/programmings')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $a->id)
            ->assertJsonPath('data.1.id', $b->id);
    }

    public function test_the_assistant_never_gets_the_option_to_start_the_tour(): void
    {
        [$mine, , $assistant] = $this->crews();
        $programming = $this->programming($mine);
        // Todo el personal presente: el conductor sí podría iniciarla...
        $this->attend($programming);

        $this->asDriver($mine->driver)->getJson('/api/v1/programmings/today')->assertOk()->assertJsonPath('data.can_start', true);

        // ...el ayudante no.
        $this->asAssistant($assistant)->getJson('/api/v1/programmings/today')->assertOk()
            ->assertJsonPath('data.id', $programming->id)
            ->assertJsonPath('data.all_present', true)
            ->assertJsonPath('data.can_start', false)
            ->assertJsonPath('data.blocked_reason', 'Solo el conductor inicia el recorrido.');
        $this->getJson('/api/v1/programmings')->assertOk()->assertJsonPath('data.0.can_start', false);
    }

    public function test_the_assistant_sees_the_crew_and_the_attendance_of_today(): void
    {
        [$mine, , $assistant] = $this->crews();
        $programming = $this->programming($mine);
        $this->attend($programming, $mine->driver, '05:00');

        $response = $this->asAssistant($assistant)->getJson('/api/v1/programmings/today')->assertOk()->assertJsonCount(2, 'data.crew');

        $crew = collect($response->json('data.crew'))->keyBy('role');
        $this->assertSame('in', $crew['driver']['presence']['state']);
        $this->assertSame('none', $crew['assistant']['presence']['state']);
        $this->assertTrue($crew['assistant']['you']);
        $this->assertFalse($crew['driver']['you']);
        $response->assertJsonPath('data.zone.polygon.0', [-6.76, -79.845]);
    }

    public function test_today_gives_the_programming_of_the_tour_in_progress_of_the_crew(): void
    {
        [$mine, , $assistant] = $this->crews();
        // Un turno de noche que sigue después de la medianoche: la programación es de ayer pero su recorrido sigue en curso.
        $yesterday = $this->programming($mine, '2027-02-28');
        $tour = $this->tourOf($yesterday, ['started_at' => '2027-02-28 22:30:00']);

        $this->asAssistant($assistant)->getJson('/api/v1/programmings/today')->assertOk()
            ->assertJsonPath('data.id', $yesterday->id)
            ->assertJsonPath('data.tour.id', $tour->id);
    }

    public function test_today_is_empty_when_the_assistant_has_no_programming(): void
    {
        [, $other, $assistant] = $this->crews();
        $this->programming($other);

        $this->asAssistant($assistant)->getJson('/api/v1/programmings/today')->assertOk()->assertJson(['data' => null]);
    }

    // ---- Historial y detalle ----------------------------------------------------------------------------------------------------

    public function test_the_assistant_history_lists_the_finished_tours_of_their_crew(): void
    {
        [$mine, $other, $assistant] = $this->crews();
        $a = $this->finishedTourOf($this->programming($mine, '2027-03-01'), ['distance_m' => 30000]);
        $b = $this->finishedTourOf($this->programming($mine, '2027-03-03'), ['distance_m' => 4500]);
        $this->finishedTourOf($this->programming($other, '2027-03-02'));                // otra cuadrilla
        $this->finishedTourOf($this->programming($mine, '2027-02-26'));                  // otro mes
        $this->tourOf($this->programming($mine, '2027-03-08'));                          // en curso

        $this->asAssistant($assistant)->getJson('/api/v1/tours?month=2027-03')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $b->id)
            ->assertJsonPath('data.1.id', $a->id)
            ->assertJsonPath('summary.tours', 2)
            ->assertJsonPath('summary.distance_m', 34500);
    }

    public function test_the_assistant_opens_the_detail_of_a_tour_of_their_crew_only(): void
    {
        [$mine, $other, $assistant] = $this->crews();
        $tour = $this->finishedTourOf($this->programming($mine, '2027-03-01'));
        $foreign = $this->finishedTourOf($this->programming($other, '2027-03-02'));
        $this->point($tour, -6.7590, -79.8440, '06:15:00');

        $this->asAssistant($assistant)->getJson("/api/v1/tours/{$tour->id}")->assertOk()
            ->assertJsonPath('data.id', $tour->id)
            ->assertJsonCount(1, 'data.points')
            ->assertJsonPath('data.crew.1.you', true);

        $this->getJson("/api/v1/tours/{$foreign->id}")->assertNotFound()->assertJsonPath('message', 'No se encontró lo que busca.');
    }

    public function test_a_driver_still_sees_only_their_own_tours(): void
    {
        [$mine, $other] = $this->crews();
        $own = $this->finishedTourOf($this->programming($mine, '2027-03-01'));
        $foreign = $this->finishedTourOf($this->programming($other, '2027-03-02'));

        $this->asDriver($mine->driver)->getJson('/api/v1/tours?month=2027-03')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->id);
        $this->getJson("/api/v1/tours/{$own->id}")->assertOk();
        $this->getJson("/api/v1/tours/{$foreign->id}")->assertNotFound();
        $this->getJson("/api/v1/tours/{$foreign->id}/track")->assertNotFound();
    }

    // ---- Seguir el recorrido en vivo --------------------------------------------------------------------------------------------

    public function test_the_assistant_follows_the_tour_of_their_crew_live(): void
    {
        [$mine, , $assistant] = $this->crews();
        $tour = $this->tourOf($this->programming($mine));
        $first = $this->point($tour, -6.7590, -79.8440, '06:15:00');
        $second = $this->point($tour, -6.7580, -79.8430, '06:20:00');
        $this->asAssistant($assistant);

        $this->getJson("/api/v1/tours/{$tour->id}/track")->assertOk()
            ->assertJsonPath('data.state', 'running')
            ->assertJsonCount(2, 'data.points')
            ->assertJsonPath('data.position.latitude', -6.758)
            ->assertJsonPath('data.driver.name', $mine->driver->full_name)
            ->assertJsonCount(3, 'data.zone.polygon');

        // Solo lo nuevo.
        $this->getJson("/api/v1/tours/{$tour->id}/track?after={$first->id}")->assertOk()
            ->assertJsonCount(1, 'data.points')->assertJsonPath('data.points.0.id', $second->id);
        $this->getJson("/api/v1/tours/{$tour->id}/track?after=x")->assertStatus(422)->assertJsonValidationErrors('after');
    }

    public function test_the_live_follow_of_the_staff_has_no_citizen_ratings(): void
    {
        [$mine, , $assistant] = $this->crews();
        $tour = $this->finishedTourOf($this->programming($mine));

        $data = $this->asAssistant($assistant)->getJson("/api/v1/tours/{$tour->id}/track")->assertOk()->json('data');

        $this->assertArrayNotHasKey('rating', $data);
        $this->assertArrayNotHasKey('can_rate', $data);
    }

    public function test_the_assistant_cannot_follow_the_tour_of_another_crew(): void
    {
        [, $other, $assistant] = $this->crews();
        $foreign = $this->tourOf($this->programming($other));

        $this->asAssistant($assistant)->getJson("/api/v1/tours/{$foreign->id}/track")->assertNotFound();
        $this->getJson('/api/v1/tours/999999/track')->assertNotFound();
    }

    public function test_an_assistant_that_is_deactivated_is_rejected(): void
    {
        [$mine, , $assistant] = $this->crews();
        $this->programming($mine);
        $token = $assistant->createToken('app', ['assistant'])->plainTextToken;

        $assistant->update(['status' => false]);

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1/programmings')
            ->assertForbidden()->assertJsonPath('message', 'Su cuenta está inactiva. Consulte con la municipalidad.');
    }
}
