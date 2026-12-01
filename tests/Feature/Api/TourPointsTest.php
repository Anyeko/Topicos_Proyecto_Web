<?php

namespace Tests\Feature\Api;

use App\Models\Programming;
use App\Models\Tour;
use App\Models\TourPoint;
use App\Models\User;
use Carbon\Carbon;

class TourPointsTest extends ApiTestCase
{
    /** @return array{0: Tour, 1: User} un recorrido en curso y su conductor */
    private function runningTour(): array
    {
        [$programming, $driver] = $this->scheduledFor();
        $this->attend($programming);

        return [$this->tourOf($programming), $driver];
    }

    /**
     * Un punto a «$second» segundos de las 11:00 UTC. Cada instante queda en un lugar distinto (unos 5,5 m más al norte por segundo
     * de diferencia): el servidor no guarda los puntos en que el vehículo no se movió.
     */
    private function point(int $second = 0, array $overrides = []): array
    {
        return array_merge([
            'latitude' => -6.7835 + $second * 0.00005,
            'longitude' => -79.8466,
            'accuracy' => 5.5,
            'speed' => 8.25,
            'recorded_at' => Carbon::parse('2027-03-01T11:00:00.250Z')->addSeconds($second)->format('Y-m-d\TH:i:s.v\Z'),
        ], $overrides);
    }

    private function send(Tour $tour, array $points)
    {
        return $this->postJson("/api/v1/tours/{$tour->id}/points", ['points' => $points]);
    }

    public function test_the_app_sends_a_batch_of_points(): void
    {
        [$tour, $driver] = $this->runningTour();

        $this->asDriver($driver);
        $this->send($tour, [$this->point(0), $this->point(5), $this->point(10, ['accuracy' => null, 'speed' => null])])
            ->assertCreated()->assertExactJson(['stored' => 3]);

        $this->assertSame(3, TourPoint::where('tour_id', $tour->id)->count());

        $first = $tour->points()->first();
        $this->assertEqualsWithDelta(-6.7835, $first->latitude, 0.0000001);
        $this->assertEqualsWithDelta(-79.8466, $first->longitude, 0.0000001);
        $this->assertEqualsWithDelta(5.5, $first->accuracy, 0.0001);
        $this->assertEqualsWithDelta(8.25, $first->speed, 0.0001);
        // 11:00:00.250 UTC = 06:00:00.250 en Lima, con sus milisegundos.
        $this->assertSame('2027-03-01 06:00:00.250', $first->recorded_at->format('Y-m-d H:i:s.v'));
        $this->assertNull($tour->points()->get()->last()->accuracy);
    }

    public function test_retried_points_are_not_stored_twice(): void
    {
        [$tour, $driver] = $this->runningTour();
        $this->asDriver($driver);

        $this->send($tour, [$this->point(0), $this->point(5)])->assertCreated()->assertJson(['stored' => 2]);
        // La app reenvía el lote anterior junto con puntos nuevos.
        $this->send($tour, [$this->point(0), $this->point(5), $this->point(10)])->assertCreated()->assertJson(['stored' => 1]);
        // Y un punto repetido dentro del mismo lote.
        $this->send($tour, [$this->point(15), $this->point(15)])->assertCreated()->assertJson(['stored' => 1]);

        $this->assertSame(4, TourPoint::count());
    }

    // ---- Solo se guarda lo que cambia de lugar ---------------------------------------------------------------------------

    /** Un punto a «$meters» metros al norte de la posición de partida, «$second» segundos después de las 11:00 UTC. */
    private function at(float $meters, int $second, array $overrides = []): array
    {
        return $this->point($second, ['latitude' => -6.7835 + $meters / 111_320] + $overrides);
    }

