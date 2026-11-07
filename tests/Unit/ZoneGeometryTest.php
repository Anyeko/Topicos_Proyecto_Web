<?php

namespace Tests\Unit;

use App\Support\ZoneGeometry;
use PHPUnit\Framework\TestCase;

/** Cálculos sobre perímetros: área, polígonos válidos y cuánto se cruzan dos zonas. */
class ZoneGeometryTest extends TestCase
{
    /** Cuadrilátero [sur, norte, oeste, este] como lista de [latitud, longitud]. */
    private function box(float $south, float $north, float $west, float $east): array
    {
        return [[$north, $west], [$north, $east], [$south, $east], [$south, $west]];
    }

    public function test_the_area_of_a_small_square_is_calculated_in_square_kilometres(): void
    {
        // 0,01° de latitud ≈ 1,112 km; 0,01° de longitud a -6,76° ≈ 1,104 km.
        $area = ZoneGeometry::areaKm2($this->box(-6.77, -6.76, -79.85, -79.84));

        $this->assertEqualsWithDelta(1.228, $area, 0.01);
        $this->assertEqualsWithDelta($area * 1_000_000, ZoneGeometry::areaSquareMeters($this->box(-6.77, -6.76, -79.85, -79.84)), 1);
    }

    public function test_the_area_does_not_depend_on_the_direction_of_the_points(): void
    {
        $points = $this->box(-6.77, -6.76, -79.85, -79.84);

        $this->assertEqualsWithDelta(ZoneGeometry::areaKm2($points), ZoneGeometry::areaKm2(array_reverse($points)), 1e-9);
    }

    public function test_fewer_than_three_points_have_no_area(): void
    {
        $this->assertSame(0.0, ZoneGeometry::areaSquareMeters([]));
        $this->assertSame(0.0, ZoneGeometry::areaSquareMeters([[-6.76, -79.84], [-6.77, -79.85]]));
    }

    public function test_a_triangle_has_half_the_area_of_its_square(): void
    {
        $square = ZoneGeometry::areaKm2($this->box(-6.77, -6.76, -79.85, -79.84));
        $triangle = ZoneGeometry::areaKm2([[-6.76, -79.85], [-6.76, -79.84], [-6.77, -79.84]]);

        $this->assertEqualsWithDelta($square / 2, $triangle, 0.001);
    }

    public function test_a_normal_polygon_is_simple_and_a_bow_tie_is_not(): void
    {
        $this->assertTrue(ZoneGeometry::isSimple($this->box(-6.77, -6.76, -79.85, -79.84)));
        $this->assertTrue(ZoneGeometry::isSimple([[-6.76, -79.85], [-6.76, -79.84], [-6.77, -79.84]]));

        // Los lados 1-2 y 3-4 se cruzan.
        $this->assertFalse(ZoneGeometry::isSimple([[-6.77, -79.85], [-6.76, -79.84], [-6.76, -79.85], [-6.77, -79.84]]));
    }

    public function test_a_concave_polygon_is_still_simple(): void
    {
        // Forma de «L».
        $this->assertTrue(ZoneGeometry::isSimple([
            [-6.760, -79.850], [-6.760, -79.840], [-6.765, -79.840], [-6.765, -79.845], [-6.770, -79.845], [-6.770, -79.850],
        ]));
    }

    public function test_repeated_consecutive_points_make_the_polygon_invalid(): void
    {
        $this->assertFalse(ZoneGeometry::isSimple([[-6.76, -79.85], [-6.76, -79.85], [-6.76, -79.84], [-6.77, -79.84]]));
    }

    public function test_a_point_is_inside_or_outside_the_polygon(): void
    {
        $polygon = $this->box(-6.77, -6.76, -79.85, -79.84);

        $this->assertTrue(ZoneGeometry::contains($polygon, [-6.765, -79.845]));
        $this->assertFalse(ZoneGeometry::contains($polygon, [-6.755, -79.845]));
        $this->assertFalse(ZoneGeometry::contains($polygon, [-6.765, -79.835]));
    }

