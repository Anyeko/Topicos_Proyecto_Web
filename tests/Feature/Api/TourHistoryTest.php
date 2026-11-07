<?php

namespace Tests\Feature\Api;

use App\Models\Programming;
use App\Models\Tour;
use App\Models\TourPoint;

class TourHistoryTest extends ApiTestCase
{
    /** Un recorrido finalizado del conductor del grupo, de la fecha indicada. */
    private function done($group, string $date, array $tour = []): Tour
    {
        return $this->finishedTourOf($this->programming($group, $date), $tour);
    }

    // ---- Historial ---------------------------------------------------------------------------------------------------

    public function test_the_history_lists_the_finished_tours_of_a_month_with_their_totals(): void
    {
        $group = $this->group();
        $a = $this->done($group, '2027-03-01', ['distance_m' => 30000]);
        $b = $this->done($group, '2027-03-03', ['distance_m' => 4500, 'started_at' => '2027-03-03 07:00:00', 'finished_at' => '2027-03-03 09:30:00']);
        $this->done($group, '2027-02-26');                        // otro mes
        $this->programming($group, '2027-03-05');                  // pendiente: no es un recorrido
        $this->tourOf($this->programming($group, '2027-03-08'));   // en curso: todavía no está en el historial

        $this->asDriver($group->driver)->getJson('/api/v1/tours?month=2027-03')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            // Del más reciente al más antiguo.
            ->assertJsonPath('data.0.id', $b->id)
            ->assertJsonPath('data.0.date', '2027-03-03')
            ->assertJsonPath('data.0.zone.name', $group->zone->name)
            ->assertJsonPath('data.0.vehicle.plate', $group->vehicle->plate)
            ->assertJsonPath('data.0.distance_m', 4500)
            ->assertJsonPath('data.0.duration_s', 2 * 3600 + 30 * 60)
            ->assertJsonPath('data.0.status', 'completado')
            ->assertJsonPath('data.1.id', $a->id)
            ->assertJsonPath('data.1.duration_s', 7 * 3600 + 50 * 60)
            ->assertJsonPath('summary', ['tours' => 2, 'seconds' => 2 * 3600 + 30 * 60 + 7 * 3600 + 50 * 60, 'distance_m' => 34500]);
    }

    public function test_the_month_is_the_current_one_by_default_and_an_empty_month_has_zero_totals(): void
    {
        $group = $this->group();
        $this->done($group, '2027-03-01');
        $this->done($group, '2027-02-26');
        $this->asDriver($group->driver);

        $this->getJson('/api/v1/tours')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/tours?month=2027-01')->assertOk()
            ->assertExactJson(['data' => [], 'summary' => ['tours' => 0, 'seconds' => 0, 'distance_m' => 0]]);
    }

    public function test_the_month_belongs_to_the_day_of_the_programming(): void
    {
        // Turno de noche del 28 de febrero que termina el 1 de marzo de madrugada: es del mes de febrero.
        $group = $this->group();
        $tour = $this->done($group, '2027-02-28', ['started_at' => '2027-02-28 22:05:00', 'finished_at' => '2027-03-01 05:50:00']);
        $this->asDriver($group->driver);

        $this->getJson('/api/v1/tours?month=2027-02')->assertJsonPath('data.0.id', $tour->id);
        $this->getJson('/api/v1/tours?month=2027-03')->assertJsonCount(0, 'data');
    }

    public function test_the_history_only_has_the_tours_of_the_driver(): void
    {
        $group = $this->group();
        $mine = $this->done($group, '2027-03-01');
        $this->done($this->group(['driver_id' => $this->driver()->id]), '2027-03-02');

        $this->asDriver($group->driver)->getJson('/api/v1/tours?month=2027-03')
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
    }

    public function test_the_month_must_have_the_year_and_month_format(): void
    {
        $this->asDriver($this->driver());

        foreach (['2027-3', '03-2027', 'marzo', '2027-13'] as $month) {
            $this->getJson("/api/v1/tours?month={$month}")->assertStatus(422)->assertJsonValidationErrors('month');
        }
    }

    // ---- Detalle -----------------------------------------------------------------------------------------------------

