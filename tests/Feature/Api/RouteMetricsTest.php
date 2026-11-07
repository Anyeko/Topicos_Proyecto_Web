<?php

namespace Tests\Feature\Api;

use App\Models\Tour;
use App\Models\TourPoint;
use App\Support\RouteMetrics;

class RouteMetricsTest extends ApiTestCase
{
    /** 0,00028° de longitud en Chiclayo son unos 31 m: a un punto cada 5 s es una marcha tranquila de 22 km/h. */
    private const STEP = 0.00028;

    private function tour(): Tour
    {
        [$programming] = $this->scheduledFor();

        return $this->tourOf($programming);
    }

    /** Guarda un punto a «$second» segundos de la salida (06:00:00). */
    private function point(Tour $tour, float $lat, float $lng, float $second): TourPoint
    {
        return TourPoint::create([
            'tour_id' => $tour->id, 'latitude' => $lat, 'longitude' => $lng,
            'recorded_at' => now()->setTime(6, 0)->addMilliseconds((int) round($second * 1000))->format('Y-m-d H:i:s.v'),
        ]);
    }

    /** Una ruta recta hacia el este: «$count» puntos, uno cada 5 s, desde el segundo «$from». */
    private function route(Tour $tour, int $count, float $from = 0, float $startLng = -79.8470): array
    {
        return array_map(
            fn (int $i) => $this->point($tour, -6.7520, $startLng + $i * self::STEP, $from + $i * 5),
            range(0, $count - 1),
        );
    }

    private function ids(array $points): array
    {
        return array_map(fn (TourPoint $point) => $point->id, $points);
    }

    private function leg(int $legs = 1): float
    {
        return $legs * RouteMetrics::distance(-6.7520, -79.8470, -6.7520, -79.8470 + self::STEP);
    }

    public function test_a_clean_route_is_measured_in_full_and_nothing_is_discarded(): void
    {
        $tour = $this->tour();
        $this->route($tour, 6);

        $this->assertSame(0, RouteMetrics::removeGlitches($tour));
        $this->assertSame(6, $tour->points()->count());
        $this->assertSame((int) round($this->leg(5)), RouteMetrics::distanceMeters($tour));
    }

    public function test_a_stale_first_fix_from_another_place_is_discarded_and_not_measured(): void
    {
        $tour = $this->tour();
        $stale = $this->point($tour, 37.4219983, -122.084, 0);   // la lectura guardada del emulador: Mountain View
        $route = $this->route($tour, 5, 5);

        // Aun sin descartarla, el tramo imposible no suma miles de kilómetros.
        $this->assertSame((int) round($this->leg(4)), RouteMetrics::distanceMeters($tour));

        $this->assertSame(1, RouteMetrics::removeGlitches($tour));
        $this->assertNull(TourPoint::find($stale->id));
        $this->assertSame($this->ids($route), $tour->points()->pluck('id')->all());
        $this->assertSame((int) round($this->leg(4)), RouteMetrics::distanceMeters($tour));
    }

    public function test_an_isolated_spike_in_the_middle_is_discarded_and_the_route_stays_whole(): void
    {
        $tour = $this->tour();
        $route = $this->route($tour, 7);
        $spike = $this->point($tour, -6.7300, -79.9000, 17.5);    // entre el punto 3 (15 s) y el 4 (20 s)

        // Sin descartarlo se saltan los dos tramos imposibles (ida y vuelta).
        $this->assertLessThan((int) round($this->leg(6)), RouteMetrics::distanceMeters($tour));

        $this->assertSame(1, RouteMetrics::removeGlitches($tour));
        $this->assertNull(TourPoint::find($spike->id));
        $this->assertSame($this->ids($route), $tour->points()->pluck('id')->all());
        $this->assertSame((int) round($this->leg(6)), RouteMetrics::distanceMeters($tour));
    }

    public function test_a_wrong_last_point_is_discarded(): void
    {
        $tour = $this->tour();
        $this->route($tour, 6);
        $wrong = $this->point($tour, 37.4219983, -122.084, 30);

        $this->assertSame(1, RouteMetrics::removeGlitches($tour));
        $this->assertNull(TourPoint::find($wrong->id));
        $this->assertSame(6, $tour->points()->count());
    }

    public function test_driving_fast_but_possibly_is_not_a_jump(): void
    {
        $tour = $this->tour();
        // 150 m cada 5 s son 30 m/s (108 km/h): rápido para un camión, pero posible.
        foreach (range(0, 5) as $i) {
            $this->point($tour, -6.7520, -79.8470 + $i * 0.00135, $i * 5);
        }

        $this->assertSame(0, RouteMetrics::removeGlitches($tour));
        $this->assertGreaterThan(700, RouteMetrics::distanceMeters($tour));
    }

    public function test_a_long_gap_without_signal_is_not_a_jump(): void
    {
        $tour = $this->tour();
        $this->route($tour, 3);
        // 8 km en 10 minutos sin señal (13 m/s) y la ruta sigue desde allí.
        $this->route($tour, 3, 610, -79.8470 + 0.0725);

        $this->assertSame(0, RouteMetrics::removeGlitches($tour));
        $this->assertGreaterThan(8000, RouteMetrics::distanceMeters($tour));
    }

    public function test_gps_jitter_between_nearby_points_is_not_a_jump(): void
    {
        $tour = $this->tour();
        $this->point($tour, -6.7520, -79.8470, 0);
        $this->point($tour, -6.7520, -79.8470 + 0.00036, 0.1);   // 40 m en 0,1 s: ruido, no un salto
        $this->point($tour, -6.7520, -79.8470 + 0.00040, 5);

        $this->assertSame(0, RouteMetrics::removeGlitches($tour));
        $this->assertSame(3, $tour->points()->count());
    }

    public function test_with_fewer_than_three_points_nothing_can_be_decided(): void
    {
        $tour = $this->tour();
        $this->point($tour, 37.4219983, -122.084, 0);
        $this->point($tour, -6.7520, -79.8470, 5);

        $this->assertSame(0, RouteMetrics::removeGlitches($tour));
        $this->assertSame(2, $tour->points()->count());
        $this->assertSame(0, RouteMetrics::distanceMeters($tour));
    }

    public function test_a_tour_without_points_has_nothing_to_discard_or_measure(): void
    {
        $tour = $this->tour();

        $this->assertSame(0, RouteMetrics::removeGlitches($tour));
        $this->assertSame(0, RouteMetrics::distanceMeters($tour));
    }

    public function test_finishing_discards_the_stale_first_fix_and_measures_only_the_real_route(): void
    {
        [$programming, $driver] = $this->scheduledFor();
        $this->attend($programming);
        $tour = $this->tourOf($programming, ['started_at' => '2027-03-01 06:00:00']);
        $stale = $this->point($tour, 37.4219983, -122.084, 0);
        $this->route($tour, 5, 5);

        $this->asDriver($driver)->postJson("/api/v1/tours/{$tour->id}/finish", ['observation' => 'Listo'])
            ->assertOk()->assertJsonPath('data.distance_m', (int) round($this->leg(4)));

        $this->assertNull(TourPoint::find($stale->id));

        $detail = $this->asDriver($driver)->getJson("/api/v1/tours/{$tour->id}")->assertOk();
        $this->assertCount(5, $detail->json('data.points'));
        $this->assertEquals(-79.8470, $detail->json('data.points.0.longitude'));
    }
}