    public function test_the_overlap_of_two_halves_of_a_zone_is_the_shared_part(): void
    {
        $a = $this->box(-6.77, -6.76, -79.85, -79.84);
        $b = $this->box(-6.77, -6.76, -79.845, -79.835); // se mueve a la derecha la mitad de su ancho

        $this->assertEqualsWithDelta(0.5, ZoneGeometry::overlapRatio($a, $b), 0.02);
        $this->assertEqualsWithDelta(0.5, ZoneGeometry::overlapRatio($b, $a), 0.02);
    }

    public function test_zones_that_only_share_a_border_do_not_overlap(): void
    {
        $a = $this->box(-6.77, -6.76, -79.85, -79.84);
        $b = $this->box(-6.77, -6.76, -79.84, -79.83);

        $this->assertSame(0.0, ZoneGeometry::overlapRatio($a, $b));
    }

    public function test_distant_zones_do_not_overlap(): void
    {
        $this->assertSame(0.0, ZoneGeometry::overlapRatio($this->box(-6.77, -6.76, -79.85, -79.84), $this->box(-6.70, -6.69, -79.80, -79.79)));
    }

    public function test_a_zone_inside_another_overlaps_completely_with_the_smaller_one(): void
    {
        $big = $this->box(-6.77, -6.76, -79.85, -79.84);
        $small = $this->box(-6.768, -6.766, -79.848, -79.846);

        $this->assertEqualsWithDelta(1.0, ZoneGeometry::overlapRatio($big, $small), 0.001);
    }

    public function test_the_overlap_works_with_concave_shapes(): void
    {
        $l = [[-6.760, -79.850], [-6.760, -79.840], [-6.765, -79.840], [-6.765, -79.845], [-6.770, -79.845], [-6.770, -79.850]];
        $inTheHole = $this->box(-6.770, -6.766, -79.844, -79.840); // en el hueco de la «L»

        $this->assertEqualsWithDelta(0.0, ZoneGeometry::overlapRatio($l, $inTheHole), 0.001);
    }

    // ---- Cercanía al borde (aviso de salida de la zona) ----------------------------------------------------------------

    public function test_the_distance_to_the_edge_is_in_metres_and_is_zero_on_the_edge(): void
    {
        $zone = $this->box(-6.77, -6.76, -79.85, -79.84);

        // 0,001° de longitud a -6,765° ≈ 110,4 m: un punto 0,001° al oeste del borde oeste está a unos 110 m.
        $this->assertEqualsWithDelta(110.4, ZoneGeometry::distanceToEdgeMeters($zone, [-6.765, -79.851]), 1.5);
        // Dentro, la distancia es al borde más cercano.
        $this->assertEqualsWithDelta(110.4, ZoneGeometry::distanceToEdgeMeters($zone, [-6.765, -79.849]), 1.5);
        $this->assertEqualsWithDelta(0.0, ZoneGeometry::distanceToEdgeMeters($zone, [-6.765, -79.85]), 0.5);
    }

    public function test_a_point_beyond_the_corner_is_measured_to_the_corner(): void
    {
        $zone = $this->box(-6.77, -6.76, -79.85, -79.84);

        // 0,001° al norte y 0,001° al oeste de la esquina noroeste: la hipotenusa, unos 156 m.
        $this->assertEqualsWithDelta(156.9, ZoneGeometry::distanceToEdgeMeters($zone, [-6.759, -79.851]), 2.0);
    }

    public function test_within_includes_the_inside_and_the_tolerance_band_around_the_edge(): void
    {
        $zone = $this->box(-6.77, -6.76, -79.85, -79.84);

        $this->assertTrue(ZoneGeometry::isWithin($zone, [-6.765, -79.845]));                 // dentro
        $this->assertFalse(ZoneGeometry::isWithin($zone, [-6.765, -79.8505]));               // 55 m afuera, sin holgura
        $this->assertTrue(ZoneGeometry::isWithin($zone, [-6.765, -79.8504], 50.0));          // 44 m afuera: dentro de la holgura
        $this->assertFalse(ZoneGeometry::isWithin($zone, [-6.765, -79.851], 50.0));          // 110 m afuera
    }

    public function test_the_distance_with_too_few_points_is_infinite(): void
    {
        $this->assertSame(INF, ZoneGeometry::distanceToEdgeMeters([[-6.7, -79.8]], [-6.7, -79.8]));
    }
}
