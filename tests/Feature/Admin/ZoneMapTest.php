<?php

namespace Tests\Feature\Admin;

use App\Models\District;
use App\Models\Zone;
use Database\Seeders\UbigeoSeeder;

/** «Ver mapa de zonas»: el explorador que muestra todas las zonas registradas en un mapa, con filtros de ubicación. */
class ZoneMapTest extends AdminTestCase
{
    private District $jlo;
    private District $chiclayo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UbigeoSeeder::class);
        $this->jlo = District::with('province')->where('code', '140105')->firstOrFail();
        $this->chiclayo = District::with('province')->where('code', '140101')->firstOrFail();
    }

    private function zone(string $name, District $district, bool $active = true, ?string $description = null): Zone
    {
        $zone = Zone::create([
            'name' => $name, 'department_id' => $district->province->department_id, 'province_id' => $district->province_id,
            'district_id' => $district->id, 'status' => $active, 'description' => $description,
        ]);
        $zone->syncPoints([[-6.7600, -79.8450], [-6.7560, -79.8450], [-6.7560, -79.8400]]);

        return $zone;
    }

    public function test_the_zones_page_has_the_map_explorer(): void
    {
        $this->get('/admin/zones')
            ->assertOk()
            ->assertSee('Ver mapa de zonas')
            ->assertSee('Explorador de zonas geográficas')
            ->assertSee('Filtros de búsqueda')
            ->assertSee('Departamento')
            ->assertSee('Provincia')
            ->assertSee('Distrito')
            ->assertSee('Estadísticas')
            ->assertSee('Zonas encontradas')
            ->assertSee('Total puntos')
            ->assertSee('Leyenda del mapa')
            ->assertSee('Distrito seleccionado')
            ->assertSee('Cerrar');
    }

    public function test_the_explorer_starts_in_jose_leonardo_ortiz(): void
    {
        $html = $this->get('/admin/zones')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<option value="' . $this->jlo->id . '" selected>José Leonardo Ortiz<\/option>/', $html);
        $this->assertMatchesRegularExpression('/<option value="' . $this->jlo->province_id . '" selected>Chiclayo<\/option>/', $html);
        $this->assertStringContainsString('Todas las provincias', $html);
        $this->assertStringContainsString('Todos los distritos', $html);
    }

    public function test_without_filters_it_returns_every_zone_with_its_points(): void
    {
        $this->zone('Zona Norte', $this->jlo, description: 'Casco urbano');
        $this->zone('Zona Centro', $this->chiclayo, active: false);

        $json = $this->getJson('/admin/zones/map')->assertOk();

        $this->assertSame(['Zona Centro', 'Zona Norte'], collect($json->json('zones'))->pluck('name')->all());
        $this->assertSame('', $json->json('place'));

        $norte = collect($json->json('zones'))->firstWhere('name', 'Zona Norte');
        $this->assertTrue($norte['status']);
        $this->assertSame('Casco urbano', $norte['description']);
        $this->assertSame([[-6.76, -79.845], [-6.756, -79.845], [-6.756, -79.84]], $norte['points']);
        $this->assertFalse(collect($json->json('zones'))->firstWhere('name', 'Zona Centro')['status']);
    }

    public function test_it_filters_by_district_and_names_the_place(): void
    {
        $this->zone('Zona Norte', $this->jlo);
        $this->zone('Zona Centro', $this->chiclayo);

        $json = $this->getJson("/admin/zones/map?department_id={$this->jlo->province->department_id}&province_id={$this->jlo->province_id}&district_id={$this->jlo->id}")->assertOk();

        $this->assertSame(['Zona Norte'], collect($json->json('zones'))->pluck('name')->all());
        $this->assertSame('José Leonardo Ortiz, Chiclayo, Lambayeque', $json->json('place'));
    }

    public function test_it_filters_by_province_and_by_department(): void
    {
        $this->zone('Zona Norte', $this->jlo);
        $this->zone('Zona Centro', $this->chiclayo);
        $lambayeque = District::with('province')->where('code', '140301')->firstOrFail();
        $this->zone('Zona Lambayeque', $lambayeque);

        $province = $this->getJson("/admin/zones/map?province_id={$this->jlo->province_id}")->assertOk();
        $this->assertSame(['Zona Centro', 'Zona Norte'], collect($province->json('zones'))->pluck('name')->all());
        $this->assertSame('Chiclayo, Lambayeque', $province->json('place'));

        $department = $this->getJson("/admin/zones/map?department_id={$this->jlo->province->department_id}")->assertOk();
        $this->assertCount(3, $department->json('zones'));
        $this->assertSame('Lambayeque', $department->json('place'));
    }

    public function test_a_place_without_zones_returns_an_empty_list(): void
    {
        $this->zone('Zona Norte', $this->jlo);

        $this->getJson("/admin/zones/map?district_id={$this->chiclayo->id}")->assertOk()->assertJsonPath('zones', []);
    }

    public function test_the_map_route_is_not_mistaken_for_a_zone(): void
    {
        $this->getJson('/admin/zones/map')->assertOk()->assertJsonStructure(['place', 'zones']);
    }

    public function test_the_map_requires_a_signed_in_administrator(): void
    {
        auth()->logout();

        $this->getJson('/admin/zones/map')->assertUnauthorized();
    }
}
