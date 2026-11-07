<?php

namespace Tests\Feature\Api;

use App\Models\Incident;
use App\Models\Tour;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Incidencias que el conductor reporta durante el recorrido, con su ubicación y, si quiere, una foto. */
class IncidentTest extends ApiTestCase
{
    private const UUID = '3f1d0c5e-8f0a-4c35-9a52-0b7b8a1e6d11';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    /** @return array{0: Tour, 1: User} un recorrido en curso y su conductor */
    private function runningTour(): array
    {
        [$programming, $driver] = $this->scheduledFor();
        $this->attend($programming);

        return [$this->tourOf($programming, ['started_at' => '2027-03-01 06:00:00']), $driver];
    }

    private function url(Tour $tour): string
    {
        return "/api/v1/tours/{$tour->id}/incidents";
    }

    private function report(array $overrides = []): array
    {
        return array_merge([
            'type' => 'via_bloqueada',
            'note' => 'Obras en la calle Los Tulipanes.',
            'latitude' => -6.7835,
            'longitude' => -79.8466,
            'reported_at' => '2027-03-01T11:20:00.000Z',
            'client_uuid' => self::UUID,
        ], $overrides);
    }

    public function test_the_driver_reports_an_incident_with_a_photo(): void
    {
        [$tour, $driver] = $this->runningTour();

        $response = $this->asDriver($driver)->post($this->url($tour), $this->report(['photo' => UploadedFile::fake()->image('foto.jpg', 640, 480)]), ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.type', 'via_bloqueada')
            ->assertJsonPath('data.type_label', 'Vía bloqueada')
            ->assertJsonPath('data.note', 'Obras en la calle Los Tulipanes.')
            ->assertJsonPath('data.reported_at', '2027-03-01T06:20:00-05:00')
            ->assertJsonPath('data.has_photo', true);

        $incident = Incident::findOrFail($response->json('data.id'));
        $this->assertSame($tour->id, $incident->tour_id);
        $this->assertEqualsWithDelta(-6.7835, $incident->latitude, 0.00001);
        $this->assertSame(self::UUID, $incident->client_uuid);

        // La foto queda en el disco privado, en la carpeta del recorrido.
        $this->assertStringStartsWith("incidents/{$tour->id}/", $incident->photo_path);
        Storage::disk('local')->assertExists($incident->photo_path);
    }

    public function test_an_incident_without_photo_or_location_is_valid(): void
    {
        [$tour, $driver] = $this->runningTour();

        $this->asDriver($driver)->postJson($this->url($tour), ['type' => 'falla_vehiculo'])
            ->assertCreated()
            ->assertJsonPath('data.type_label', 'Falla del vehículo')
            ->assertJsonPath('data.note', null)
            ->assertJsonPath('data.latitude', null)
            ->assertJsonPath('data.has_photo', false);

        $incident = Incident::first();
        $this->assertNull($incident->photo_path);
        $this->assertNotNull($incident->reported_at);
    }

    public function test_the_note_is_trimmed_and_an_empty_one_is_saved_as_null(): void
    {
        [$tour, $driver] = $this->runningTour();

        $this->asDriver($driver)->postJson($this->url($tour), ['type' => 'otro', 'note' => '   '])->assertCreated()->assertJsonPath('data.note', null);
        $this->asDriver($driver)->postJson($this->url($tour), ['type' => 'otro', 'note' => '  Perro en la vía  '])->assertCreated()->assertJsonPath('data.note', 'Perro en la vía');
    }

    public function test_retrying_the_same_report_does_not_duplicate_it(): void
    {
        [$tour, $driver] = $this->runningTour();

        $first = $this->asDriver($driver)->postJson($this->url($tour), $this->report())->assertCreated();
        // La app no recibió la respuesta y reintenta con el mismo identificador.
        $second = $this->asDriver($driver)->postJson($this->url($tour), $this->report())->assertOk();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, Incident::count());
    }

    public function test_the_same_identifier_in_another_tour_is_another_incident(): void
    {
        [$tour, $driver] = $this->runningTour();
        [$programming2, $driver2] = $this->scheduledFor('2027-03-03');
        $this->attend($programming2);
        $tour2 = $this->tourOf($programming2);

        $this->asDriver($driver)->postJson($this->url($tour), $this->report())->assertCreated();
        $this->asDriver($driver2)->postJson($this->url($tour2), $this->report())->assertCreated();

        $this->assertSame(2, Incident::count());
    }