    public function test_the_detail_has_the_crew_the_observation_and_the_route_in_order(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, '2027-03-01');
        $tour = $this->finishedTourOf($programming, ['distance_m' => 221, 'observation' => 'Tráfico intenso.']);
        // Se guardan fuera de orden; la ruta sale en el orden en que se capturaron.
        foreach ([['06:00:10', -79.8446], ['06:00:00', -79.8466], ['06:00:05', -79.8456]] as [$time, $lng]) {
            TourPoint::create(['tour_id' => $tour->id, 'latitude' => -6.7835, 'longitude' => $lng, 'accuracy' => 4.5, 'speed' => 7.5, 'recorded_at' => "2027-03-01 {$time}.500"]);
        }

        $response = $this->asDriver($group->driver)->getJson("/api/v1/tours/{$tour->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $tour->id)
            ->assertJsonPath('data.programming_id', $programming->id)
            ->assertJsonPath('data.date', '2027-03-01')
            ->assertJsonPath('data.status', 'completado')
            ->assertJsonPath('data.observation', 'Tráfico intenso.')
            ->assertJsonPath('data.distance_m', 221)
            ->assertJsonPath('data.duration_s', 7 * 3600 + 50 * 60)
            ->assertJsonPath('data.zone.name', $group->zone->name)
            ->assertJsonPath('data.vehicle.plate', $group->vehicle->plate)
            ->assertJsonPath('data.schedule.name', 'Mañana')
            ->assertJsonCount(2, 'data.crew')
            ->assertJsonPath('data.crew.0.role', 'driver')
            ->assertJsonPath('data.crew.0.you', true)
            ->assertJsonPath('data.crew.1.role', 'assistant')
            ->assertJsonPath('data.crew.1.you', false)
            ->assertJsonCount(3, 'data.points');

        $this->assertSame([-79.8466, -79.8456, -79.8446], array_column($response->json('data.points'), 'longitude'));
        $this->assertSame('2027-03-01T06:00:00-05:00', $response->json('data.points.0.recorded_at'));
        $this->assertEquals(4.5, $response->json('data.points.0.accuracy'));
        $this->assertEquals(7.5, $response->json('data.points.0.speed'));
    }

    public function test_the_detail_includes_the_zone_outline_to_draw_it_on_the_map(): void
    {
        $group = $this->group();
        $group->zone->coords()->delete(); // la fábrica ya dibuja un perímetro; aquí se usa uno conocido
        $group->zone->coords()->createMany([
            ['latitude' => -6.7800, 'longitude' => -79.8500, 'position' => 1],
            ['latitude' => -6.7800, 'longitude' => -79.8400, 'position' => 2],
            ['latitude' => -6.7900, 'longitude' => -79.8450, 'position' => 3],
        ]);
        $tour = $this->finishedTourOf($this->programming($group, '2027-03-01'));

        // El perímetro sale en el orden en que se dibujó y el listado (que no lo necesita) no lo trae.
        $this->asDriver($group->driver)->getJson("/api/v1/tours/{$tour->id}")
            ->assertOk()
            ->assertJsonPath('data.zone.polygon', [[-6.78, -79.85], [-6.78, -79.84], [-6.79, -79.845]]);

        $this->asDriver($group->driver)->getJson('/api/v1/tours?month=2027-03')
            ->assertOk()
            ->assertJsonMissingPath('data.0.zone.polygon');
    }

    public function test_the_detail_says_how_much_of_the_tour_was_inside_the_zone(): void
    {
        $group = $this->group();   // la zona de las pruebas es un triángulo cerca de (-6.758, -79.844)
        $tour = $this->finishedTourOf($this->programming($group, '2027-03-01'));
        $inside = [[-6.7570, -79.8448], [-6.7575, -79.8447], [-6.7580, -79.8449]];
        foreach ($inside as $i => [$lat, $lng]) {
            TourPoint::create(['tour_id' => $tour->id, 'latitude' => $lat, 'longitude' => $lng, 'recorded_at' => "2027-03-01 06:00:0{$i}"]);
        }
        // Un punto a unos 2,7 km de la zona.
        TourPoint::create(['tour_id' => $tour->id, 'latitude' => -6.7835, 'longitude' => -79.8466, 'recorded_at' => '2027-03-01 06:00:09']);

        $this->asDriver($group->driver)->getJson("/api/v1/tours/{$tour->id}")
            ->assertOk()->assertJsonPath('data.inside_zone_pct', 75);
    }

