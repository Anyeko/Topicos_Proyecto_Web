<?php

namespace Tests\Feature\Api;

use App\Models\Citizen;
use App\Models\Programming;
use App\Models\Tour;
use App\Models\TourPoint;
use App\Models\TourRating;
use App\Models\Zone;
use Laravel\Sanctum\Sanctum;

/**
 * Lo que hace el ciudadano en la app: ver las programaciones de SU zona (por turno, no por hora), seguir el recorrido en vivo o pasado y
 * calificar el servicio cuando termina. Un ciudadano nunca ve lo de otra zona.
 *
 * «Hoy» es el lunes 1 de marzo de 2027 a las 06:00 (hora de Lima).
 */
class CitizenApiTest extends ApiTestCase
{
    private function asCitizen(Citizen $citizen): static
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($citizen, ['citizen']);

        return $this;
    }

    /** Un ciudadano que vive en la zona del grupo. */
    private function neighbor($group, array $overrides = []): Citizen
    {
        return Citizen::factory()->create(array_merge(['zone_id' => $group->zone_id], $overrides));
    }

    /** Un grupo de otra zona (con su propio vehículo y su personal). */
    private function otherZoneGroup(string $name = 'Zona Sur')
    {
        return $this->group(['zone_id' => $this->zone($name)->id, 'vehicle_id' => $this->vehicle()->id]);
    }

    private function point(Tour $tour, float $lat, float $lng, string $time): TourPoint
    {
        return TourPoint::create(['tour_id' => $tour->id, 'latitude' => $lat, 'longitude' => $lng, 'recorded_at' => self::MONDAY . ' ' . $time]);
    }

    // ---- Perfil y zona ---------------------------------------------------------------------------------------------------

    public function test_the_profile_shows_the_citizen_with_the_zone(): void
    {
        $group = $this->group();
        $citizen = $this->neighbor($group, ['name' => 'Rosa', 'lastname' => 'Díaz', 'dni' => '45678901']);
        $group->zone->update(['description' => 'Comprende los sectores A y B']);

        $this->asCitizen($citizen)->getJson('/api/v1/citizen/me')->assertOk()
            ->assertJsonPath('data.full_name', 'Rosa Díaz')
            ->assertJsonPath('data.dni', '45678901')
            ->assertJsonPath('data.zone.id', $group->zone_id)
            ->assertJsonPath('data.zone.description', 'Comprende los sectores A y B');
    }

    public function test_the_citizen_can_change_the_zone_where_they_live(): void
    {
        $group = $this->group();
        $south = $this->zone('Zona Sur');
        $citizen = $this->neighbor($group);

        $this->asCitizen($citizen)->patchJson('/api/v1/citizen/me', ['zone_id' => $south->id])
            ->assertOk()->assertJsonPath('data.zone.name', 'Zona Sur');

        $this->assertSame($south->id, $citizen->fresh()->zone_id);
    }

    public function test_the_zone_can_also_be_changed_with_post_because_the_iis_server_only_passes_get_head_and_post_to_php(): void
    {
        $group = $this->group();
        $south = $this->zone('Zona Sur');
        $citizen = $this->neighbor($group);

        $this->asCitizen($citizen)->postJson('/api/v1/citizen/me', ['zone_id' => $south->id])
            ->assertOk()->assertJsonPath('data.zone.name', 'Zona Sur');

        $this->assertSame($south->id, $citizen->fresh()->zone_id);
        $this->postJson('/api/v1/citizen/me', ['zone_id' => 99999])->assertStatus(422)->assertJsonValidationErrors('zone_id');
    }

    public function test_the_zone_and_the_names_are_validated_when_changing_the_profile(): void
    {
        $group = $this->group();
        $inactive = $this->zone('Zona cerrada', false);
        $citizen = $this->neighbor($group);
        $this->asCitizen($citizen);

        $this->patchJson('/api/v1/citizen/me', ['zone_id' => $inactive->id])->assertStatus(422)->assertJsonValidationErrors('zone_id');
        $this->patchJson('/api/v1/citizen/me', ['zone_id' => 99999])->assertStatus(422)->assertJsonValidationErrors('zone_id');
        $this->patchJson('/api/v1/citizen/me', ['name' => 'Rosa 3'])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->patchJson('/api/v1/citizen/me', ['name' => ' Rosa   Elena '])->assertOk()->assertJsonPath('data.name', 'Rosa Elena');

        // El DNI y el correo no se cambian desde la app.
        $this->patchJson('/api/v1/citizen/me', ['dni' => '99999999', 'email' => 'otro@correo.com'])->assertOk();
        $this->assertNotSame('99999999', $citizen->fresh()->dni);
        $this->assertNotSame('otro@correo.com', $citizen->fresh()->email);
        $this->assertSame($group->zone_id, $citizen->fresh()->zone_id);
    }

    public function test_a_citizen_without_a_zone_is_asked_to_choose_one(): void
    {
        $this->group();
        $citizen = Citizen::factory()->create(['zone_id' => null]);
        $this->asCitizen($citizen);

        $this->getJson('/api/v1/citizen/me')->assertOk()->assertJsonPath('data.zone', null);

        $message = 'Elija la zona donde vive para ver sus programaciones.';
        $this->getJson('/api/v1/citizen/programmings')->assertStatus(422)->assertJsonPath('message', $message);
        $this->getJson('/api/v1/citizen/programmings/1')->assertStatus(422)->assertJsonPath('message', $message);
        $this->getJson('/api/v1/citizen/tours')->assertStatus(422)->assertJsonPath('message', $message);
        $this->getJson('/api/v1/citizen/tours/1')->assertStatus(422);
        $this->postJson('/api/v1/citizen/tours/1/rating', ['stars' => 5])->assertStatus(422);
    }

    public function test_deleting_a_zone_leaves_its_citizens_without_zone(): void
    {
        $group = $this->group();
        $zone = $this->zone('Zona que se borra');
        $citizen = Citizen::factory()->create(['zone_id' => $zone->id]);

        $zone->delete();

        $this->assertNull($citizen->fresh()->zone_id);
        $this->assertNotNull(Zone::find($group->zone_id));
    }

    // ---- Programaciones de mi zona ------------------------------------------------------------------------------------------

    public function test_the_citizen_sees_only_the_programmings_of_the_zone_where_they_live(): void
    {
        $mine = $this->group();
        $other = $this->otherZoneGroup();
        $a = $this->programming($mine, '2027-03-01');
        $b = $this->programming($mine, '2027-03-03');
        $this->programming($mine, '2027-04-02');            // otro mes
        $this->programming($other, '2027-03-02');           // otra zona

        $this->asCitizen($this->neighbor($mine))->getJson('/api/v1/citizen/programmings?month=2027-03')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $a->id)
            ->assertJsonPath('data.0.date', '2027-03-01')
            ->assertJsonPath('data.0.status', 'programado')
            ->assertJsonPath('data.0.zone.name', $mine->zone->name)
            ->assertJsonPath('data.0.tour', null)
            ->assertJsonPath('data.1.id', $b->id);
    }

    public function test_the_turn_is_a_range_and_not_an_exact_time(): void
    {
        $group = $this->group();
        $this->programming($group, '2027-03-01');

        $response = $this->asCitizen($this->neighbor($group))->getJson('/api/v1/citizen/programmings?month=2027-03')->assertOk();

        $response->assertJsonPath('data.0.schedule.name', $group->schedule->name)
            ->assertJsonPath('data.0.schedule.start', '04:00')
            ->assertJsonPath('data.0.schedule.end', '12:00');
        // Nada de «pasará a las 7:15»: el camión no pasa a una hora exacta.
        $this->assertArrayNotHasKey('time', $response->json('data.0'));
        // El listado no trae el personal ni el vehículo (eso es del detalle).
        $this->assertArrayNotHasKey('driver', $response->json('data.0'));
        $this->assertArrayNotHasKey('vehicle', $response->json('data.0'));
    }

    public function test_the_month_is_the_current_one_by_default_and_must_be_valid(): void
    {
        $group = $this->group();
        $this->programming($group, '2027-03-01');
        $this->programming($group, '2027-04-05');
        $this->asCitizen($this->neighbor($group));

        $this->getJson('/api/v1/citizen/programmings')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.date', '2027-03-01');
        $this->getJson('/api/v1/citizen/programmings?month=2027-04')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.date', '2027-04-05');
        $this->getJson('/api/v1/citizen/programmings?month=2027-05')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/citizen/programmings?month=marzo')->assertStatus(422)->assertJsonValidationErrors('month');
    }

    public function test_each_programming_says_how_its_tour_is_going(): void
    {
        $group = $this->group();
        $notStarted = $this->programming($group, '2027-03-01');
        $running = $this->tourOf($this->programming($group, '2027-03-03'));
        $paused = $this->tourOf($this->programming($group, '2027-03-05'));
        $paused->pauses()->create(['reason' => 'almuerzo', 'started_at' => '2027-03-05 09:00:00']);
        $done = $this->finishedTourOf($this->programming($group, '2027-03-08'));

        $rows = collect($this->asCitizen($this->neighbor($group))->getJson('/api/v1/citizen/programmings?month=2027-03')->assertOk()->json('data'))
            ->keyBy('date');

        $this->assertNull($rows['2027-03-01']['tour']);
        $this->assertSame('running', $rows['2027-03-03']['tour']['state']);
        $this->assertSame($running->id, $rows['2027-03-03']['tour']['id']);
        $this->assertSame('paused', $rows['2027-03-05']['tour']['state']);
        $this->assertSame('finished', $rows['2027-03-08']['tour']['state']);
        $this->assertSame($done->id, $rows['2027-03-08']['tour']['id']);
        $this->assertNotNull($rows['2027-03-08']['tour']['finished_at']);
        $this->assertSame($notStarted->id, $rows['2027-03-01']['id']);
    }

    public function test_the_detail_of_a_programming_has_the_vehicle_the_crew_and_the_zone_outline(): void
    {
        $group = $this->group();
        $group->driver->update(['name' => 'Juan', 'lastname' => 'Pérez']);
        $group->assistants->first()->update(['name' => 'Carlos', 'lastname' => 'López']);
        $group->zone->update(['description' => 'Comprende los sectores A, B, C y D']);
        $programming = $this->programming($group, '2027-03-01');

        $this->asCitizen($this->neighbor($group))->getJson("/api/v1/citizen/programmings/{$programming->id}")->assertOk()
            ->assertJsonPath('data.id', $programming->id)
            ->assertJsonPath('data.zone.name', $group->zone->name)
            ->assertJsonPath('data.zone.description', 'Comprende los sectores A, B, C y D')
            ->assertJsonCount(3, 'data.zone.polygon')
            ->assertJsonPath('data.vehicle.plate', $group->vehicle->plate)
            ->assertJsonPath('data.schedule.start', '04:00');
    }

    public function test_the_detail_does_not_give_the_names_of_the_driver_or_the_assistants(): void
    {
        $group = $this->group();
        $group->driver->update(['name' => 'Juan', 'lastname' => 'Pérez']);
        $group->assistants->first()->update(['name' => 'Carlos', 'lastname' => 'López']);
        $programming = $this->programming($group, '2027-03-01');

        $response = $this->asCitizen($this->neighbor($group))->getJson("/api/v1/citizen/programmings/{$programming->id}")->assertOk();

        $this->assertArrayNotHasKey('driver', $response->json('data'));
        $this->assertArrayNotHasKey('assistants', $response->json('data'));
        $this->assertStringNotContainsString('Pérez', $response->getContent());
        $this->assertStringNotContainsString('López', $response->getContent());
    }

    public function test_a_programming_of_another_zone_answers_as_if_it_did_not_exist(): void
    {
        $mine = $this->group();
        $other = $this->otherZoneGroup();
        $foreign = $this->programming($other, '2027-03-02');

        $this->asCitizen($this->neighbor($mine))->getJson("/api/v1/citizen/programmings/{$foreign->id}")
            ->assertNotFound()->assertJsonPath('message', 'No se encontró lo que busca.');
        $this->getJson('/api/v1/citizen/programmings/999999')->assertNotFound();
    }

    // ---- Seguir el recorrido (en vivo o pasado) -------------------------------------------------------------------------------

    public function test_a_running_tour_gives_the_current_position_of_the_truck_and_never_its_route(): void
    {
        $group = $this->group();
        $tour = $this->tourOf($this->programming($group));
        $this->point($tour, -6.7590, -79.8440, '06:15:00');
        $this->point($tour, -6.7580, -79.8430, '06:20:00');
        $this->point($tour, -6.7570, -79.8420, '06:25:00');

        $response = $this->asCitizen($this->neighbor($group))->getJson("/api/v1/citizen/tours/{$tour->id}")->assertOk()
            ->assertJsonPath('data.id', $tour->id)
            ->assertJsonPath('data.state', 'running')
            ->assertJsonPath('data.zone.name', $group->zone->name)
            ->assertJsonCount(3, 'data.zone.polygon')
            ->assertJsonPath('data.vehicle.plate', $group->vehicle->plate)
            // Solo dónde está ahora: la ruta que hizo no se entrega (mil vecinos mirando el mismo camión saturarían el servidor).
            ->assertJsonCount(0, 'data.points')
            ->assertJsonPath('data.position.latitude', -6.757)
            ->assertJsonPath('data.position.longitude', -79.842)
            ->assertJsonPath('data.has_more', false)
            // Un recorrido en curso todavía no tiene distancia ni se puede calificar.
            ->assertJsonPath('data.distance_m', null)
            ->assertJsonPath('data.can_rate', false)
            ->assertJsonPath('data.rating.count', 0)
            ->assertJsonPath('data.rating.average', null)
            ->assertJsonPath('data.rating.mine', null);

        // Ni siquiera pidiendo «después del punto 0» (como la primera vez) se obtiene la ruta de uno en vivo.
        $this->getJson("/api/v1/citizen/tours/{$tour->id}?after=0")->assertOk()->assertJsonCount(0, 'data.points');
        $this->assertSame(['latitude', 'longitude', 'recorded_at', 'speed_kmh'], array_keys($response->json('data.position')));
    }

    public function test_the_live_answer_is_shared_by_the_neighbors_for_a_few_seconds_without_touching_the_points(): void
    {
        $group = $this->group();
        $tour = $this->tourOf($this->programming($group));
        $this->point($tour, -6.7590, -79.8440, '06:15:00');
        $first = $this->asCitizen($this->neighbor($group))->getJson("/api/v1/citizen/tours/{$tour->id}")->assertOk()->json('data');

        // Llega otro punto, pero otro vecino que pregunta enseguida recibe la misma respuesta, sin consultar los puntos otra vez.
        $this->point($tour, -6.7570, -79.8420, '06:16:00');
        \Illuminate\Support\Facades\DB::enableQueryLog();
        $second = $this->asCitizen($this->neighbor($group))->getJson("/api/v1/citizen/tours/{$tour->id}")->assertOk()->json('data');
        $queries = collect(\Illuminate\Support\Facades\DB::getQueryLog())->pluck('query')->filter(fn (string $sql) => str_contains($sql, 'tourpoints'));
        \Illuminate\Support\Facades\DB::disableQueryLog();

        $this->assertSame($first['position'], $second['position']);
        $this->assertCount(0, $queries, 'Con la respuesta guardada no debe consultar los puntos.');

        // Pasados los segundos de la caché ya se ve la posición nueva.
        $this->travel(6)->seconds();
        $this->getJson("/api/v1/citizen/tours/{$tour->id}")->assertOk()->assertJsonPath('data.position.latitude', -6.757);
    }

    public function test_a_live_answer_that_is_saved_is_never_given_to_a_neighbor_of_another_zone(): void
    {
        $mine = $this->group();
        $tour = $this->tourOf($this->programming($mine));
        $this->point($tour, -6.7590, -79.8440, '06:15:00');
        $this->asCitizen($this->neighbor($mine))->getJson("/api/v1/citizen/tours/{$tour->id}")->assertOk();

        $foreign = $this->neighbor($this->otherZoneGroup());
        $this->asCitizen($foreign)->getJson("/api/v1/citizen/tours/{$tour->id}")->assertNotFound();
    }

    public function test_the_app_asks_only_for_the_new_points_of_a_finished_tour(): void
    {
        $group = $this->group();
        $tour = $this->finishedTourOf($this->programming($group));
        $first = $this->point($tour, -6.7590, -79.8440, '06:15:00');
        $second = $this->point($tour, -6.7580, -79.8430, '06:20:00');
        $this->asCitizen($this->neighbor($group));

        // Con «after» solo llegan los puntos posteriores, pero la última posición siempre viene.
        $this->getJson("/api/v1/citizen/tours/{$tour->id}?after={$first->id}")->assertOk()
            ->assertJsonCount(1, 'data.points')->assertJsonPath('data.points.0.id', $second->id)
            ->assertJsonPath('data.position.latitude', -6.758);

        $this->getJson("/api/v1/citizen/tours/{$tour->id}?after={$second->id}")->assertOk()
            ->assertJsonCount(0, 'data.points')->assertJsonPath('data.position.latitude', -6.758);

        $this->getJson("/api/v1/citizen/tours/{$tour->id}?after=abc")->assertStatus(422)->assertJsonValidationErrors('after');
    }

    public function test_a_tour_that_has_not_sent_a_point_yet_has_no_position(): void
    {
        $group = $this->group();
        $tour = $this->tourOf($this->programming($group));

        $this->asCitizen($this->neighbor($group))->getJson("/api/v1/citizen/tours/{$tour->id}")->assertOk()
            ->assertJsonPath('data.position', null)->assertJsonPath('data.signal_at', null)->assertJsonCount(0, 'data.points');
    }

    public function test_a_paused_tour_says_so(): void
    {
        $group = $this->group();
        $tour = $this->tourOf($this->programming($group));
        $tour->pauses()->create(['reason' => 'almuerzo', 'started_at' => now()->subMinutes(5)]);

        $this->asCitizen($this->neighbor($group))->getJson("/api/v1/citizen/tours/{$tour->id}")->assertOk()->assertJsonPath('data.state', 'paused');
    }

    public function test_a_stopped_truck_that_keeps_reporting_has_a_recent_last_signal(): void
    {
        $group = $this->group();
        $tour = $this->tourOf($this->programming($group));
        $this->point($tour, -6.7590, -79.8440, '06:00:00');
        // La app del conductor envió un lote hace unos segundos (el camión sigue en el mismo lugar y no se guardó otro punto).
        Tour::whereKey($tour->id)->update(['updated_at' => self::MONDAY . ' 06:00:20']);

        $data = $this->asCitizen($this->neighbor($group))->getJson("/api/v1/citizen/tours/{$tour->id}")->assertOk()->json('data');

        $this->assertStringContainsString('06:00:00', $data['position']['recorded_at']);
        $this->assertStringContainsString('06:00:20', $data['signal_at']);
    }

    public function test_the_elapsed_time_of_a_running_tour_is_counted_from_its_start(): void
    {
        $group = $this->group();
        $tour = $this->tourOf($this->programming($group), ['started_at' => self::MONDAY . ' 04:30:00']);

        // Son las 06:00: salió hace 1 h 30 min.
        $this->asCitizen($this->neighbor($group))->getJson("/api/v1/citizen/tours/{$tour->id}")->assertOk()->assertJsonPath('data.elapsed_s', 5400);
    }

    public function test_a_finished_tour_gives_its_whole_route_and_its_distance(): void
    {
        $group = $this->group();
        $tour = $this->finishedTourOf($this->programming($group), ['distance_m' => 8700]);
        $this->point($tour, -6.7590, -79.8440, '06:15:00');
        $this->point($tour, -6.7580, -79.8430, '06:20:00');

        $this->asCitizen($this->neighbor($group))->getJson("/api/v1/citizen/tours/{$tour->id}")->assertOk()
            ->assertJsonPath('data.state', 'finished')
            ->assertJsonPath('data.distance_m', 8700)
            ->assertJsonPath('data.can_rate', true)
            ->assertJsonCount(2, 'data.points')
            ->assertJsonPath('data.elapsed_s', 7 * 3600 + 50 * 60);
    }

    public function test_the_tour_does_not_give_the_names_of_the_crew(): void
    {
        $group = $this->group();
        $group->driver->update(['name' => 'Juan', 'lastname' => 'Pérez']);
        $group->assistants->first()->update(['name' => 'Carlos', 'lastname' => 'López']);
        $tour = $this->tourOf($this->programming($group));

        $response = $this->asCitizen($this->neighbor($group))->getJson("/api/v1/citizen/tours/{$tour->id}")->assertOk();
        $json = $response->json('data');

        $this->assertArrayNotHasKey('driver', $json);
        $this->assertArrayNotHasKey('assistants', $json);
        $this->assertStringNotContainsString('Pérez', $response->getContent());
        $this->assertStringNotContainsString('López', $response->getContent());
        // No se ve la observación del conductor ni sus incidencias: eso es de la municipalidad.
        $this->assertArrayNotHasKey('observation', $json);
        $this->assertArrayNotHasKey('incidents', $json);
    }

    public function test_a_tour_of_another_zone_answers_as_if_it_did_not_exist(): void
    {
        $mine = $this->group();
        $other = $this->otherZoneGroup();
        $foreign = $this->tourOf($this->programming($other, '2027-03-02'));
        $this->asCitizen($this->neighbor($mine));

        $this->getJson("/api/v1/citizen/tours/{$foreign->id}")->assertNotFound();
        $this->postJson("/api/v1/citizen/tours/{$foreign->id}/rating", ['stars' => 5])->assertNotFound();
        $this->getJson('/api/v1/citizen/tours/999999')->assertNotFound();
    }

    // ---- Historial ------------------------------------------------------------------------------------------------------------

    public function test_the_history_lists_the_finished_tours_of_the_zone_with_their_rating(): void
    {
        $mine = $this->group();
        $other = $this->otherZoneGroup();
        $a = $this->finishedTourOf($this->programming($mine, '2027-03-01'), ['distance_m' => 30000]);
        $b = $this->finishedTourOf($this->programming($mine, '2027-03-03'), ['distance_m' => 4500]);
        $this->finishedTourOf($this->programming($mine, '2027-04-05'));             // otro mes
        $this->tourOf($this->programming($mine, '2027-03-05'));                      // en curso: no es historial
        $this->programming($mine, '2027-03-08');                                     // sin recorrido
        $this->finishedTourOf($this->programming($other, '2027-03-02'));             // otra zona

        $viewer = $this->neighbor($mine);
        foreach ([5, 4, 4] as $stars) {
            TourRating::create(['tour_id' => $a->id, 'citizen_id' => $this->neighbor($mine)->id, 'stars' => $stars]);
        }
        TourRating::create(['tour_id' => $a->id, 'citizen_id' => $viewer->id, 'stars' => 3, 'comment' => 'Llegó tarde.']);

        $response = $this->asCitizen($viewer)->getJson('/api/v1/citizen/tours?month=2027-03')->assertOk()->assertJsonCount(2, 'data');

        // Del más reciente al más antiguo.
        $response->assertJsonPath('data.0.id', $b->id)
            ->assertJsonPath('data.0.date', '2027-03-03')
            ->assertJsonPath('data.0.zone.name', $mine->zone->name)
            ->assertJsonPath('data.0.schedule.name', $mine->schedule->name)
            ->assertJsonPath('data.0.vehicle.plate', $mine->vehicle->plate)
            ->assertJsonPath('data.0.distance_m', 4500)
            // Sin calificaciones todavía.
            ->assertJsonPath('data.0.rating.average', null)
            ->assertJsonPath('data.0.rating.count', 0)
            ->assertJsonPath('data.0.rating.mine', null)
            // Cuatro calificaciones: (5 + 4 + 4 + 3) / 4 = 4,0; la del propio ciudadano viene aparte.
            ->assertJsonPath('data.1.id', $a->id)
            ->assertJsonPath('data.1.rating.average', 4)
            ->assertJsonPath('data.1.rating.count', 4)
            ->assertJsonPath('data.1.rating.mine.stars', 3)
            ->assertJsonPath('data.1.rating.mine.comment', 'Llegó tarde.');
    }

    public function test_the_history_month_is_validated_and_defaults_to_the_current_one(): void
    {
        $group = $this->group();
        $this->finishedTourOf($this->programming($group, '2027-03-01'));
        $this->finishedTourOf($this->programming($group, '2027-02-26'));
        $this->asCitizen($this->neighbor($group));

        $this->getJson('/api/v1/citizen/tours')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/citizen/tours?month=2027-02')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/citizen/tours?month=febrero')->assertStatus(422)->assertJsonValidationErrors('month');
    }

    // ---- Calificar el servicio ----------------------------------------------------------------------------------------------------

    public function test_a_citizen_rates_a_finished_tour(): void
    {
        $group = $this->group();
        $tour = $this->finishedTourOf($this->programming($group));
        $citizen = $this->neighbor($group);

        $this->asCitizen($citizen)->postJson("/api/v1/citizen/tours/{$tour->id}/rating", ['stars' => 4, 'comment' => '  Buen servicio, llegaron a tiempo. '])
            ->assertCreated()
            ->assertJsonPath('data.average', 4)
            ->assertJsonPath('data.count', 1)
            ->assertJsonPath('data.mine.stars', 4)
            ->assertJsonPath('data.mine.comment', 'Buen servicio, llegaron a tiempo.');

        $this->assertDatabaseHas('tour_ratings', ['tour_id' => $tour->id, 'citizen_id' => $citizen->id, 'stars' => 4]);

        // Y el seguimiento del recorrido ya la trae.
        $this->getJson("/api/v1/citizen/tours/{$tour->id}")->assertOk()->assertJsonPath('data.rating.mine.stars', 4);
    }

    public function test_rating_again_corrects_the_previous_rating(): void
    {
        $group = $this->group();
        $tour = $this->finishedTourOf($this->programming($group));
        $citizen = $this->neighbor($group);
        $this->asCitizen($citizen);

        $this->postJson("/api/v1/citizen/tours/{$tour->id}/rating", ['stars' => 2, 'comment' => 'No llegó.'])->assertCreated();
        $this->postJson("/api/v1/citizen/tours/{$tour->id}/rating", ['stars' => 5])
            ->assertOk()->assertJsonPath('data.count', 1)->assertJsonPath('data.average', 5)->assertJsonPath('data.mine.comment', null);

        $this->assertSame(1, TourRating::count());
    }

    public function test_the_average_counts_every_neighbor(): void
    {
        $group = $this->group();
        $tour = $this->finishedTourOf($this->programming($group));

        foreach ([5, 4, 3] as $stars) {
            $this->asCitizen($this->neighbor($group))->postJson("/api/v1/citizen/tours/{$tour->id}/rating", ['stars' => $stars])->assertCreated();
        }

        // (5 + 4 + 3) / 3 = 4,0; el último ciudadano ve su propia calificación.
        $this->getJson("/api/v1/citizen/tours/{$tour->id}")->assertOk()
            ->assertJsonPath('data.rating.average', 4)->assertJsonPath('data.rating.count', 3)->assertJsonPath('data.rating.mine.stars', 3);
    }

    public function test_the_average_is_rounded_to_one_decimal(): void
    {
        $group = $this->group();
        $tour = $this->finishedTourOf($this->programming($group));

        foreach ([5, 4, 4] as $stars) {
            TourRating::create(['tour_id' => $tour->id, 'citizen_id' => $this->neighbor($group)->id, 'stars' => $stars]);
        }

        // 13 / 3 = 4,33...
        $this->asCitizen($this->neighbor($group))->getJson("/api/v1/citizen/tours/{$tour->id}")->assertJsonPath('data.rating.average', 4.3);
    }

    public function test_the_rating_is_validated(): void
    {
        $group = $this->group();
        $tour = $this->finishedTourOf($this->programming($group));
        $this->asCitizen($this->neighbor($group));
        $url = "/api/v1/citizen/tours/{$tour->id}/rating";

        $this->postJson($url, [])->assertStatus(422)->assertJsonPath('errors.stars.0', 'Elija de 1 a 5 estrellas.');
        $this->postJson($url, ['stars' => 0])->assertStatus(422)->assertJsonValidationErrors('stars');
        $this->postJson($url, ['stars' => 6])->assertStatus(422)->assertJsonValidationErrors('stars');
        $this->postJson($url, ['stars' => 'muchas'])->assertStatus(422)->assertJsonValidationErrors('stars');
        $this->postJson($url, ['stars' => 3, 'comment' => str_repeat('a', 301)])->assertStatus(422)->assertJsonValidationErrors('comment');
        $this->postJson($url, ['stars' => 3, 'comment' => str_repeat('a', 300)])->assertCreated();

        $this->assertSame(1, TourRating::count());
    }

    public function test_a_blank_comment_is_stored_as_no_comment(): void
    {
        $group = $this->group();
        $tour = $this->finishedTourOf($this->programming($group));

        $this->asCitizen($this->neighbor($group))->postJson("/api/v1/citizen/tours/{$tour->id}/rating", ['stars' => 5, 'comment' => '   '])
            ->assertCreated()->assertJsonPath('data.mine.comment', null);
    }

    public function test_a_tour_that_has_not_finished_cannot_be_rated(): void
    {
        $group = $this->group();
        $tour = $this->tourOf($this->programming($group));

        $this->asCitizen($this->neighbor($group))->postJson("/api/v1/citizen/tours/{$tour->id}/rating", ['stars' => 5])
            ->assertStatus(422)->assertJsonPath('message', 'Solo puede calificar el servicio cuando el recorrido ya terminó.');

        $this->assertSame(0, TourRating::count());
    }

    public function test_deleting_a_citizen_or_a_tour_removes_their_ratings(): void
    {
        $group = $this->group();
        $tour = $this->finishedTourOf($this->programming($group));
        $one = $this->neighbor($group);
        $two = $this->neighbor($group);
        TourRating::create(['tour_id' => $tour->id, 'citizen_id' => $one->id, 'stars' => 5]);
        TourRating::create(['tour_id' => $tour->id, 'citizen_id' => $two->id, 'stars' => 4]);

        $one->delete();
        $this->assertSame(1, TourRating::count());

        $tour->delete();
        $this->assertSame(0, TourRating::count());
    }

    public function test_the_programming_status_is_not_changed_by_looking_at_it(): void
    {
        $group = $this->group();
        $programming = $this->programming($group);

        $this->asCitizen($this->neighbor($group))->getJson("/api/v1/citizen/programmings/{$programming->id}")->assertOk();

        $this->assertSame(Programming::SCHEDULED, $programming->fresh()->status);
    }
}