    public function test_a_vehicle_that_stays_in_the_same_place_is_stored_only_once(): void
    {
        [$tour, $driver] = $this->runningTour();
        $this->asDriver($driver);

        // Parado: la misma coordenada cuatro veces y dos lecturas que «tiemblan» a uno y dos metros.
        $this->send($tour, [$this->at(0, 0), $this->at(0, 5), $this->at(0, 10), $this->at(1, 15), $this->at(0, 20), $this->at(2, 25)])
            ->assertCreated()->assertExactJson(['stored' => 1]);

        $this->assertSame(1, TourPoint::where('tour_id', $tour->id)->count());
    }

    public function test_the_next_point_is_stored_when_the_vehicle_moves_again(): void
    {
        [$tour, $driver] = $this->runningTour();
        $this->asDriver($driver);

        // Sale (se guarda), se detiene tres lecturas, avanza 20 m (se guarda) y vuelve al punto de partida (se guarda: cambió de lugar).
        $this->send($tour, [$this->at(0, 0), $this->at(0, 5), $this->at(0, 10), $this->at(0, 15), $this->at(20, 20), $this->at(20, 25), $this->at(0, 30)])
            ->assertCreated()->assertExactJson(['stored' => 3]);

        $this->assertEqualsWithDelta([0, 20, 0], $tour->points()->get()->map(fn (TourPoint $p) => round(($p->latitude + 6.7835) * 111_320))->all(), 0.001);
    }

    public function test_a_batch_is_compared_with_the_last_point_stored_by_the_previous_one(): void
    {
        [$tour, $driver] = $this->runningTour();
        $this->asDriver($driver);

        $this->send($tour, [$this->at(0, 0), $this->at(30, 5)])->assertCreated()->assertJson(['stored' => 2]);
        // Segundo lote: el camión sigue donde lo dejó el primero (dos lecturas) y luego se mueve.
        $this->send($tour, [$this->at(30, 10), $this->at(30, 15), $this->at(60, 20)])->assertCreated()->assertJson(['stored' => 1]);
        // Y un lote entero sin movimiento no guarda nada.
        $this->send($tour, [$this->at(60, 25), $this->at(60, 30)])->assertCreated()->assertJson(['stored' => 0]);

        $this->assertSame(3, TourPoint::where('tour_id', $tour->id)->count());
    }

    public function test_a_slow_advance_is_stored_as_soon_as_it_adds_up(): void
    {
        [$tour, $driver] = $this->runningTour();
        $this->asDriver($driver);

        // Dos metros por lectura: cada una se compara con el último punto GUARDADO, no con la lectura anterior. Si se comparara con la
        // anterior, un camión que avanza despacio no se registraría nunca.
        $withoutAccuracy = ['accuracy' => null, 'speed' => null];
        $this->send($tour, [
            $this->at(0, 0, $withoutAccuracy), $this->at(2, 5, $withoutAccuracy), $this->at(4, 10, $withoutAccuracy),
            $this->at(6, 15, $withoutAccuracy), $this->at(8, 20, $withoutAccuracy),
        ])->assertCreated()->assertExactJson(['stored' => 3]);
    }

    public function test_the_gps_noise_of_a_stopped_vehicle_is_not_stored_when_the_reading_declares_a_large_error(): void
    {
        [$tour, $driver] = $this->runningTour();
        $this->asDriver($driver);
        $noisy = ['accuracy' => 8.0, 'speed' => null];

        // Umbral con 8 m de error: 2,5 × 8 = 20 m. Lecturas que «caminan» 4, 9, 14 y 19 m no son movimiento; una a 25 m sí.
        $this->send($tour, [
            $this->at(0, 0, $noisy), $this->at(4, 5, $noisy), $this->at(9, 10, $noisy), $this->at(14, 15, $noisy), $this->at(19, 20, $noisy),
            $this->at(25, 25, $noisy),
        ])->assertCreated()->assertExactJson(['stored' => 2]);
    }