    public function test_a_point_a_few_metres_outside_the_edge_still_counts_as_inside(): void
    {
        $group = $this->group();
        $tour = $this->finishedTourOf($this->programming($group, '2027-03-01'));
        // El borde oeste de la zona está en la longitud -79,8450: 0,0003° (unos 33 m) al oeste está dentro de la holgura de 50 m.
        TourPoint::create(['tour_id' => $tour->id, 'latitude' => -6.7580, 'longitude' => -79.8453, 'recorded_at' => '2027-03-01 06:00:00']);
        // 0,0008° (unos 88 m) al oeste ya está fuera.
        TourPoint::create(['tour_id' => $tour->id, 'latitude' => -6.7580, 'longitude' => -79.8458, 'recorded_at' => '2027-03-01 06:00:05']);

        $this->asDriver($group->driver)->getJson("/api/v1/tours/{$tour->id}")
            ->assertOk()->assertJsonPath('data.inside_zone_pct', 50);
    }

    public function test_the_percentage_is_null_without_points_or_without_a_drawn_zone(): void
    {
        $group = $this->group();
        $tour = $this->finishedTourOf($this->programming($group, '2027-03-01'));

        $this->asDriver($group->driver)->getJson("/api/v1/tours/{$tour->id}")->assertOk()->assertJsonPath('data.inside_zone_pct', null);

        TourPoint::create(['tour_id' => $tour->id, 'latitude' => -6.7570, 'longitude' => -79.8448, 'recorded_at' => '2027-03-01 06:00:00']);
        $group->zone->coords()->delete();

        $this->asDriver($group->driver)->getJson("/api/v1/tours/{$tour->id}")->assertOk()->assertJsonPath('data.inside_zone_pct', null);
    }

    public function test_the_detail_of_a_tour_in_progress_says_so(): void
    {
        [$programming, $driver] = $this->scheduledFor();
        $tour = $this->tourOf($programming);

        $this->asDriver($driver)->getJson("/api/v1/tours/{$tour->id}")
            ->assertOk()->assertJsonPath('data.status', 'en_curso')->assertJsonPath('data.finished_at', null)->assertJsonPath('data.duration_s', 0);
    }

    public function test_the_detail_of_another_drivers_tour_answers_as_if_it_did_not_exist(): void
    {
        $tour = $this->done($this->group(), '2027-03-01');

        $this->asDriver($this->driver());
        $this->getJson("/api/v1/tours/{$tour->id}")->assertNotFound()->assertJsonPath('message', 'No se encontró lo que busca.');
        $this->getJson('/api/v1/tours/999999')->assertNotFound();
    }

    // ---- En curso ----------------------------------------------------------------------------------------------------

    public function test_the_active_tour_is_the_one_started_and_not_finished(): void
    {
        $group = $this->group();
        $this->done($group, '2027-02-26');
        $running = $this->tourOf($this->programming($group, self::MONDAY));

        $this->asDriver($group->driver)->getJson('/api/v1/tours/active')
            ->assertOk()->assertJsonPath('data.id', $running->id)->assertJsonPath('data.finished_at', null);
    }

    public function test_without_a_tour_in_progress_the_active_tour_is_null(): void
    {
        $group = $this->group();
        $this->done($group, '2027-02-26');

        $this->asDriver($group->driver)->getJson('/api/v1/tours/active')->assertOk()->assertExactJson(['data' => null]);
    }

    public function test_the_active_tour_is_only_the_drivers_own(): void
    {
        [$programming] = $this->scheduledFor();
        $this->tourOf($programming);

        $this->asDriver($this->driver())->getJson('/api/v1/tours/active')->assertOk()->assertExactJson(['data' => null]);
    }

    public function test_only_numeric_ids_are_accepted_in_tour_addresses(): void
    {
        $this->asDriver($this->driver());

        $this->getJson('/api/v1/tours/abc')->assertNotFound();
        $this->postJson('/api/v1/tours/abc/finish', ['observation' => 'x'])->assertNotFound();
        $this->assertSame(0, Programming::count());
    }
}
