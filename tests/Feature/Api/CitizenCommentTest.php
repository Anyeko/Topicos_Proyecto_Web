<?php

namespace Tests\Feature\Api;

use App\Models\Citizen;
use App\Models\CitizenComment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

/**
 * Comentarios de los vecinos desde la app: texto y hasta tres fotos, con un máximo de cinco por hora para evitar el spam. Cada uno guarda
 * la programación, el conductor y el vehículo que había en ese momento, pero el vecino nunca ve esos datos.
 *
 * «Hoy» es el lunes 1 de marzo de 2027 a las 06:00 (hora de Lima), dentro del turno Mañana (04:00 a 12:00).
 */
class CitizenCommentTest extends ApiTestCase
{
    private function asCitizen(Citizen $citizen): static
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($citizen, ['citizen']);

        return $this;
    }

    private function neighbor($group, array $overrides = []): Citizen
    {
        return Citizen::factory()->create(array_merge(['zone_id' => $group->zone_id], $overrides));
    }

    private function send(array $data = [])
    {
        return $this->post('/api/v1/citizen/comments', array_merge(['body' => 'El camión no pasó por mi calle.'], $data), ['Accept' => 'application/json']);
    }

    public function test_a_citizen_sends_a_comment_and_sees_it_with_its_follow_up_status(): void
    {
        $group = $this->group();
        $citizen = $this->neighbor($group);

        $this->asCitizen($citizen)->send()->assertCreated()
            ->assertJsonPath('data.body', 'El camión no pasó por mi calle.')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.status_label', 'Pendiente')
            ->assertJsonPath('data.images_count', 0)
            ->assertJsonPath('quota.limit', 5)
            ->assertJsonPath('quota.used', 1)
            ->assertJsonPath('quota.remaining', 4);

        $this->getJson('/api/v1/citizen/comments')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.body', 'El camión no pasó por mi calle.')
            ->assertJsonPath('quota.remaining', 4);

        $comment = CitizenComment::first();
        $this->assertSame($citizen->id, $comment->citizen_id);
        $this->assertSame($group->zone_id, $comment->zone_id);
    }

    public function test_the_comment_keeps_the_programming_driver_and_vehicle_of_that_moment(): void
    {
        $group = $this->group();
        $group->driver->update(['name' => 'Juan', 'lastname' => 'Pérez']);
        $group->assistants->first()->update(['name' => 'Carlos', 'lastname' => 'López']);
        $programming = $this->programming($group);

        $this->asCitizen($this->neighbor($group))->send()->assertCreated();

        $comment = CitizenComment::first();
        $this->assertSame($programming->id, $comment->programming_id);
        $this->assertNull($comment->tour_id);
        $this->assertSame('2027-03-01', $comment->context['date']);
        $this->assertStringContainsString('Mañana', $comment->context['schedule']);
        $this->assertSame('Juan Pérez', $comment->context['driver']);
        $this->assertSame(['Carlos López'], $comment->context['assistants']);
        $this->assertSame($group->vehicle->plate, $comment->context['vehicle']['plate']);
        $this->assertNull($comment->context['tour_state']);

        // Si después se cambia el conductor de la programación, el comentario sigue mostrando el de aquel momento.
        $programming->update(['driver_id' => $this->driver(['name' => 'Otro', 'lastname' => 'Conductor'])->id]);
        $this->assertSame('Juan Pérez', $comment->fresh()->context['driver']);
    }

    public function test_a_tour_in_progress_of_the_zone_is_the_context_even_outside_the_shift_hours(): void
    {
        $group = $this->group();
        $programming = $this->programming($group);
        $tour = $this->tourOf($programming);
        $this->travelTo(\Illuminate\Support\Carbon::parse(self::MONDAY . ' 13:30', 'America/Lima'));

        $this->asCitizen($this->neighbor($group))->send()->assertCreated();

        $comment = CitizenComment::first();
        $this->assertSame($tour->id, $comment->tour_id);
        $this->assertSame($programming->id, $comment->programming_id);
        $this->assertSame('running', $comment->context['tour_state']);
    }

    public function test_the_context_is_empty_when_the_zone_had_no_programming_at_that_hour(): void
    {
        $group = $this->group();

        $this->asCitizen($this->neighbor($group))->send()->assertCreated();

        $comment = CitizenComment::first();
        $this->assertNull($comment->programming_id);
        $this->assertNull($comment->context);
    }

    public function test_a_night_shift_comment_after_midnight_belongs_to_the_programming_of_the_previous_day(): void
    {
        $night = $this->schedule('Noche', '20:00', '04:00');
        $group = $this->group(['schedule_id' => $night->id]);
        $programming = $this->programming($group, self::MONDAY);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-03-02 01:30', 'America/Lima'));

        $this->asCitizen($this->neighbor($group))->send()->assertCreated();

        $this->assertSame($programming->id, CitizenComment::first()->programming_id);
        $this->assertSame('2027-03-01', CitizenComment::first()->context['date']);
    }

    public function test_the_photos_are_stored_privately_and_counted(): void
    {
        Storage::fake('local');
        $group = $this->group();

        $response = $this->asCitizen($this->neighbor($group))->send([
            'images' => [UploadedFile::fake()->image('uno.jpg', 800, 600), UploadedFile::fake()->image('dos.png', 600, 800)],
        ])->assertCreated()->assertJsonPath('data.images_count', 2);

        $comment = CitizenComment::first();
        $this->assertCount(2, $comment->images);

        foreach ($comment->images as $image) {
            $this->assertStringStartsWith("citizen_comments/{$comment->id}/", $image->path);
            Storage::disk('local')->assertExists($image->path);
        }

        $this->assertStringNotContainsString('citizen_comments', $response->getContent());
    }

    public function test_the_photos_are_validated(): void
    {
        Storage::fake('local');
        $group = $this->group();
        $this->asCitizen($this->neighbor($group));

        $four = array_map(fn (int $i) => UploadedFile::fake()->image("f{$i}.jpg"), range(1, 4));
        $this->send(['images' => $four])->assertStatus(422)->assertJsonValidationErrors('images');
        $this->send(['images' => [UploadedFile::fake()->create('nota.pdf', 10, 'application/pdf')]])->assertStatus(422)->assertJsonValidationErrors('images.0');
        $this->send(['images' => [UploadedFile::fake()->image('enorme.jpg')->size(5000)]])->assertStatus(422)->assertJsonValidationErrors('images.0');
        $this->assertSame(0, CitizenComment::count());
    }

    public function test_the_text_is_validated(): void
    {
        $group = $this->group();
        $this->asCitizen($this->neighbor($group));

        $this->send(['body' => ''])->assertStatus(422)->assertJsonValidationErrors('body');
        $this->send(['body' => '    '])->assertStatus(422)->assertJsonValidationErrors('body');
        $this->send(['body' => 'Hola'])->assertStatus(422)->assertJsonValidationErrors('body');
        $this->send(['body' => str_repeat('a', 1001)])->assertStatus(422)->assertJsonValidationErrors('body');
        $this->send(['body' => str_repeat('a', 1000)])->assertCreated();
        $this->send(['body' => '  Con espacios alrededor  '])->assertCreated()->assertJsonPath('data.body', 'Con espacios alrededor');
    }

    public function test_a_citizen_cannot_send_more_than_five_comments_in_an_hour(): void
    {
        $group = $this->group();
        $this->asCitizen($this->neighbor($group));

        foreach (range(1, 5) as $number) {
            $this->send(['body' => "Comentario número {$number}"])->assertCreated()->assertJsonPath('quota.remaining', 5 - $number);
        }

        $this->send()->assertStatus(429)
            ->assertJsonPath('quota.remaining', 0)
            ->assertJsonPath('retry_after', 3600)
            ->assertHeader('Retry-After', '3600');
        $this->assertStringContainsString('Ya envió 5 comentarios en la última hora', $this->send()->json('message'));
        $this->assertStringContainsString('60 minutos', $this->send()->json('message'));
        $this->assertSame(5, CitizenComment::count());

        // Pasados 59 minutos sigue bloqueado (queda 1); al cumplirse la hora del más antiguo ya puede enviar otro.
        $this->travel(59)->minutes();
        $this->send()->assertStatus(429)->assertJsonPath('retry_after', 60);
        $this->assertStringContainsString('en 1 minuto', $this->send()->json('message'));

        $this->travel(1)->minutes();
        $this->send(['body' => 'Ya pasó la hora'])->assertCreated();
    }

    public function test_the_limit_is_per_citizen(): void
    {
        $group = $this->group();
        $first = $this->neighbor($group);
        $second = $this->neighbor($group);

        $this->asCitizen($first);
        foreach (range(1, 5) as $number) {
            $this->send()->assertCreated();
        }
        $this->send()->assertStatus(429);

        $this->asCitizen($second)->send()->assertCreated()->assertJsonPath('quota.used', 1);
    }

    public function test_resending_with_the_same_identifier_does_not_duplicate_or_count_twice(): void
    {
        $group = $this->group();
        $this->asCitizen($this->neighbor($group));
        $uuid = (string) Str::uuid();

        $firstId = $this->send(['client_uuid' => $uuid])->assertCreated()->json('data.id');
        $this->send(['client_uuid' => $uuid])->assertOk()->assertJsonPath('data.id', $firstId)->assertJsonPath('quota.used', 1);
        $this->assertSame(1, CitizenComment::count());

        // Aunque ya haya llegado al límite, reenviar el mismo comentario no es un error: ya estaba guardado.
        foreach (range(1, 4) as $number) {
            $this->send()->assertCreated();
        }
        $this->send()->assertStatus(429);
        $this->send(['client_uuid' => $uuid])->assertOk()->assertJsonPath('data.id', $firstId);
        $this->send(['client_uuid' => 'no-es-un-uuid'])->assertStatus(422)->assertJsonValidationErrors('client_uuid');
    }

    public function test_a_citizen_without_a_zone_cannot_comment(): void
    {
        $this->group();
        $citizen = Citizen::factory()->create(['zone_id' => null]);

        $this->asCitizen($citizen)->send()->assertStatus(422)
            ->assertJsonPath('message', 'Elija la zona donde vive para ver sus programaciones.');
    }

    public function test_a_citizen_only_sees_their_own_comments_and_none_of_the_staff_data(): void
    {
        $group = $this->group();
        $group->driver->update(['name' => 'Juan', 'lastname' => 'Pérez']);
        $this->programming($group);
        $mine = $this->neighbor($group);
        $other = $this->neighbor($group);

        $this->asCitizen($other)->send(['body' => 'Comentario de otro vecino'])->assertCreated();
        $this->asCitizen($mine)->send(['body' => 'Mi comentario'])->assertCreated();

        $response = $this->getJson('/api/v1/citizen/comments')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.body', 'Mi comentario');

        $this->assertStringNotContainsString('Pérez', $response->getContent());
        $this->assertSame(
            ['id', 'body', 'status', 'status_label', 'created_at', 'images_count', 'images', 'location'],
            array_keys($response->json('data.0')),
        );
    }

    // ---- Ubicación opcional ------------------------------------------------------------------------------------------

    public function test_a_comment_without_location_says_so(): void
    {
        $this->asCitizen($this->neighbor($this->group()))->send()->assertCreated()->assertJsonPath('data.location', null);

        $comment = CitizenComment::first();
        $this->assertFalse($comment->hasLocation());
        $this->assertNull($comment->location_accuracy);
    }

    public function test_the_citizen_can_attach_the_current_location_and_sees_it_back(): void
    {
        $this->asCitizen($this->neighbor($this->group()))
            ->send(['latitude' => '-6.7714123456', 'longitude' => '-79.8409876543', 'accuracy' => '12.3'])
            ->assertCreated()
            ->assertJsonPath('data.location.latitude', -6.771412)
            ->assertJsonPath('data.location.longitude', -79.840988)
            ->assertJsonPath('data.location.accuracy', 13);

        $comment = CitizenComment::first();
        $this->assertTrue($comment->hasLocation());
        $this->assertSame(13, $comment->location_accuracy);

        $this->getJson('/api/v1/citizen/comments')->assertOk()
            ->assertJsonPath('data.0.location.latitude', -6.771412)
            ->assertJsonPath('data.0.location.accuracy', 13);
    }

    public function test_the_location_works_without_the_accuracy(): void
    {
        $this->asCitizen($this->neighbor($this->group()))
            ->send(['latitude' => '-6.77', 'longitude' => '-79.84'])->assertCreated()
            ->assertJsonPath('data.location.accuracy', null);
    }

    public function test_the_location_is_validated(): void
    {
        $this->asCitizen($this->neighbor($this->group()));

        $this->send(['latitude' => '-6.77'])->assertStatus(422)->assertJsonValidationErrors('longitude');
        $this->send(['longitude' => '-79.84'])->assertStatus(422)->assertJsonValidationErrors('latitude');
        $this->send(['latitude' => '91', 'longitude' => '-79.84'])->assertStatus(422)->assertJsonValidationErrors('latitude');
        $this->send(['latitude' => '-6.77', 'longitude' => '181'])->assertStatus(422)->assertJsonValidationErrors('longitude');
        $this->send(['latitude' => 'aquí', 'longitude' => '-79.84'])->assertStatus(422)->assertJsonValidationErrors('latitude');
        $this->send(['latitude' => '-6.77', 'longitude' => '-79.84', 'accuracy' => '-1'])->assertStatus(422)->assertJsonValidationErrors('accuracy');
        $this->assertSame(0, CitizenComment::count());
    }

    public function test_an_accuracy_alone_does_not_save_a_location(): void
    {
        $this->asCitizen($this->neighbor($this->group()))->send(['accuracy' => '10'])->assertCreated()->assertJsonPath('data.location', null);

        $this->assertNull(CitizenComment::first()->location_accuracy);
    }

    // ---- Ver sus propias fotos ---------------------------------------------------------------------------------------

    public function test_the_list_and_the_sent_comment_tell_which_photos_it_has(): void
    {
        Storage::fake('local');
        $citizen = $this->neighbor($this->group());

        $sent = $this->asCitizen($citizen)->send(['images' => [UploadedFile::fake()->image('uno.jpg'), UploadedFile::fake()->image('dos.jpg')]])
            ->assertCreated()->assertJsonCount(2, 'data.images');

        $ids = CitizenComment::first()->images->pluck('id')->all();
        $this->assertSame($ids, array_column($sent->json('data.images'), 'id'));
        $this->assertSame(['id'], array_keys($sent->json('data.images.0')), 'Solo el número: la ruta del archivo no sale del servidor');

        $this->getJson('/api/v1/citizen/comments')->assertOk()
            ->assertJsonPath('data.0.images_count', 2)
            ->assertJsonCount(2, 'data.0.images');
    }

    public function test_the_citizen_can_open_the_photos_of_their_own_comment(): void
    {
        Storage::fake('local');
        $this->asCitizen($this->neighbor($this->group()))->send(['images' => [UploadedFile::fake()->image('uno.jpg', 800, 600)]])->assertCreated();
        $comment = CitizenComment::first();
        $image = $comment->images->first();

        $response = $this->get("/api/v1/citizen/comments/{$comment->id}/images/{$image->id}")->assertOk();

        $this->assertStringStartsWith('image/', $response->headers->get('Content-Type'));
        $this->assertSame(Storage::disk('local')->get($image->path), $response->streamedContent());
    }

    public function test_a_citizen_cannot_open_the_photos_of_another_citizen(): void
    {
        Storage::fake('local');
        $group = $this->group();
        $owner = $this->neighbor($group);
        $stranger = $this->neighbor($group);

        $this->asCitizen($owner)->send(['images' => [UploadedFile::fake()->image('uno.jpg')]])->assertCreated();
        $comment = CitizenComment::first();
        $image = $comment->images->first();
        $url = "/api/v1/citizen/comments/{$comment->id}/images/{$image->id}";

        $this->asCitizen($stranger)->getJson($url)->assertNotFound();
        $this->asCitizen($owner)->getJson($url)->assertOk();
    }

    public function test_a_photo_must_belong_to_the_comment_in_the_address(): void
    {
        Storage::fake('local');
        $citizen = $this->neighbor($this->group());
        $this->asCitizen($citizen);

        $this->send(['images' => [UploadedFile::fake()->image('a.jpg')]])->assertCreated();
        $this->send(['images' => [UploadedFile::fake()->image('b.jpg')]])->assertCreated();
        [$first, $second] = CitizenComment::orderBy('id')->get()->all();

        $this->getJson("/api/v1/citizen/comments/{$first->id}/images/{$second->images->first()->id}")->assertNotFound();
        $this->getJson("/api/v1/citizen/comments/{$first->id}/images/999999")->assertNotFound();
        $this->getJson("/api/v1/citizen/comments/999999/images/{$first->images->first()->id}")->assertNotFound();
    }

    public function test_guests_and_other_accounts_cannot_open_photos(): void
    {
        Storage::fake('local');
        $this->asCitizen($this->neighbor($this->group()))->send(['images' => [UploadedFile::fake()->image('a.jpg')]])->assertCreated();
        $comment = CitizenComment::first();
        $url = "/api/v1/citizen/comments/{$comment->id}/images/{$comment->images->first()->id}";

        [, $driver] = $this->scheduledFor();
        $this->asDriver($driver)->getJson($url)->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', '')->getJson($url)->assertUnauthorized();
    }

    public function test_other_accounts_and_guests_cannot_use_the_comments_api(): void
    {
        [, $driver] = $this->scheduledFor();

        $this->asDriver($driver);
        $this->getJson('/api/v1/citizen/comments')->assertForbidden();
        $this->send()->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', '')->getJson('/api/v1/citizen/comments')->assertUnauthorized();
        $this->assertSame(0, CitizenComment::count());
    }
}