    public function test_a_reading_that_reports_the_vehicle_stopped_is_ignored_unless_the_position_jumps_far(): void
    {
        [$tour, $driver] = $this->runningTour();
        $this->asDriver($driver);
        $stopped = ['accuracy' => null, 'speed' => 0.2];

        // Sin precisión el umbral es 3 m: 10 m lo supera, pero la velocidad (0,2 m/s) dice que está parado y se descarta. Un salto de
        // 60 m (más de 50 m) no es ruido y se guarda aunque diga que está parado.
        $this->send($tour, [
            $this->at(0, 0, $stopped), $this->at(10, 5, $stopped), $this->at(18, 10, $stopped), $this->at(60, 15, $stopped),
        ])->assertCreated()->assertExactJson(['stored' => 2]);

        $this->assertEqualsWithDelta([0, 60], $tour->points()->get()->map(fn (TourPoint $p) => round(($p->latitude + 6.7835) * 111_320))->all(), 0.001);
    }

    public function test_the_threshold_grows_with_the_error_but_has_a_ceiling(): void
    {
        $this->assertEqualsWithDelta(3.0, \App\Support\RouteMetrics::threshold([]), 0.0001);
        $this->assertEqualsWithDelta(3.0, \App\Support\RouteMetrics::threshold(['accuracy' => 1.0]), 0.0001);
        $this->assertEqualsWithDelta(12.5, \App\Support\RouteMetrics::threshold(['accuracy' => 5.0]), 0.0001);
        $this->assertEqualsWithDelta(30.0, \App\Support\RouteMetrics::threshold(['accuracy' => 100.0]), 0.0001);

        $this->assertFalse(\App\Support\RouteMetrics::hasMoved(29.0, ['accuracy' => 100.0]));
        $this->assertTrue(\App\Support\RouteMetrics::hasMoved(31.0, ['accuracy' => 100.0]));
        $this->assertTrue(\App\Support\RouteMetrics::hasMoved(10.0, ['speed' => null]));
        $this->assertTrue(\App\Support\RouteMetrics::hasMoved(10.0, ['speed' => 3.0]));
        $this->assertFalse(\App\Support\RouteMetrics::hasMoved(10.0, ['speed' => 0.1]));
    }

    public function test_resending_a_batch_with_points_that_were_skipped_stores_nothing_new(): void
    {
        [$tour, $driver] = $this->runningTour();
        $this->asDriver($driver);
        $batch = [$this->at(0, 0), $this->at(0, 5), $this->at(25, 10), $this->at(25, 15), $this->at(50, 20)];

        $this->send($tour, $batch)->assertCreated()->assertJson(['stored' => 3]);
        // La app no recibió la respuesta y reenvía el mismo lote.
        $this->send($tour, $batch)->assertCreated()->assertJson(['stored' => 0]);

        $this->assertSame(3, TourPoint::where('tour_id', $tour->id)->count());
    }

    public function test_a_late_point_is_compared_with_the_point_that_comes_before_it_in_time(): void
    {
        [$tour, $driver] = $this->runningTour();
        $this->asDriver($driver);

        $this->send($tour, [$this->at(0, 0), $this->at(100, 20)])->assertCreated()->assertJson(['stored' => 2]);
        // Llegan tarde dos lecturas de entre medio: la primera sigue en el punto de partida, la segunda ya está lejos de él.
        $this->send($tour, [$this->at(1, 5)])->assertCreated()->assertJson(['stored' => 0]);
        $this->send($tour, [$this->at(50, 10)])->assertCreated()->assertJson(['stored' => 1]);

        $this->assertSame(3, TourPoint::where('tour_id', $tour->id)->count());
    }

    public function test_a_batch_without_movement_still_counts_as_a_sign_of_life_of_the_app(): void
    {
        [$tour, $driver] = $this->runningTour();
        $this->asDriver($driver);

        $this->send($tour, [$this->at(0, 0)])->assertCreated()->assertJson(['stored' => 1]);

        // Diez minutos después el camión sigue en el mismo lugar: no se guarda nada, pero el recorrido anota que la app sigue enviando.
        $this->travel(10)->minutes();
        $this->send($tour, [$this->at(0, 600)])->assertCreated()->assertJson(['stored' => 0]);

        $this->assertSame(1, TourPoint::where('tour_id', $tour->id)->count());
        $this->assertEquals(now()->getTimestamp(), $tour->fresh()->updated_at->getTimestamp());
    }

