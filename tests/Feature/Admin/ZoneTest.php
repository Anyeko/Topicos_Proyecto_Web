<?php

namespace Tests\Feature\Admin;

use App\Models\Department;
use App\Models\District;
use App\Models\Province;
use App\Models\Zone;
use App\Models\ZoneCoord;
use App\Support\ZoneGeometry;
use Database\Seeders\UbigeoSeeder;
use Database\Seeders\ZoneSeeder;

/** Zonas del Avance 03: ubigeo, datos de la zona y perímetro dibujado en el mapa. */
class ZoneTest extends AdminTestCase
{
    private District $jlo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UbigeoSeeder::class);
        $this->jlo = District::with('province')->where('code', '140105')->firstOrFail();
    }

    /** Cuadrilátero [sur, norte, oeste, este] como lista de [latitud, longitud]. */
    private function box(float $south, float $north, float $west, float $east): array
    {
        return [[$north, $west], [$north, $east], [$south, $east], [$south, $west]];
    }

    private function zoneData(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Zona de prueba',
            'department_id' => $this->jlo->province->department_id,
            'province_id' => $this->jlo->province_id,
            'district_id' => $this->jlo->id,
            'description' => 'Zona para manual',
            'avg_waste' => '150.50',
            'status' => 1,
            // El formulario envía el perímetro como texto JSON.
            'points' => json_encode($this->box(-6.7600, -6.7560, -79.8450, -79.8400)),
        ], $overrides);
    }

    private function createZone(string $name, array $points): Zone
    {
        $zone = Zone::create([
            'name' => $name,
            'department_id' => $this->jlo->province->department_id,
            'province_id' => $this->jlo->province_id,
            'district_id' => $this->jlo->id,
            'status' => true,
        ]);
        $zone->syncPoints($points);

        return $zone;
    }

    // ------------------------------------------------------------------ Registro

    public function test_a_zone_is_registered_with_its_perimeter_in_order(): void
    {
        $this->postJson('/admin/zones', $this->zoneData())->assertOk()->assertJsonPath('message', 'Zona registrada');

        $zone = Zone::with('coords')->firstOrFail();
        $this->assertSame('Zona de prueba', $zone->name);
        $this->assertSame(150.5, $zone->avg_waste);
        $this->assertTrue($zone->status);
        $this->assertCount(4, $zone->coords);
        $this->assertSame([1, 2, 3, 4], $zone->coords->pluck('position')->all());
        $this->assertEqualsWithDelta(-6.7560, $zone->points()[0][0], 1e-6);
        $this->assertEqualsWithDelta(-79.8450, $zone->points()[0][1], 1e-6);
    }

    public function test_the_perimeter_also_accepts_a_plain_list(): void
    {
        $this->postJson('/admin/zones', $this->zoneData(['points' => $this->box(-6.7600, -6.7560, -79.8450, -79.8400)]))->assertOk();
    }

    public function test_the_description_and_the_waste_are_optional(): void
    {
        $this->postJson('/admin/zones', $this->zoneData(['description' => null, 'avg_waste' => null]))->assertOk();

        $zone = Zone::firstOrFail();
        $this->assertNull($zone->description);
        $this->assertNull($zone->avg_waste);
    }

    public function test_the_required_fields_are_validated_in_spanish(): void
    {
        $response = $this->postJson('/admin/zones', [])->assertStatus(422);

        foreach (['name', 'department_id', 'province_id', 'district_id', 'status', 'points'] as $field) {
            $this->assertArrayHasKey($field, $response->json('errors'), "Falta el aviso de «{$field}».");
        }
        $this->assertSame('Dibuje el perímetro de la zona en el mapa (mínimo 3 coordenadas).', $response->json('errors.points.0'));
    }

    public function test_the_name_must_be_unique_and_the_waste_a_positive_number(): void
    {
        $this->postJson('/admin/zones', $this->zoneData())->assertOk();

        $this->postJson('/admin/zones', $this->zoneData(['points' => json_encode($this->box(-6.7500, -6.7470, -79.8450, -79.8400))]))
            ->assertJsonValidationErrors('name');
        $this->postJson('/admin/zones', $this->zoneData(['name' => 'Otra', 'avg_waste' => '-5']))->assertJsonValidationErrors('avg_waste');
        $this->postJson('/admin/zones', $this->zoneData(['name' => 'Otra', 'avg_waste' => 'mucho']))->assertJsonValidationErrors('avg_waste');
    }

    public function test_the_province_must_belong_to_the_department_and_the_district_to_the_province(): void
    {
        $lima = Department::where('code', '15')->firstOrFail();
        $ferrenafe = Province::where('code', '1402')->firstOrFail();

        $this->postJson('/admin/zones', $this->zoneData(['department_id' => $lima->id]))
            ->assertJsonPath('errors.province_id.0', 'La provincia no pertenece al departamento elegido.');
        $this->postJson('/admin/zones', $this->zoneData(['province_id' => $ferrenafe->id]))
            ->assertJsonPath('errors.district_id.0', 'El distrito no pertenece a la provincia elegida.');
    }

    // ------------------------------------------------------------------ Perímetro

    public function test_the_perimeter_needs_at_least_three_points(): void
    {
        $two = json_encode([[-6.7600, -79.8450], [-6.7560, -79.8400]]);

        $this->postJson('/admin/zones', $this->zoneData(['points' => $two]))
            ->assertJsonPath('errors.points.0', 'El perímetro necesita al menos 3 coordenadas.');
        $this->postJson('/admin/zones', $this->zoneData(['points' => '[]']))->assertJsonValidationErrors('points');
        $this->postJson('/admin/zones', $this->zoneData(['points' => 'no es json']))->assertJsonValidationErrors('points');

        $this->assertDatabaseCount('zones', 0);
    }

    public function test_invalid_coordinates_are_rejected(): void
    {
        $bad = fn (array $points) => $this->postJson('/admin/zones', $this->zoneData(['points' => json_encode($points)]));

        $bad([[100, -79.8], [-6.75, -79.84], [-6.76, -79.84]])->assertJsonPath('errors.points.0', fn ($m) => str_contains($m, 'coordenadas inválidas'));
        $bad([[-6.76, -200], [-6.75, -79.84], [-6.76, -79.84]])->assertJsonValidationErrors('points');
        $bad([['a', 'b'], [-6.75, -79.84], [-6.76, -79.84]])->assertJsonValidationErrors('points');
        $bad([[-6.76], [-6.75, -79.84], [-6.76, -79.84]])->assertJsonValidationErrors('points');
    }

    public function test_coordinates_outside_peru_are_rejected(): void
    {
        $abroad = json_encode([[40.40, -3.70], [40.41, -3.69], [40.42, -3.71]]); // Madrid

        $this->postJson('/admin/zones', $this->zoneData(['points' => $abroad]))
            ->assertJsonPath('errors.points.0', fn ($m) => str_contains($m, 'fuera del Perú'));
    }

    public function test_a_perimeter_that_crosses_itself_is_rejected(): void
    {
        $bowTie = json_encode([[-6.7600, -79.8450], [-6.7560, -79.8400], [-6.7560, -79.8450], [-6.7600, -79.8400]]);

        $this->postJson('/admin/zones', $this->zoneData(['points' => $bowTie]))
            ->assertJsonPath('errors.points.0', fn ($m) => str_contains($m, 'se cruzan'));
    }

    public function test_a_zone_cannot_be_drawn_on_top_of_another(): void
    {
        $this->createZone('Centro', $this->box(-6.7600, -6.7560, -79.8450, -79.8400));

        // Desplazada la mitad de su ancho: la mitad queda encima.
        $response = $this->postJson('/admin/zones', $this->zoneData(['points' => json_encode($this->box(-6.7600, -6.7560, -79.8425, -79.8375))]))
            ->assertJsonValidationErrors('points');
        $this->assertStringContainsString('encima de la zona «Centro»', $response->json('errors.points.0'));

        // Dentro de otra zona.
        $this->postJson('/admin/zones', $this->zoneData(['points' => json_encode($this->box(-6.7590, -6.7570, -79.8440, -79.8410))]))
            ->assertJsonValidationErrors('points');

        $this->assertSame(1, Zone::count());
    }

    public function test_the_message_names_every_zone_it_overlaps(): void
    {
        $this->createZone('Oeste', $this->box(-6.7600, -6.7560, -79.8450, -79.8400));
        $this->createZone('Este', $this->box(-6.7600, -6.7560, -79.8400, -79.8350));

        $response = $this->postJson('/admin/zones', $this->zoneData(['points' => json_encode($this->box(-6.7600, -6.7560, -79.8420, -79.8380))]))
            ->assertJsonValidationErrors('points');

        $this->assertStringContainsString('encima de las zonas «Este», «Oeste»', $response->json('errors.points.0'));
    }

    public function test_zones_that_share_a_border_or_barely_touch_are_allowed(): void
    {
        $this->createZone('Centro', $this->box(-6.7600, -6.7560, -79.8450, -79.8400));

        // Pegada por el borde este.
        $this->postJson('/admin/zones', $this->zoneData(['name' => 'Este', 'points' => json_encode($this->box(-6.7600, -6.7560, -79.8400, -79.8350))]))->assertOk();
        // Se mete apenas (2 % de su ancho): un dibujo a mano nunca queda exacto.
        $this->postJson('/admin/zones', $this->zoneData(['name' => 'Oeste', 'points' => json_encode($this->box(-6.7600, -6.7560, -79.8500, -79.8449))]))->assertOk();

        $this->assertSame(3, Zone::count());
    }

    public function test_inactive_zones_still_reserve_their_area(): void
    {
        $zone = $this->createZone('Vieja', $this->box(-6.7600, -6.7560, -79.8450, -79.8400));
        $zone->update(['status' => false]);

        $this->postJson('/admin/zones', $this->zoneData(['points' => json_encode($this->box(-6.7600, -6.7560, -79.8450, -79.8400))]))->assertJsonValidationErrors('points');
    }

    // ------------------------------------------------------------------ Área de la zona

    public function test_the_area_is_calculated_from_the_perimeter_when_it_is_not_sent(): void
    {
        $this->postJson('/admin/zones', $this->zoneData())->assertOk();
        $expected = ZoneGeometry::areaKm2($this->box(-6.7600, -6.7560, -79.8450, -79.8400));

        $this->assertEqualsWithDelta($expected, Zone::firstOrFail()->area_km2, 6e-5);

        // Un campo vacío (el usuario lo borró) también se calcula.
        $this->postJson('/admin/zones', $this->zoneData(['name' => 'Otra', 'area_km2' => '', 'points' => json_encode($this->box(-6.7500, -6.7460, -79.8450, -79.8400))]))->assertOk();
        $this->assertEqualsWithDelta(ZoneGeometry::areaKm2($this->box(-6.7500, -6.7460, -79.8450, -79.8400)), Zone::where('name', 'Otra')->firstOrFail()->area_km2, 6e-5);
    }

    public function test_the_area_typed_by_the_user_is_saved_and_does_not_change_the_drawing(): void
    {
        $points = $this->box(-6.7600, -6.7560, -79.8450, -79.8400);

        $this->postJson('/admin/zones', $this->zoneData(['area_km2' => '0.5']))->assertOk();

        $zone = Zone::with('coords')->firstOrFail();
        $this->assertSame(0.5, $zone->area_km2);          // el valor del usuario, no el calculado
        $this->assertCount(4, $zone->coords);              // el dibujo sigue igual
        $this->assertEqualsWithDelta($points[0][0], $zone->points()[0][0], 1e-6);
        $this->assertNotEqualsWithDelta(0.5, ZoneGeometry::areaKm2($points), 0.01); // y no coincide con lo calculado
    }

    public function test_editing_only_the_area_keeps_the_perimeter_and_redrawing_recalculates(): void
    {
        $this->postJson('/admin/zones', $this->zoneData())->assertOk();
        $zone = Zone::firstOrFail();
        $before = $zone->points();

        // El usuario ajusta solo el área: el perímetro no cambia.
        $this->putJson("/admin/zones/{$zone->id}", $this->zoneData(['area_km2' => '0.9']))->assertOk();
        $zone->refresh()->load('coords');
        $this->assertSame(0.9, $zone->area_km2);
        $this->assertSame($before, $zone->points());

        // Vuelve a dibujar (el formulario manda el área recalculada): se guarda la nueva.
        $bigger = $this->box(-6.7600, -6.7540, -79.8450, -79.8400);
        $calculated = round(ZoneGeometry::areaKm2($bigger), 4);
        $this->putJson("/admin/zones/{$zone->id}", $this->zoneData(['area_km2' => (string) $calculated, 'points' => json_encode($bigger)]))->assertOk();
        $this->assertEqualsWithDelta($calculated, $zone->fresh()->area_km2, 1e-9);
    }

    public function test_redrawing_without_sending_the_area_recalculates_it_on_the_server(): void
    {
        $this->postJson('/admin/zones', $this->zoneData(['area_km2' => '0.9']))->assertOk();
        $zone = Zone::firstOrFail();

        $bigger = $this->box(-6.7600, -6.7540, -79.8450, -79.8400);
        $this->putJson("/admin/zones/{$zone->id}", $this->zoneData(['area_km2' => null, 'points' => json_encode($bigger)]))->assertOk();

        $this->assertEqualsWithDelta(ZoneGeometry::areaKm2($bigger), $zone->fresh()->area_km2, 6e-5);
    }

    public function test_the_area_is_validated_in_spanish(): void
    {
        $this->postJson('/admin/zones', $this->zoneData(['area_km2' => '-1']))->assertJsonPath('errors.area_km2.0', 'El área no puede ser negativa.');
        $this->postJson('/admin/zones', $this->zoneData(['area_km2' => 'grande']))
            ->assertJsonPath('errors.area_km2.0', 'El área debe ser un número (kilómetros cuadrados).');
        $this->postJson('/admin/zones', $this->zoneData(['area_km2' => '2000000']))->assertJsonValidationErrors('area_km2');

        $this->assertDatabaseCount('zones', 0);
    }

    public function test_the_viewer_shows_the_saved_area_not_the_calculated_one(): void
    {
        $this->postJson('/admin/zones', $this->zoneData(['area_km2' => '9.9']))->assertOk();

        $this->getJson('/admin/zones/' . Zone::firstOrFail()->id)
            ->assertOk()->assertJsonPath('area_km2', 9.9)->assertJsonPath('area_ha', 990);
    }

    public function test_zones_without_a_saved_area_fall_back_to_the_calculated_one(): void
    {
        $zone = $this->createZone('Antigua', $this->box(-6.7700, -6.7600, -79.8500, -79.8400)); // creada sin área

        $this->assertNull($zone->area_km2);
        $this->assertEqualsWithDelta(1.228, $zone->displayAreaKm2(), 0.01);
        $this->getJson("/admin/zones/{$zone->id}")->assertJsonPath('area_km2', fn ($a) => abs($a - 1.228) < 0.01);
    }

    public function test_the_zone_seeder_fills_the_area_and_keeps_an_adjusted_one(): void
    {
        $this->seed(ZoneSeeder::class);
        $centro = Zone::where('name', 'Zona 1')->firstOrFail();

        $this->assertEqualsWithDelta(ZoneGeometry::areaKm2($centro->points()), $centro->area_km2, 6e-5);

        $centro->update(['area_km2' => 7.5]);
        $this->seed(ZoneSeeder::class);

        $this->assertSame(7.5, $centro->fresh()->area_km2);
    }

    public function test_the_zone_seeder_loads_the_six_zones_of_the_municipality(): void
    {
        $this->seed(ZoneSeeder::class);
        $this->seed(ZoneSeeder::class); // volver a correrlo no duplica nada

        $zones = Zone::orderBy('name')->get();

        $this->assertSame(['Zona 1', 'Zona 2', 'Zona 3', 'Zona 4', 'Zona 5', 'Zona 6'], $zones->pluck('name')->all());
        // Los vértices dibujados de cada una, tal cual los tiene la municipalidad.
        $this->assertSame([12, 6, 5, 8, 5, 7], $zones->map(fn (Zone $zone) => count($zone->points()))->all());
        $this->assertSame('Recojo', $zones->last()->description);
        $this->assertSame(150.0, (float) $zones->last()->avg_waste);
        $this->assertSame(6, Zone::count());
        $this->assertEqualsWithDelta(1.67, $zones->first()->area_km2, 0.02);
    }

    // ------------------------------------------------------------------ Orden del formulario

    public function test_the_form_shows_the_area_then_the_map_then_the_coordinates(): void
    {
        $html = $this->get('/admin/zones/create')->assertOk()->getContent();

        $area = strpos($html, 'name="area_km2"');
        $search = strpos($html, 'id="zoneSearch"');
        $map = strpos($html, 'id="zoneMap"');
        $coords = strpos($html, 'id="zoneCoords"');

        $this->assertNotFalse($area);
        $this->assertTrue($area < $search && $search < $map && $map < $coords, 'El orden debe ser: área, buscador, mapa y coordenadas.');
        $this->assertStringContainsString('id="zoneAreaHa"', $html);  // equivalencia en hectáreas
        $this->assertStringContainsString('id="zoneExpand"', $html);  // botón «Ampliar mapa»
        $this->assertStringContainsString('id="zoneMapWrap"', $html);
        $this->assertStringNotContainsString('Puede ajustarla', $html); // el texto explicativo se quitó
    }

    public function test_the_expanded_map_has_its_own_editable_area_field_that_is_not_submitted(): void
    {
        $html = $this->get('/admin/zones/create')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<input[^>]*id="zmwAreaInput"[^>]*>/', $html);
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*id="zmwAreaInput"[^>]*name=/', $html); // sin name: no viaja al servidor
        $this->assertSame(1, substr_count($html, 'name="area_km2"'));                                    // un solo campo se guarda
        $this->assertTrue(strpos($html, 'id="zoneMapWrap"') < strpos($html, 'id="zmwAreaInput"'));      // y está dentro del mapa ampliable
    }

    public function test_the_edit_form_loads_the_saved_area(): void
    {
        $this->postJson('/admin/zones', $this->zoneData(['area_km2' => '0.5']))->assertOk();

        $html = $this->get('/admin/zones/' . Zone::firstOrFail()->id . '/edit')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/name="area_km2"[^>]*value="0\.5000"|value="0\.5000"[^>]*name="area_km2"/', $html);
    }

    // ------------------------------------------------------------------ Editar y eliminar

    public function test_a_zone_can_be_edited_and_its_perimeter_replaced(): void
    {
        $zone = $this->createZone('Centro', $this->box(-6.7600, -6.7560, -79.8450, -79.8400));
        $triangle = [[-6.7600, -79.8450], [-6.7560, -79.8450], [-6.7580, -79.8400]];

        // Redibujar la misma zona no choca con ella misma.
        $this->putJson("/admin/zones/{$zone->id}", $this->zoneData(['name' => 'Centro ampliado', 'points' => json_encode($triangle)]))
            ->assertOk()->assertJsonPath('message', 'Zona actualizada');

        $zone->refresh()->load('coords');
        $this->assertSame('Centro ampliado', $zone->name);
        $this->assertCount(3, $zone->coords);
        $this->assertSame(3, ZoneCoord::count()); // los puntos viejos se borraron
    }

    public function test_an_edit_is_validated_against_the_other_zones(): void
    {
        $this->createZone('Este', $this->box(-6.7600, -6.7560, -79.8400, -79.8350));
        $zone = $this->createZone('Oeste', $this->box(-6.7600, -6.7560, -79.8450, -79.8400));

        $this->putJson("/admin/zones/{$zone->id}", $this->zoneData(['name' => 'Oeste', 'points' => json_encode($this->box(-6.7600, -6.7560, -79.8450, -79.8370))]))
            ->assertJsonValidationErrors('points');
        $this->putJson("/admin/zones/{$zone->id}", $this->zoneData(['name' => 'Este']))->assertJsonValidationErrors('name');
    }

    public function test_deleting_a_zone_deletes_its_coordinates(): void
    {
        $zone = $this->createZone('Centro', $this->box(-6.7600, -6.7560, -79.8450, -79.8400));
        $this->assertSame(4, ZoneCoord::count());

        $this->deleteJson("/admin/zones/{$zone->id}")->assertOk()->assertJsonPath('message', 'Zona eliminada');

        $this->assertDatabaseCount('zones', 0);
        $this->assertDatabaseCount('zonecoords', 0);
    }

    // ------------------------------------------------------------------ Validación en vivo

    public function test_the_live_check_warns_about_overlaps_while_drawing(): void
    {
        $this->createZone('Centro', $this->box(-6.7600, -6.7560, -79.8450, -79.8400));

        $check = fn (array $points) => $this->postJson('/admin/zones/check', ['points' => json_encode($points)]);

        $check($this->box(-6.7600, -6.7560, -79.8425, -79.8375))->assertJsonValidationErrors('points');
        $check($this->box(-6.7600, -6.7560, -79.8400, -79.8350))->assertOk();
        // Con menos de 3 puntos o sin nada no se avisa: todavía se está dibujando.
        $check([[-6.7600, -79.8450], [-6.7560, -79.8400]])->assertOk();
        $this->postJson('/admin/zones/check', [])->assertOk();
    }

    public function test_the_live_check_on_edit_ignores_the_zone_itself(): void
    {
        $zone = $this->createZone('Centro', $this->box(-6.7600, -6.7560, -79.8450, -79.8400));

        $this->postJson("/admin/zones/check/{$zone->id}", ['points' => json_encode($this->box(-6.7600, -6.7560, -79.8450, -79.8400))])->assertOk();
    }

    // ------------------------------------------------------------------ Visor, listado y formulario

    public function test_the_viewer_returns_the_zone_with_its_points_and_area(): void
    {
        $zone = $this->createZone('Centro', $this->box(-6.7700, -6.7600, -79.8500, -79.8400));
        $zone->update(['description' => 'Sector centro', 'avg_waste' => 320.5]);

        $this->getJson("/admin/zones/{$zone->id}")
            ->assertOk()
            ->assertJsonPath('name', 'Centro')
            ->assertJsonPath('district', 'José Leonardo Ortiz')
            ->assertJsonPath('province', 'Chiclayo')
            ->assertJsonPath('department', 'Lambayeque')
            ->assertJsonPath('avg_waste', 320.5)
            ->assertJsonPath('status', true)
            ->assertJsonCount(4, 'points')
            ->assertJsonPath('points.0.0', -6.76)
            ->assertJsonPath('area_km2', fn ($area) => abs($area - 1.228) < 0.01)
            ->assertJsonPath('area_ha', fn ($ha) => abs($ha - 122.8) < 1.0);
    }

    public function test_the_area_matches_the_geometry_helper(): void
    {
        $zone = $this->createZone('Centro', $this->box(-6.7700, -6.7600, -79.8500, -79.8400));

        $this->assertEqualsWithDelta(ZoneGeometry::areaKm2($this->box(-6.7700, -6.7600, -79.8500, -79.8400)), $zone->areaKm2(), 5e-5); // redondeada a 4 decimales
    }

    public function test_the_cascading_selects_list_provinces_and_districts(): void
    {
        $department = Department::where('code', '14')->firstOrFail();

        $this->getJson("/admin/ubigeo/provinces?department_id={$department->id}")
            ->assertOk()->assertJsonCount(3)->assertJsonPath('0.name', 'Chiclayo')->assertJsonPath('1.name', 'Ferreñafe');

        $districts = $this->getJson("/admin/ubigeo/districts?province_id={$this->jlo->province_id}")->assertOk()->assertJsonCount(20);
        $this->assertContains('José Leonardo Ortiz', collect($districts->json())->pluck('name')->all());

        $this->getJson('/admin/ubigeo/provinces?department_id=9999')->assertOk()->assertJsonCount(0);
    }

    public function test_the_list_shows_the_ubigeo_the_points_and_the_map_button(): void
    {
        $this->createZone('Centro', $this->box(-6.7600, -6.7560, -79.8450, -79.8400))->update(['description' => 'Sector centro']);

        $row = $this->getJson('/admin/zones?draw=1&start=0&length=10', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data.0');

        $this->assertSame('Centro', $row['name']);
        $this->assertSame('José Leonardo Ortiz', $row['district']['name']);
        $this->assertSame('Chiclayo', $row['province']['name']);
        $this->assertSame('Lambayeque', $row['department']['name']);
        $this->assertSame('Sector centro', $row['description']);
        $this->assertStringContainsString('4 puntos', $row['coords_count']);
        $this->assertStringContainsString('Activa', $row['status']);
        $this->assertStringContainsString('btnVerMapa', $row['actions']);
        $this->assertStringContainsString('btnEditar', $row['actions']);
        $this->assertStringContainsString('frmEliminar', $row['actions']);
    }

    /** Columnas del listado, como las manda DataTables desde el navegador. */
    private function listColumns(): string
    {
        $columns = ['name', 'district.name', 'province.name', 'department.name'];

        return collect($columns)->map(fn ($c, $i) => "&columns[{$i}][data]={$c}&columns[{$i}][name]={$c}&columns[{$i}][searchable]=true&columns[{$i}][orderable]=true")->implode('');
    }

    public function test_the_list_can_be_searched_by_district_province_or_department(): void
    {
        $this->createZone('Centro', $this->box(-6.7600, -6.7560, -79.8450, -79.8400));

        $count = fn (string $search) => $this->getJson(
            '/admin/zones?draw=1&start=0&length=10&search[value]=' . urlencode($search) . $this->listColumns(),
            ['X-Requested-With' => 'XMLHttpRequest']
        )->assertOk()->json('recordsFiltered');

        $this->assertSame(1, $count('Leonardo'));
        $this->assertSame(1, $count('Chiclayo'));
        $this->assertSame(1, $count('Lambayeque'));
        $this->assertSame(0, $count('Miraflores'));
    }

    public function test_the_list_can_be_ordered_by_the_ubigeo_columns(): void
    {
        $this->createZone('Centro', $this->box(-6.7600, -6.7560, -79.8450, -79.8400));

        foreach ([1, 2, 3] as $column) {
            $this->getJson("/admin/zones?draw=1&start=0&length=10&order[0][column]={$column}&order[0][dir]=desc" . $this->listColumns(),
                ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertJsonPath('recordsTotal', 1);
        }
    }

    public function test_the_list_page_loads_the_map_libraries_and_the_viewer(): void
    {
        $this->get('/admin/zones')
            ->assertOk()
            ->assertSee('leaflet.js', false)
            ->assertSee('leaflet.draw.js', false)
            ->assertSee('leaflet.css', false)
            ->assertSee('id="zoneViewer"', false)
            ->assertSee('<th>Coordenadas</th>', false)
            ->assertSee('Nueva zona');
    }

    public function test_the_create_form_defaults_to_jose_leonardo_ortiz_and_shows_the_other_zones(): void
    {
        $this->createZone('Centro', $this->box(-6.7600, -6.7560, -79.8450, -79.8400));

        $html = $this->get('/admin/zones/create')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<option value="' . $this->jlo->id . '" selected="selected">Jos(é|&eacute;) Leonardo Ortiz<\/option>/', $html);
        $this->assertMatchesRegularExpression('/<option value="' . $this->jlo->province_id . '" selected="selected">Chiclayo<\/option>/', $html);
        $this->assertStringContainsString('Lambayeque', $html);
        $this->assertStringContainsString('id="zoneMap"', $html);
        preg_match('/data-refs="([^"]*)"/', $html, $refs);
        $this->assertStringContainsString('Centro', html_entity_decode($refs[1] ?? '')); // la zona existente va como referencia en el mapa
        // El mapa avisa de que no se dibuja encima de otras zonas: el punto se ajusta a su borde.
        $this->assertStringContainsString('no se puede dibujar encima de ellas', $html);
        // Solo los departamentos con provincias cargadas: no se llega a un selector vacío.
        $this->assertStringNotContainsString('Amazonas', $html);
    }

    public function test_the_edit_form_does_not_list_the_zone_itself_as_a_reference(): void
    {
        $zone = $this->createZone('Centro', $this->box(-6.7600, -6.7560, -79.8450, -79.8400));
        $this->createZone('Norte', $this->box(-6.7500, -6.7470, -79.8450, -79.8400));

        $html = $this->get("/admin/zones/{$zone->id}/edit")->assertOk()->getContent();

        preg_match('/data-refs="([^"]*)"/', $html, $refs);
        $references = html_entity_decode($refs[1] ?? '');
        $this->assertStringContainsString('Norte', $references);
        $this->assertStringNotContainsString('Centro', $references);
        $this->assertStringContainsString('value="Centro"', $html);
    }

    // ------------------------------------------------------------------ Datos iniciales

    public function test_the_ubigeo_seeder_loads_departments_provinces_and_districts(): void
    {
        $this->assertSame(25, Department::count());
        $this->assertSame(3, Province::count());
        $this->assertSame(38, District::count());
        $this->assertSame(['Chiclayo', 'Ferreñafe', 'Lambayeque'], Province::orderBy('code')->pluck('name')->all());
        $this->assertSame('Lambayeque', $this->jlo->province->department->name);

        // Correrlo otra vez no duplica nada.
        $this->seed(UbigeoSeeder::class);
        $this->assertSame(25, Department::count());
        $this->assertSame(38, District::count());
    }

    public function test_the_seeded_zones_are_around_jose_leonardo_ortiz_and_do_not_overlap(): void
    {
        $this->seed(ZoneSeeder::class);

        $zones = Zone::with(['coords', 'district'])->get();
        $this->assertSame(['Zona 1', 'Zona 2', 'Zona 3', 'Zona 4', 'Zona 5', 'Zona 6'], $zones->pluck('name')->sort()->values()->all());

        foreach ($zones as $zone) {
            $this->assertSame('José Leonardo Ortiz', $zone->district->name);
            $this->assertGreaterThanOrEqual(3, $zone->coords->count(), "«{$zone->name}» necesita al menos 3 puntos.");
            $this->assertTrue(ZoneGeometry::isSimple($zone->points()), "El perímetro de «{$zone->name}» se cruza consigo mismo.");

            // Las zonas las dibujó la municipalidad a mano sobre el mapa, así que no se exige que calcen con el límite oficial
            // (algún vértice puede quedar unos metros fuera); solo que estén en el casco urbano del distrito.
            foreach ($zone->points() as [$lat, $lng]) {
                $this->assertTrue($lat > -6.78 && $lat < -6.74 && $lng > -79.88 && $lng < -79.82, "«{$zone->name}» tiene un punto lejos del distrito ({$lat}, {$lng}).");
            }
        }

        foreach ($zones as $a) {
            foreach ($zones as $b) {
                if ($a->id < $b->id) {
                    $this->assertLessThanOrEqual(Zone::MAX_OVERLAP, ZoneGeometry::overlapRatio($a->points(), $b->points()), "«{$a->name}» y «{$b->name}» se cruzan.");
                }
            }
        }
    }

    public function test_the_zone_seeder_does_not_overwrite_a_perimeter_adjusted_by_hand(): void
    {
        $this->seed(ZoneSeeder::class);
        $zone = Zone::where('name', 'Zona 1')->firstOrFail();
        $zone->syncPoints([[-6.7570, -79.8420], [-6.7570, -79.8410], [-6.7580, -79.8410]]);

        $this->seed(ZoneSeeder::class);

        $this->assertCount(3, $zone->fresh()->coords);
        $this->assertSame(6, Zone::count());
    }
}