    public function test_the_type_is_required_and_must_be_one_of_the_offered(): void
    {
        [$tour, $driver] = $this->runningTour();

        $this->asDriver($driver)->postJson($this->url($tour), [])->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->asDriver($driver)->postJson($this->url($tour), ['type' => 'robo'])->assertUnprocessable()->assertJsonValidationErrors('type');

        $this->assertSame(0, Incident::count());
    }

    public function test_the_note_has_a_limit_of_300_characters(): void
    {
        [$tour, $driver] = $this->runningTour();

        $this->asDriver($driver)->postJson($this->url($tour), ['type' => 'otro', 'note' => str_repeat('a', 301)])
            ->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->asDriver($driver)->postJson($this->url($tour), ['type' => 'otro', 'note' => str_repeat('a', 300)])->assertCreated();
    }

    public function test_the_location_comes_as_a_pair_and_inside_the_valid_range(): void
    {
        [$tour, $driver] = $this->runningTour();

        $this->asDriver($driver)->postJson($this->url($tour), ['type' => 'otro', 'latitude' => -6.78])
            ->assertUnprocessable()->assertJsonValidationErrors('longitude');
        $this->asDriver($driver)->postJson($this->url($tour), ['type' => 'otro', 'latitude' => 120, 'longitude' => -79.8])
            ->assertUnprocessable()->assertJsonValidationErrors('latitude');
    }

    public function test_the_photo_must_be_a_jpeg_or_png_image_within_the_limit(): void
    {
        [$tour, $driver] = $this->runningTour();
        $headers = ['Accept' => 'application/json'];

        $this->asDriver($driver)->post($this->url($tour), $this->report(['photo' => UploadedFile::fake()->create('nota.pdf', 20, 'application/pdf')]), $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->asDriver($driver)->post($this->url($tour), $this->report(['photo' => UploadedFile::fake()->image('enorme.jpg')->size(7000)]), $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('photo');

        $this->assertSame(0, Incident::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_finished_tour_does_not_accept_incidents(): void
    {
        [$programming, $driver] = $this->scheduledFor();
        $this->attend($programming);
        $tour = $this->finishedTourOf($programming);

        $this->asDriver($driver)->postJson($this->url($tour), $this->report())
            ->assertUnprocessable()->assertJsonPath('message', 'El recorrido ya fue finalizado.');
    }

    public function test_another_drivers_tour_answers_as_if_it_did_not_exist(): void
    {
        [$tour] = $this->runningTour();

        $this->asDriver($this->driver())->postJson($this->url($tour), $this->report())->assertNotFound();
        $this->assertSame(0, Incident::count());
    }

    public function test_the_detail_lists_the_incidents_in_order_without_exposing_the_photo_path(): void
    {
        [$programming, $driver] = $this->scheduledFor();
        $this->attend($programming);
        $tour = $this->finishedTourOf($programming, ['started_at' => '2027-03-01 06:00:00']);
        $tour->incidents()->create(['type' => 'accidente', 'note' => 'Choque leve', 'latitude' => -6.76, 'longitude' => -79.845, 'reported_at' => '2027-03-01 09:00:00', 'photo_path' => 'incidents/1/x.jpg']);
        $tour->incidents()->create(['type' => 'via_bloqueada', 'reported_at' => '2027-03-01 07:30:00']);

        $response = $this->asDriver($driver)->getJson("/api/v1/tours/{$tour->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data.incidents')
            ->assertJsonPath('data.incidents.0.type', 'via_bloqueada')
            ->assertJsonPath('data.incidents.0.has_photo', false)
            ->assertJsonPath('data.incidents.1.type_label', 'Accidente')
            ->assertJsonPath('data.incidents.1.note', 'Choque leve')
            ->assertJsonPath('data.incidents.1.has_photo', true);

        $this->assertStringNotContainsString('photo_path', $response->getContent());
        $this->assertStringNotContainsString('x.jpg', $response->getContent());
    }
}