    public function test_points_with_the_same_time_are_kept_apart_per_tour(): void
    {
        [$tour, $driver] = $this->runningTour();
        [$otherProgramming, $otherDriver] = $this->scheduledFor(self::MONDAY, ['driver_id' => $this->driver()->id]);
        $otherTour = $this->tourOf($otherProgramming);

        $this->asDriver($driver);
        $this->send($tour, [$this->point(0)])->assertCreated();
        $this->asDriver($otherDriver);
        $this->send($otherTour, [$this->point(0)])->assertCreated()->assertJson(['stored' => 1]);

        $this->assertSame(2, TourPoint::count());
    }

    public function test_a_batch_is_validated(): void
    {
        [$tour, $driver] = $this->runningTour();
        $this->asDriver($driver);

        $this->postJson("/api/v1/tours/{$tour->id}/points", [])->assertStatus(422)->assertJsonValidationErrors('points');
        $this->send($tour, [])->assertStatus(422)->assertJsonValidationErrors('points');
        $this->send($tour, [$this->point(0, ['latitude' => 91])])->assertStatus(422)->assertJsonValidationErrors('points.0.latitude');
        $this->send($tour, [$this->point(0, ['longitude' => -181])])->assertStatus(422)->assertJsonValidationErrors('points.0.longitude');
        $this->send($tour, [$this->point(0, ['latitude' => 'abc'])])->assertStatus(422)->assertJsonValidationErrors('points.0.latitude');
        $this->send($tour, [$this->point(0, ['recorded_at' => null])])->assertStatus(422)->assertJsonValidationErrors('points.0.recorded_at');
        $this->send($tour, [$this->point(0, ['speed' => -1])])->assertStatus(422)->assertJsonValidationErrors('points.0.speed');

        $this->assertSame(0, TourPoint::count());
    }

    public function test_a_batch_has_at_most_200_points(): void
    {
        [$tour, $driver] = $this->runningTour();
        $this->asDriver($driver);

        $points = fn (int $count) => array_map(
            fn (int $i) => $this->point(0, [
                'latitude' => -6.7835 + $i * 0.0001, // cada uno a unos 11 m del anterior
                'accuracy' => null, // sin error declarado el umbral es de 3 m: todos cuentan como movimiento
                'recorded_at' => now()->subSeconds($i)->utc()->format('Y-m-d\TH:i:s\Z'),
            ]),
            range(1, $count),
        );

        $this->send($tour, $points(201))->assertStatus(422)->assertJsonValidationErrors('points');
        $this->send($tour, $points(200))->assertCreated()->assertJson(['stored' => 200]);
    }

    public function test_points_are_refused_after_the_tour_is_finished(): void
    {
        [$programming, $driver] = $this->scheduledFor();
        $this->attend($programming);
        $tour = $this->finishedTourOf($programming);

        $this->asDriver($driver);
        $this->send($tour, [$this->point(0)])->assertStatus(422)->assertJsonPath('message', 'El recorrido ya fue finalizado.');
        $this->assertSame(0, TourPoint::count());
    }

    public function test_the_tour_of_another_driver_answers_as_if_it_did_not_exist(): void
    {
        [$tour] = $this->runningTour();

        $this->asDriver($this->driver());
        $this->send($tour, [$this->point(0)])->assertNotFound()->assertJsonPath('message', 'No se encontró lo que busca.');
        $this->postJson('/api/v1/tours/999999/points', ['points' => [$this->point(0)]])->assertNotFound();

        $this->assertSame(0, TourPoint::count());
        $this->assertSame(Programming::SCHEDULED, $tour->programming->fresh()->status);
    }
}
