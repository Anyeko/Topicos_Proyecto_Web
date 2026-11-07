<?php

namespace Tests\Feature\Admin;

use App\Models\Attendance;
use App\Models\Brand;
use App\Models\Profile;
use App\Models\User;

/**
 * Los listados piden sus datos con un POST «disfrazado» de GET (`_method=GET`, ver crud-scripts.blade.php): con 9 o más columnas
 * DataTables genera direcciones de más de 2048 caracteres y IIS las rechaza con 404. El POST llega al mismo `index`, con los
 * mismos permisos y filtros, pero con los parámetros en el cuerpo.
 */
class ListRequestMethodTest extends AdminTestCase
{
    /** Los parámetros que manda DataTables para una tabla de «$columns» columnas (todas sin orden ni búsqueda propia). */
    private function dataTablesBody(int $columns, array $extra = []): array
    {
        $list = [];
        foreach (range(0, $columns - 1) as $i) {
            $list[] = ['data' => "c{$i}", 'name' => "c{$i}", 'searchable' => 'false', 'orderable' => 'false', 'search' => ['value' => '', 'regex' => 'false']];
        }

        return array_merge([
            '_method' => 'GET', 'draw' => '7', 'start' => '0', 'length' => '10',
            'columns' => $list, 'search' => ['value' => '', 'regex' => 'false'],
        ], $extra);
    }

    private function postAsGet(string $url, array $body)
    {
        return $this->post($url, $body, ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']);
    }

    public function test_the_paging_comes_from_the_body_and_the_draw_is_echoed(): void
    {
        foreach (range(1, 5) as $i) {
            Brand::create(['name' => "Marca {$i}"]);
        }

        $response = $this->postAsGet('/admin/brands', $this->dataTablesBody(30, ['length' => '2']))->assertOk();

        $this->assertSame(7, $response->json('draw'));
        $this->assertSame(5, $response->json('recordsTotal'));
        $this->assertCount(2, $response->json('data'));
    }

    public function test_the_query_string_of_such_a_table_would_be_too_long_for_iis_but_the_body_has_no_limit(): void
    {
        $body = $this->dataTablesBody(30);

        $this->assertGreaterThan(2048, strlen(http_build_query($body)), 'Como GET superaría los 2048 caracteres de IIS');
        $this->postAsGet('/admin/vehicles', $body)->assertOk()->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);
    }

    public function test_it_answers_the_same_as_the_get_request(): void
    {
        Brand::create(['name' => 'Volvo']);
        Brand::create(['name' => 'Mack']);

        $get = $this->getJson('/admin/brands?draw=3&start=0&length=10', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $post = $this->postAsGet('/admin/brands', $this->dataTablesBody(2, ['draw' => '3']))->assertOk();

        $this->assertSame($get->json('recordsTotal'), $post->json('recordsTotal'));
        $this->assertSame($get->json('data.0.name'), $post->json('data.0.name'));
    }

    public function test_the_filters_of_a_list_also_work_from_the_body(): void
    {
        $person = $this->makePerson(['name' => 'Rosa', 'lastname' => 'Quispe']);
        $other = $this->makePerson(['name' => 'Mario', 'lastname' => 'Luna']);
        foreach ([$person, $other] as $user) {
            Attendance::create([
                'user_id' => $user->id, 'marked_at' => '2027-03-01 06:00:00', 'type' => Attendance::IN,
                'status' => Attendance::PRESENT, 'source' => Attendance::SOURCE_ADMIN,
            ]);
        }

        $filters = ['from' => '2027-03-01', 'to' => '2027-03-01'];

        $this->assertSame(2, $this->postAsGet('/admin/attendances', $this->dataTablesBody(19, $filters))->json('recordsFiltered'));
        $this->assertSame(1, $this->postAsGet('/admin/attendances', $this->dataTablesBody(19, $filters + ['person' => 'Quispe']))->json('recordsFiltered'));
        $this->assertSame(0, $this->postAsGet('/admin/attendances', $this->dataTablesBody(19, ['from' => '2027-03-02', 'to' => '2027-03-02']))->json('recordsFiltered'));
    }

    public function test_the_validation_of_a_filter_still_applies(): void
    {
        $this->postAsGet('/admin/attendances', $this->dataTablesBody(19, ['from' => 'no es una fecha']))
            ->assertStatus(422)->assertJsonValidationErrors('from');
    }

    public function test_the_permission_of_the_list_is_still_required(): void
    {
        $profile = Profile::create(['name' => 'Solo vehiculos']);
        $profile->syncPermissions(['vehicles.view']);
        $this->signOut();
        $this->actingAs(User::factory()->withProfile($profile->name)->create()->fresh());

        $this->postAsGet('/admin/vehicles', $this->dataTablesBody(15))->assertOk();
        $this->postAsGet('/admin/brands', $this->dataTablesBody(7))->assertStatus(403)->assertJsonPath('permissions.0', 'brands.view');
    }

    public function test_a_guest_is_not_served(): void
    {
        $this->signOut();

        $this->postAsGet('/admin/brands', $this->dataTablesBody(7))->assertStatus(401);
    }

    public function test_every_list_page_loads_its_table_through_the_post_and_keeps_its_own_filters(): void
    {
        $page = $this->get('/admin/attendances')->assertOk();

        $page->assertSee("type: 'POST'", false)->assertSee("d._method = 'GET'", false);
        // El filtro propio de la página (fechas y persona) sigue enviándose con el resto de los datos.
        $page->assertSee('d.from = $("#filterFrom").val()', false);
        // Una página sin filtros propios no deja una función suelta.
        $this->assertMatchesRegularExpression('/const extraData =\s*null\s*;/', $this->get('/admin/brands')->assertOk()->getContent());
        $this->assertDoesNotMatchRegularExpression('/const extraData =\s*null\s*;/', $page->getContent());
    }
}
