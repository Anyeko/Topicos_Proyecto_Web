<?php

namespace Tests\Feature\Admin;

use App\Models\Citizen;
use App\Models\Incident;
use App\Models\Profile;
use App\Models\Programming;
use App\Models\Tour;
use App\Models\TourPoint;
use App\Models\TourRating;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Panel de recorridos: la lista con sus filtros, el detalle con la ruta (lo que quedó fuera de la zona), el seguimiento en vivo y las
 * incidencias con su foto. Es solo consulta; el recorrido lo maneja el conductor desde la app.
 *
 * La zona de las pruebas es un triángulo cerca de (-6.758, -79.844); «hoy» es el lunes 1 de marzo de 2027 a las 09:00 (Lima).
 */
class TourPanelTest extends ProgrammingTestCase
{
    private const INSIDE = [-6.7570, -79.8448];
    private const OUTSIDE = [-6.7835, -79.8466];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->travelTo(Carbon::parse(self::MONDAY . ' 09:00', 'America/Lima'));
    }

    /** Un recorrido de una programación nueva (en curso si no se indica «finished_at»). */
    private function tour(string $date = self::MONDAY, array $overrides = [], ?Programming $programming = null): Tour
    {
        $programming ??= $this->programming($this->group(), $date);
        $this->attend($programming);

        $tour = Tour::create(array_merge([
            'programming_id' => $programming->id,
            'driver_id' => $programming->driver_id,
            'started_at' => $programming->date->copy()->setTime(6, 10),
        ], $overrides));

        // Como en la vida real: el recorrido se anota con la hora en que empezó (después la API lo actualiza con cada lote de puntos,
        // y de ahí sale la «última señal» del seguimiento en vivo).
        $tour->forceFill(['created_at' => $tour->started_at, 'updated_at' => $tour->started_at])->saveQuietly();

        return $tour;
    }

    private function finishedTour(string $date = self::MONDAY, array $overrides = []): Tour
    {
        return $this->tour($date, array_merge([
            'finished_at' => Carbon::parse($date . ' 13:40', 'America/Lima'), 'observation' => 'Sin novedades.', 'distance_m' => 12340,
        ], $overrides));
    }

    private function point(Tour $tour, array $at, string $time): TourPoint
    {
        return TourPoint::create(['tour_id' => $tour->id, 'latitude' => $at[0], 'longitude' => $at[1], 'recorded_at' => self::MONDAY . ' ' . $time]);
    }

    private function list(array $extra = [])
    {
        $columns = array_map(fn (int $i) => ['data' => "c{$i}", 'name' => "c{$i}", 'searchable' => 'false', 'orderable' => 'false', 'search' => ['value' => '', 'regex' => 'false']], range(0, 10));

        return $this->post('/admin/tours', array_merge([
            '_method' => 'GET', 'draw' => '1', 'start' => '0', 'length' => '25', 'columns' => $columns, 'search' => ['value' => '', 'regex' => 'false'],
        ], $extra), ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']);
    }

    // ---- Lista --------------------------------------------------------------------------------------------------------

    public function test_the_page_has_the_filters_and_the_link_to_the_live_view(): void
    {
        $this->zone('Zona Norte');

        $this->get('/admin/tours')
            ->assertOk()
            ->assertSee('Recorridos')
            ->assertSee('id="filterFrom"', false)
            ->assertSee('id="filterState"', false)
            ->assertSee('Zona Norte')
            ->assertSee(route('admin.tours.live'), false);
    }

    public function test_the_list_shows_the_state_of_each_tour(): void
    {
        $this->finishedTour('2027-03-01');
        $paused = $this->tour('2027-03-03');
        $paused->pauses()->create(['reason' => 'almuerzo', 'started_at' => '2027-03-01 08:30:00']);
        $this->tour('2027-03-05');

        $rows = $this->list(['from' => '2027-02-01', 'to' => '2027-03-31'])->assertOk()->json('data');

        $this->assertCount(3, $rows);
        $states = collect($rows)->map(fn (array $row) => strip_tags($row['state']))->all();
        $this->assertContains('Finalizado', $states);
        $this->assertContains('En pausaAlmuerzo o descanso', $states);
        $this->assertContains('En ruta', $states);
    }

    public function test_a_finished_tour_shows_its_distance_duration_and_incidents(): void
    {
        $tour = $this->finishedTour();
        $tour->incidents()->create(['type' => 'via_bloqueada', 'reported_at' => '2027-03-01 08:00:00']);
        $tour->incidents()->create(['type' => 'otro', 'reported_at' => '2027-03-01 08:30:00']);

        $row = $this->list(['from' => '2027-03-01', 'to' => '2027-03-01'])->assertOk()->json('data.0');

        $this->assertStringContainsString('12,3 km', $row['distance']);
        $this->assertStringContainsString('7 h 30 min', $row['duration']);
        $this->assertStringContainsString('2', strip_tags($row['incidents']));
        $this->assertStringContainsString(route('admin.tours.show', $tour), $row['actions']);
    }

    public function test_the_filters_narrow_the_list_by_date_zone_and_state(): void
    {
        $this->finishedTour('2027-03-01');
        $this->tour('2027-03-03');

        $this->assertCount(1, $this->list(['from' => '2027-03-02', 'to' => '2027-03-31'])->json('data'));
        $this->assertCount(1, $this->list(['from' => '2027-02-01', 'to' => '2027-03-31', 'state' => 'finished'])->json('data'));
        $this->assertCount(1, $this->list(['from' => '2027-02-01', 'to' => '2027-03-31', 'state' => 'running'])->json('data'));
        $this->assertCount(0, $this->list(['from' => '2027-02-01', 'to' => '2027-03-31', 'state' => 'paused'])->json('data'));

        $zoneId = Tour::first()->programming->zone_id;
        $this->assertCount(2, $this->list(['from' => '2027-02-01', 'to' => '2027-03-31', 'zone' => $zoneId])->json('data'));
        $this->assertCount(0, $this->list(['from' => '2027-02-01', 'to' => '2027-03-31', 'zone' => $zoneId + 99])->json('data'));
    }

    public function test_an_invalid_state_or_date_is_rejected(): void
    {
        $this->list(['state' => 'volando'])->assertUnprocessable();
        $this->list(['from' => '01/03/2027'])->assertUnprocessable();
    }

    public function test_the_search_looks_at_the_number_the_zone_and_the_driver(): void
    {
        $tour = $this->finishedTour();
        $other = $this->tour('2027-03-03');
        $term = fn (string $value) => ['from' => '2027-02-01', 'to' => '2027-03-31', 'search' => ['value' => $value, 'regex' => 'false']];

        $this->assertCount(1, $this->list($term('#' . $tour->id))->json('data'));
        $this->assertCount(1, $this->list($term($other->programming->driver->lastname))->json('data'));
        $this->assertCount(0, $this->list($term('zzz-no-existe'))->json('data'));
    }

    // ---- Detalle ------------------------------------------------------------------------------------------------------

    public function test_the_detail_shows_the_summary_the_crew_the_observation_and_the_stops(): void
    {
        $tour = $this->finishedTour();
        $tour->pauses()->create(['reason' => 'almuerzo', 'started_at' => '2027-03-01 11:00:00', 'ended_at' => '2027-03-01 11:45:00']);
        $incident = $tour->incidents()->create(['type' => 'falla_vehiculo', 'note' => 'Se recalentó el motor', 'latitude' => -6.757, 'longitude' => -79.8448, 'reported_at' => '2027-03-01 09:10:00']);

        $this->get("/admin/tours/{$tour->id}")
            ->assertOk()
            ->assertSee("Recorrido #{$tour->id}")
            ->assertSee($tour->programming->zone->name)
            ->assertSee('Sin novedades.')
            ->assertSee('Almuerzo o descanso')
            ->assertSee('Falla del vehículo')
            ->assertSee('Se recalentó el motor')
            ->assertSee('12,3 km')
            ->assertSee($tour->programming->driver->full_name)
            ->assertSee('id="incident-' . $incident->id . '"', false);
    }

    public function test_the_route_marks_what_was_outside_the_zone(): void
    {
        $tour = $this->finishedTour();
        $inside = $this->point($tour, self::INSIDE, '06:10:00');
        $outside = $this->point($tour, self::OUTSIDE, '06:10:05');

        $payload = $this->get("/admin/tours/{$tour->id}")->assertOk()->viewData('payload');

        $this->assertSame([$inside->id, $outside->id], array_column($payload['points'], 0));
        $this->assertSame([0, 1], array_column($payload['points'], 3));   // 0 = dentro, 1 = fuera de la zona
        $this->assertCount(3, $payload['zone']);
        $this->assertFalse($payload['live']);
    }

    public function test_the_percentage_inside_the_zone_is_shown(): void
    {
        $tour = $this->finishedTour();
        $this->point($tour, self::INSIDE, '06:10:00');
        $this->point($tour, self::INSIDE, '06:10:05');
        $this->point($tour, self::INSIDE, '06:10:10');
        $this->point($tour, self::OUTSIDE, '06:10:15');

        $this->get("/admin/tours/{$tour->id}")->assertOk()->assertSee('75 %')->assertSee('Dentro de la zona');
    }

    public function test_the_incident_markers_come_with_their_photo_address(): void
    {
        $tour = $this->finishedTour();
        $withPhoto = $tour->incidents()->create(['type' => 'accidente', 'latitude' => -6.757, 'longitude' => -79.8448, 'photo_path' => 'incidents/1/a.jpg', 'reported_at' => '2027-03-01 09:00:00']);

        $payload = $this->get("/admin/tours/{$tour->id}")->viewData('payload');

        $this->assertSame(route('admin.incidents.photo', $withPhoto), $payload['incidents'][0]['photo']);
        $this->assertSame('Accidente', $payload['incidents'][0]['label']);
    }

    public function test_a_tour_in_progress_is_live_and_a_finished_one_is_not(): void
    {
        $running = $this->tour('2027-03-01');
        $finished = $this->finishedTour('2027-03-03');

        $this->get("/admin/tours/{$running->id}")->assertOk()->assertSee('En vivo')->assertSee('En ruta');
        $this->assertTrue($this->get("/admin/tours/{$running->id}")->viewData('payload')['live']);
        $this->get("/admin/tours/{$finished->id}")->assertOk()->assertDontSee('se actualiza cada 10 s');
    }

    public function test_an_unknown_or_non_numeric_tour_is_a_404(): void
    {
        $this->get('/admin/tours/9999')->assertNotFound();
        $this->get('/admin/tours/abc')->assertNotFound();
    }

    // ---- Seguimiento (lo nuevo desde la última vez) -------------------------------------------------------------------

    public function test_the_track_only_returns_the_points_after_the_given_one(): void
    {
        $tour = $this->tour();
        $first = $this->point($tour, self::INSIDE, '09:00:00');
        $second = $this->point($tour, self::INSIDE, '09:00:05');
        $third = $this->point($tour, self::OUTSIDE, '09:00:10');

        $all = $this->getJson("/admin/tours/{$tour->id}/track")->assertOk();
        $this->assertSame([$first->id, $second->id, $third->id], array_column($all->json('points'), 0));

        $new = $this->getJson("/admin/tours/{$tour->id}/track?after={$second->id}")->assertOk();
        $this->assertSame([$third->id], array_column($new->json('points'), 0));
        $this->assertSame([1], array_column($new->json('points'), 3));          // el nuevo está fuera de la zona
        $new->assertJsonPath('state', 'running')
            ->assertJsonPath('points_total', 3)
            ->assertJsonPath('inside_pct', 67)
            ->assertJsonPath('state_label', 'En ruta');
    }

    public function test_an_incident_reported_while_the_tour_page_is_open_arrives_with_the_next_track_request(): void
    {
        $tour = $this->tour();

        $before = $this->getJson("/admin/tours/{$tour->id}/track")->assertOk();
        $this->assertSame(0, $before->json('incidents_total'));
        $this->assertSame([], $before->json('incidents'));

        $incident = $tour->incidents()->create([
            'type' => 'via_bloqueada', 'note' => 'Obras en la vía', 'latitude' => -6.757, 'longitude' => -79.8448,
            'photo_path' => 'incidents/1/a.jpg', 'reported_at' => '2027-03-01 09:10:00',
        ]);

        $after = $this->getJson("/admin/tours/{$tour->id}/track")->assertOk();
        $after->assertJsonPath('incidents_total', 1)
            ->assertJsonPath('incidents.0.id', $incident->id)
            ->assertJsonPath('incidents.0.label', 'Vía bloqueada')
            ->assertJsonPath('incidents.0.note', 'Obras en la vía')
            ->assertJsonPath('incidents.0.time', '09:10')
            ->assertJsonPath('incidents.0.photo', route('admin.incidents.photo', $incident));
    }

    public function test_the_lists_of_tours_and_incidents_refresh_themselves(): void
    {
        $this->get('/admin/tours')->assertOk()->assertSee('is-silent', false)->assertSee('window.crudTable.ajax.reload(null, false)', false);
        $this->get('/admin/incidents')->assertOk()->assertSee('is-silent', false)->assertSee('window.crudTable.ajax.reload(null, false)', false);
    }

    public function test_the_track_reports_a_pause_and_a_finished_tour(): void
    {
        $tour = $this->tour();
        $tour->pauses()->create(['reason' => 'averia', 'started_at' => '2027-03-01 08:00:00']);

        $this->getJson("/admin/tours/{$tour->id}/track")->assertOk()
            ->assertJsonPath('state', 'paused')
            ->assertJsonPath('pause_reason', 'Avería del vehículo');

        $finished = $this->finishedTour('2027-03-03');
        $this->getJson("/admin/tours/{$finished->id}/track")->assertOk()
            ->assertJsonPath('state', 'finished')->assertJsonPath('distance_m', 12340);
    }

    public function test_the_track_validates_the_after_parameter(): void
    {
        $tour = $this->tour();

        $this->getJson("/admin/tours/{$tour->id}/track?after=abc")->assertUnprocessable();
        $this->getJson("/admin/tours/{$tour->id}/track?after=-4")->assertUnprocessable();
    }

    // ---- En vivo ------------------------------------------------------------------------------------------------------

    public function test_the_live_page_loads(): void
    {
        $this->get('/admin/tours/live')->assertOk()
            ->assertSee('Recorridos en vivo')
            ->assertSee('id="lvMap"', false)
            ->assertSee('id="lvList"', false)
            // La dirección de los datos va dentro del script (JSON escapa las barras).
            ->assertSee(str_replace('/', '\/', route('admin.tours.live.data')), false);
    }

    public function test_the_live_data_only_has_the_tours_in_progress_with_their_last_position(): void
    {
        $running = $this->tour('2027-03-01');
        $this->point($running, self::INSIDE, '08:00:00');
        $this->point($running, self::INSIDE, '08:59:30');   // la última: hace 30 s
        $this->finishedTour('2027-03-03');

        $response = $this->getJson('/admin/tours/live/data')->assertOk();

        $response->assertJsonPath('total', 1)
            ->assertJsonPath('items.0.id', $running->id)
            ->assertJsonPath('items.0.state', 'running')
            ->assertJsonPath('items.0.position.at', '08:59:30')
            ->assertJsonPath('items.0.position.seconds_ago', 30)
            ->assertJsonPath('items.0.position.lost', false)
            ->assertJsonPath('items.0.position.outside', false);
        $this->assertCount(3, $response->json('items.0.polygon'));
    }

    public function test_the_live_data_flags_a_vehicle_outside_its_zone_or_without_signal(): void
    {
        $out = $this->tour('2027-03-01');
        $this->point($out, self::OUTSIDE, '08:59:50');

        $lost = $this->tour('2027-03-03');
        $this->point($lost, self::INSIDE, '08:50:00');       // hace 10 minutos
        // Su app tampoco envió nada desde entonces (el recorrido de este ejemplo es de otra fecha, así que se fija a mano).
        Tour::whereKey($lost->id)->update(['updated_at' => '2027-03-01 08:50:00']);

        $items = collect($this->getJson('/admin/tours/live/data')->json('items'))->keyBy('id');

        $this->assertTrue($items[$out->id]['position']['outside']);
        $this->assertFalse($items[$out->id]['position']['lost']);
        $this->assertTrue($items[$lost->id]['position']['lost']);
    }

    public function test_a_stopped_vehicle_that_keeps_reporting_is_not_reported_as_without_signal(): void
    {
        $tour = $this->tour();
        // Llegó hace una hora y no se ha movido: la API ya no guarda más puntos de ese lugar...
        $this->point($tour, self::INSIDE, '08:00:00');
        // ...pero su app envió un lote hace 20 segundos (la API lo anota en el recorrido).
        Tour::whereKey($tour->id)->update(['updated_at' => '2027-03-01 08:59:40']);

        $this->getJson('/admin/tours/live/data')->assertOk()
            ->assertJsonPath('items.0.position.at', '08:00:00')
            ->assertJsonPath('items.0.position.seen_at', '08:59:40')
            ->assertJsonPath('items.0.position.seconds_ago', 20)
            ->assertJsonPath('items.0.position.lost', false);
    }

    public function test_a_paused_vehicle_is_not_reported_as_without_signal(): void
    {
        $tour = $this->tour();
        $this->point($tour, self::INSIDE, '08:00:00');
        $tour->pauses()->create(['reason' => 'almuerzo', 'started_at' => '2027-03-01 08:05:00']);

        $this->getJson('/admin/tours/live/data')->assertOk()
            ->assertJsonPath('items.0.state', 'paused')
            ->assertJsonPath('items.0.pause_reason', 'Almuerzo o descanso')
            ->assertJsonPath('items.0.position.lost', false);
    }

    public function test_a_tour_that_has_not_sent_any_point_has_no_position_yet(): void
    {
        $this->tour();

        $this->getJson('/admin/tours/live/data')->assertOk()->assertJsonPath('items.0.position', null);
    }

    public function test_without_tours_in_progress_the_live_data_is_empty(): void
    {
        $this->getJson('/admin/tours/live/data')->assertOk()->assertJsonPath('total', 0)->assertJsonPath('items', []);
    }

    // ---- Incidencias --------------------------------------------------------------------------------------------------

    private function incidentList(array $extra = [])
    {
        $columns = array_map(fn (int $i) => ['data' => "c{$i}", 'name' => "c{$i}", 'searchable' => 'false', 'orderable' => 'false', 'search' => ['value' => '', 'regex' => 'false']], range(0, 7));

        return $this->post('/admin/incidents', array_merge([
            '_method' => 'GET', 'draw' => '1', 'start' => '0', 'length' => '25', 'columns' => $columns, 'search' => ['value' => '', 'regex' => 'false'],
        ], $extra), ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']);
    }

    public function test_the_incidents_page_and_list_work(): void
    {
        $tour = $this->tour();
        Storage::disk('local')->put('incidents/1/a.jpg', 'x');
        $tour->incidents()->create(['type' => 'via_bloqueada', 'note' => 'Obras', 'reported_at' => '2027-03-01 08:00:00', 'photo_path' => 'incidents/1/a.jpg']);
        $tour->incidents()->create(['type' => 'otro', 'reported_at' => '2027-03-01 08:30:00']);

        $this->get('/admin/incidents')->assertOk()->assertSee('Incidencias')->assertSee('Vía bloqueada');

        $rows = $this->incidentList(['from' => '2027-03-01', 'to' => '2027-03-01'])->assertOk()->json('data');
        $this->assertCount(2, $rows);

        $withPhoto = collect($rows)->first(fn (array $row) => str_contains($row['photo'], '<img'));
        $this->assertStringContainsString('/photo', $withPhoto['photo']);
        $this->assertStringContainsString('Obras', $withPhoto['note']);
        $this->assertStringContainsString("#{$tour->id}", $withPhoto['tour']);
    }

    public function test_the_incident_filters_by_date_and_type(): void
    {
        $tour = $this->tour();
        $tour->incidents()->create(['type' => 'via_bloqueada', 'reported_at' => '2027-03-01 08:00:00']);
        $tour->incidents()->create(['type' => 'accidente', 'reported_at' => '2027-02-10 08:00:00']);

        $this->assertCount(1, $this->incidentList(['from' => '2027-03-01', 'to' => '2027-03-31'])->json('data'));
        $this->assertCount(1, $this->incidentList(['from' => '2027-01-01', 'to' => '2027-03-31', 'type' => 'accidente'])->json('data'));
        $this->incidentList(['type' => 'robo'])->assertUnprocessable();
    }

    public function test_the_photo_is_delivered_from_the_private_disk_to_whoever_may_see_incidents(): void
    {
        $tour = $this->tour();
        Storage::disk('local')->put('incidents/1/a.jpg', 'contenido-de-la-foto');
        $incident = $tour->incidents()->create(['type' => 'otro', 'reported_at' => '2027-03-01 08:00:00', 'photo_path' => 'incidents/1/a.jpg']);

        $response = $this->get("/admin/incidents/{$incident->id}/photo")->assertOk();
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->assertSame('contenido-de-la-foto', $response->streamedContent());
    }

    public function test_an_incident_without_photo_or_with_a_missing_file_is_a_404(): void
    {
        $tour = $this->tour();
        $none = $tour->incidents()->create(['type' => 'otro', 'reported_at' => '2027-03-01 08:00:00']);
        $missing = $tour->incidents()->create(['type' => 'otro', 'reported_at' => '2027-03-01 08:01:00', 'photo_path' => 'incidents/1/no-esta.jpg']);

        $this->get("/admin/incidents/{$none->id}/photo")->assertNotFound();
        $this->get("/admin/incidents/{$missing->id}/photo")->assertNotFound();
    }

    // ---- Calificación de los vecinos (app del ciudadano) ---------------------------------------------------------------

    private function rate(Tour $tour, int $stars, ?string $comment = null, array $citizen = []): TourRating
    {
        return TourRating::create([
            'tour_id' => $tour->id, 'citizen_id' => Citizen::factory()->create($citizen)->id, 'stars' => $stars, 'comment' => $comment,
        ]);
    }

    public function test_the_list_shows_how_the_neighbors_rated_each_tour(): void
    {
        $rated = $this->finishedTour('2027-03-01');
        $notRated = $this->finishedTour('2027-03-03');
        foreach ([5, 4, 4] as $stars) {
            $this->rate($rated, $stars);
        }

        $rows = collect($this->list()->assertOk()->json('data'));
        $ratedRow = $rows->first(fn (array $row) => str_contains($row['id'], '#' . $rated->id . '<'));
        $notRatedRow = $rows->first(fn (array $row) => str_contains($row['id'], '#' . $notRated->id . '<'));

        // (5 + 4 + 4) / 3 = 4,3 con tres calificaciones.
        $this->assertStringContainsString('4.3', $ratedRow['rating']);
        $this->assertStringContainsString('(3)', $ratedRow['rating']);
        $this->assertStringNotContainsString('star', $notRatedRow['rating']);
        $this->assertStringContainsString('—', $notRatedRow['rating']);
    }

    public function test_the_detail_shows_the_rating_and_the_comments_of_the_neighbors(): void
    {
        $tour = $this->finishedTour();
        $this->rate($tour, 5, 'Buen servicio, llegaron a tiempo.', ['name' => 'Rosa', 'lastname' => 'Díaz']);
        $this->rate($tour, 4, null, ['name' => 'Luis', 'lastname' => 'Rojas']);

        $this->get("/admin/tours/{$tour->id}")->assertOk()
            ->assertSee('Calificación de los vecinos')
            ->assertSee('4.5')
            ->assertSee('2 calificaciones')
            ->assertSee('Buen servicio, llegaron a tiempo.')
            ->assertSee('Rosa Díaz')
            ->assertSee('Luis Rojas');
    }

    public function test_the_detail_says_when_nobody_rated_the_tour_yet(): void
    {
        $finished = $this->finishedTour('2027-03-01');
        $running = $this->tour('2027-03-03');

        $this->get("/admin/tours/{$finished->id}")->assertOk()->assertSee('Ningún vecino calificó este recorrido todavía.');
        $this->get("/admin/tours/{$running->id}")->assertOk()->assertSee('Los vecinos podrán calificarlo cuando termine.');
    }

    // ---- Desde Programaciones: el recorrido de esa programación --------------------------------------------------------

    /** Lo que trae la columna de acciones de cada programación del listado, por número de programación. */
    private function programmingActions(): array
    {
        return collect($this->getJson('/admin/programmings?from=2027-03-01&to=2027-03-31&start=0&length=-1', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->json('data'))->mapWithKeys(fn (array $row) => [$row['id'] => $row['actions']])->all();
    }

    private function tourUrl(Tour $tour): string
    {
        return route('admin.tours.show', ['tour' => $tour->id, 'from' => 'programmings']);
    }

    public function test_a_programming_with_a_tour_has_a_button_to_see_that_tour_live_or_finished(): void
    {
        $running = $this->tour('2027-03-01');
        $done = $this->finishedTour('2027-03-03');
        $done->programming->update(['status' => Programming::FINISHED, 'finished_at' => '2027-03-03 13:40:00']);
        $notStarted = $this->programming($this->group(), '2027-03-05');

        $actions = $this->programmingActions();

        // En curso: el botón «en vivo», que lleva al recorrido de ESA programación.
        $this->assertStringContainsString('href="' . $this->tourUrl($running) . '"', $actions[$running->programming_id]);
        $this->assertStringContainsString('btnRecorrido is-live', $actions[$running->programming_id]);
        $this->assertStringContainsString('Ver el recorrido en vivo', $actions[$running->programming_id]);

        // Finalizada (en su fila solo quedan los botones de consulta): también tiene su recorrido, sin la marca de «en vivo».
        $this->assertStringContainsString('href="' . $this->tourUrl($done) . '"', $actions[$done->programming_id]);
        $this->assertStringNotContainsString('is-live', $actions[$done->programming_id]);
        $this->assertStringContainsString('Ver el recorrido en el mapa', $actions[$done->programming_id]);

        // Sin recorrido iniciado no hay nada que ver: no aparece el botón.
        $this->assertStringNotContainsString('btnRecorrido', $actions[$notStarted->id]);
    }

    public function test_each_programming_links_only_to_its_own_tour(): void
    {
        $first = $this->tour('2027-03-01');
        $second = $this->tour('2027-03-02');

        $actions = $this->programmingActions();

        $this->assertStringContainsString($this->tourUrl($first), $actions[$first->programming_id]);
        $this->assertStringNotContainsString($this->tourUrl($second), $actions[$first->programming_id]);
        $this->assertStringContainsString($this->tourUrl($second), $actions[$second->programming_id]);
    }

    public function test_the_tour_button_only_appears_to_who_can_open_the_tours(): void
    {
        $tour = $this->tour();

        $this->signInWith(['scheduling.view']);
        $this->assertStringNotContainsString('btnRecorrido', $this->programmingActions()[$tour->programming_id]);

        $this->signInWith(['scheduling.view', 'tours.view']);
        $this->assertStringContainsString('btnRecorrido', $this->programmingActions()[$tour->programming_id]);
    }

    public function test_the_detail_goes_back_to_the_programmings_when_it_was_opened_from_there(): void
    {
        $tour = $this->tour();

        $this->get("/admin/tours/{$tour->id}")->assertOk()->assertSee('Volver a la lista')->assertDontSee('Volver a programaciones');
        $this->get("/admin/tours/{$tour->id}?from=otra-cosa")->assertOk()->assertSee('Volver a la lista');
        $this->get("/admin/tours/{$tour->id}?from=programmings")->assertOk()
            ->assertSee('href="' . route('admin.programmings.index') . '" class="btn btn-ghost"', false)
            ->assertSee('Volver a programaciones')->assertDontSee('Volver a la lista');

        // Sin permiso para programaciones, «Volver» sigue yendo a la lista de recorridos.
        $this->signInWith(['tours.view']);
        $this->get("/admin/tours/{$tour->id}?from=programmings")->assertOk()->assertSee('Volver a la lista')->assertDontSee('Volver a programaciones');
    }

    // ---- Permisos -----------------------------------------------------------------------------------------------------

    private function signInWith(array $permissions): void
    {
        $profile = Profile::create(['name' => 'Prueba ' . Profile::count()]);
        $profile->syncPermissions($permissions);

        $this->actingAs(User::factory()->withProfile($profile->name)->create()->fresh());
    }

    public function test_the_tours_need_their_own_permission(): void
    {
        $tour = $this->tour();
        $incident = $tour->incidents()->create(['type' => 'otro', 'reported_at' => '2027-03-01 08:00:00', 'photo_path' => 'incidents/1/a.jpg']);
        Storage::disk('local')->put('incidents/1/a.jpg', 'x');

        // Solo incidencias: puede ver incidencias y sus fotos, pero ningún recorrido.
        $this->signInWith(['incidents.view']);
        $this->getJson('/admin/incidents')->assertOk();
        $this->get("/admin/incidents/{$incident->id}/photo")->assertOk();
        $this->getJson('/admin/tours')->assertStatus(403)->assertJsonPath('permissions.0', 'tours.view');
        $this->get("/admin/tours/{$tour->id}")->assertStatus(403);
        $this->getJson('/admin/tours/live/data')->assertStatus(403);
        $this->getJson("/admin/tours/{$tour->id}/track")->assertStatus(403);

        // Solo recorridos: ve los recorridos (y el seguimiento en vivo) pero ni la lista de incidencias ni sus fotos.
        $this->signInWith(['tours.view']);
        $this->get("/admin/tours/{$tour->id}")->assertOk();
        $this->getJson('/admin/tours/live/data')->assertOk();
        $this->getJson('/admin/incidents')->assertStatus(403)->assertJsonPath('permissions.0', 'incidents.view');
        $this->get("/admin/incidents/{$incident->id}/photo")->assertStatus(403);
    }

    public function test_the_menu_lists_the_new_pages_only_to_who_can_open_them(): void
    {
        $this->signInWith(['tours.view']);

        $this->get('/admin')->assertOk()
            ->assertSee(route('admin.tours.index'), false)
            ->assertSee(route('admin.tours.live'), false)
            ->assertDontSee(route('admin.incidents.index'), false);
    }

    public function test_the_default_monitoring_profile_includes_tours_and_incidents(): void
    {
        $keys = \App\Support\Permissions::keysIn('monitoring');

        $this->assertContains('tours.view', $keys);
        $this->assertContains('incidents.view', $keys);
        $this->assertContains('tours.view', \App\Support\Permissions::defaultProfiles()['Solo consulta']['permissions']);
    }

    public function test_a_guest_cannot_open_the_pages_nor_the_photos(): void
    {
        $tour = $this->tour();
        $incident = $tour->incidents()->create(['type' => 'otro', 'reported_at' => '2027-03-01 08:00:00', 'photo_path' => 'incidents/1/a.jpg']);
        Storage::disk('local')->put('incidents/1/a.jpg', 'x');
        $this->signOut();

        $this->get('/admin/tours')->assertRedirect();
        $this->getJson('/admin/tours/live/data')->assertUnauthorized();
        $this->get("/admin/incidents/{$incident->id}/photo")->assertRedirect();
    }
}
