<?php

namespace Tests\Feature\Admin;

use App\Models\Citizen;
use App\Models\CitizenComment;
use App\Models\CitizenCommentImage;
use App\Models\Profile;
use App\Models\Tour;
use App\Models\User;
use App\Support\CommentContext;
use Illuminate\Support\Facades\Storage;

/** Seguimiento de los comentarios de los vecinos en el panel: agrupados por zona, con la programación de ese momento. */
class CommentPanelTest extends ProgrammingTestCase
{
    /** Un comentario de un vecino de la zona del grupo, escrito durante la programación indicada (o sin ninguna). */
    private function comment($group, ?Tour $tour = null, array $overrides = [], ?Citizen $citizen = null, bool $withProgramming = true): CitizenComment
    {
        $citizen ??= Citizen::factory()->create(['zone_id' => $group->zone_id]);
        $programming = $withProgramming ? $this->programming($group) : null;

        return CitizenComment::forceCreate(array_merge([
            'citizen_id' => $citizen->id,
            'zone_id' => $group->zone_id,
            'programming_id' => $programming?->id,
            'tour_id' => $tour?->id,
            'body' => 'La basura no se recogió hoy.',
            'context' => CommentContext::snapshot($programming, $tour),
            'status' => CitizenComment::PENDING,
        ], $overrides));
    }

    private function otherZoneGroup(string $name)
    {
        return $this->group(['zone_id' => $this->zone($name)->id, 'vehicle_id' => $this->vehicle()->id]);
    }

    public function test_the_page_and_the_menu_entry_exist(): void
    {
        $this->get('/admin/comments')->assertOk()->assertSee('Comentarios de los vecinos')->assertSee('No hay comentarios con esos filtros');
        $this->get('/admin')->assertOk()->assertSee('Comentarios');
    }

    public function test_the_comments_are_grouped_by_zone_with_the_programming_of_that_moment(): void
    {
        $north = $this->group(['zone_id' => $this->zone('Zona Norte')->id]);
        $north->driver->update(['name' => 'Juan', 'lastname' => 'Pérez']);
        $north->assistants->first()->update(['name' => 'Carlos', 'lastname' => 'López']);
        $south = $this->otherZoneGroup('Zona Sur');

        $this->comment($north, null, ['body' => 'Comentario del norte']);
        $this->comment($south, null, ['body' => 'Comentario del sur']);

        $html = $this->get('/admin/comments?from=2020-01-01&to=2099-01-01')->assertOk()
            ->assertSee('Zona Norte')->assertSee('Zona Sur')
            ->assertSee('Comentario del norte')->assertSee('Comentario del sur')
            ->assertSee('Programación en ese momento')
            ->assertSee('Juan Pérez')->assertSee('Carlos López')
            ->assertSee($north->vehicle->plate)
            ->assertSee('Aún no salía')
            ->getContent();

        $this->assertSame(2, substr_count($html, 'class="cm-zone"'));
        $this->assertLessThan(strpos($html, 'Comentario del sur'), strpos($html, 'Comentario del norte'));
    }

    public function test_a_comment_written_during_a_tour_shows_the_state_and_links_to_it(): void
    {
        $group = $this->group();
        $programming = $this->programming($group);
        $tour = Tour::create(['programming_id' => $programming->id, 'driver_id' => $group->driver_id, 'started_at' => $programming->date->copy()->setTimeFromTimeString('06:10')]);
        $comment = $this->comment($group, $tour, [], null, false);
        $comment->update(['programming_id' => $programming->id, 'context' => CommentContext::snapshot($programming, $tour)]);

        $this->get('/admin/comments?from=2020-01-01&to=2099-01-01')->assertOk()
            ->assertSee('En ruta')->assertSee('Ver recorrido')->assertSee(route('admin.tours.show', $tour->id), false);
    }

    public function test_a_comment_without_programming_says_so(): void
    {
        $group = $this->group();
        $this->comment($group, null, [], null, false);

        $this->get('/admin/comments?from=2020-01-01&to=2099-01-01')->assertOk()->assertSee('No había una programación de esta zona a esa hora.');
    }

    // ---- Ubicación que compartió el vecino ------------------------------------------------------------------------------

    public function test_a_comment_with_location_has_a_map_button_and_says_it_is_inside_the_zone(): void
    {
        $group = $this->group(['zone_id' => $this->zone('Zona Norte')->id]);
        $comment = $this->comment($group, null, ['latitude' => -6.7570, 'longitude' => -79.8445, 'location_accuracy' => 12]);

        $html = $this->get('/admin/comments?from=2020-01-01&to=2099-01-01')->assertOk()
            ->assertSee('Ubicación que compartió el vecino')
            ->assertSee('-6.757000, -79.844500')
            ->assertSee('precisión de ±12 m')
            ->assertSee('Dentro de su zona')
            ->assertSee('Ver en el mapa')
            ->assertSee('data-lat="-6.757"', false)
            ->assertSee('data-accuracy="12"', false)
            ->assertSee('id="cmMapModal"', false)
            ->getContent();

        // El perímetro de la zona viaja en el grupo para que el mapa lo dibuje.
        preg_match('/data-polygon="([^"]*)"/', $html, $match);
        $polygon = json_decode(html_entity_decode($match[1]), true);
        $this->assertCount(3, $polygon);
        $this->assertEqualsWithDelta(-6.76, $polygon[0][0], 0.0001);
        $this->assertSame($group->zone->name, $comment->zone->name);
    }

    public function test_a_location_outside_the_zone_says_how_far_it_is(): void
    {
        $group = $this->group(['zone_id' => $this->zone('Zona Norte')->id]);
        $this->comment($group, null, ['latitude' => -6.7500, 'longitude' => -79.8400]);

        $html = $this->get('/admin/comments?from=2020-01-01&to=2099-01-01')->assertOk()->assertDontSee('Dentro de su zona')->getContent();

        $this->assertSame(1, preg_match('/A (\d+) m de su zona/', $html, $match));
        $this->assertEqualsWithDelta(667, (int) $match[1], 20);
        $this->assertStringNotContainsString('precisión de', $html, 'Sin precisión no se inventa un margen');
    }

    public function test_a_comment_without_location_has_no_map_button_and_no_polygon(): void
    {
        $this->comment($this->group(['zone_id' => $this->zone('Zona Norte')->id]), null, ['body' => 'Sin ubicación']);

        $html = $this->get('/admin/comments?from=2020-01-01&to=2099-01-01')->assertOk()
            ->assertSee('Sin ubicación')
            ->assertDontSee('Ubicación que compartió el vecino')
            ->getContent();

        $this->assertStringNotContainsString('class="btn btn-sm btn-primary cm-map-btn"', $html);
        $this->assertStringContainsString('data-polygon="[]"', $html);
    }

    public function test_the_page_loads_the_map_library_for_the_location(): void
    {
        $this->get('/admin/comments')->assertOk()->assertSee('leaflet.js', false)->assertSee('id="cmMap"', false)->assertSee('Abrir en OpenStreetMap');
    }

    public function test_the_zone_with_pending_comments_comes_first_and_the_text_is_escaped(): void
    {
        $north = $this->group(['zone_id' => $this->zone('Zona Norte')->id]);
        $south = $this->otherZoneGroup('Zona Sur');
        $this->comment($north, null, ['status' => CitizenComment::ATTENDED]);
        $this->comment($south, null, ['body' => '<script>alert(1)</script> Basura acumulada']);

        $html = $this->get('/admin/comments?from=2020-01-01&to=2099-01-01')->assertOk()->getContent();

        preg_match_all('/<span class="cm-zone-name">.*?<\/i> (.*?)<\/span>/s', $html, $names);
        $this->assertSame(['Zona Sur', 'Zona Norte'], $names[1]);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt; Basura acumulada', $html);
    }

    public function test_the_filters_by_zone_status_and_dates_work(): void
    {
        $north = $this->group(['zone_id' => $this->zone('Zona Norte')->id]);
        $south = $this->otherZoneGroup('Zona Sur');
        $this->comment($north, null, ['body' => 'Del norte pendiente']);
        $this->comment($north, null, ['body' => 'Del norte atendido', 'status' => CitizenComment::ATTENDED]);
        $this->comment($south, null, ['body' => 'Del sur viejo', 'created_at' => '2020-05-01 10:00:00']);
        $range = 'from=2020-01-01&to=2099-01-01';

        $this->get("/admin/comments?{$range}&zone={$north->zone_id}")->assertOk()->assertSee('Del norte pendiente')->assertDontSee('Del sur viejo');
        $this->get("/admin/comments?{$range}&status=attended")->assertOk()->assertSee('Del norte atendido')->assertDontSee('Del norte pendiente');
        $this->get('/admin/comments?from=2020-04-01&to=2020-06-01')->assertOk()->assertSee('Del sur viejo')->assertDontSee('Del norte pendiente');

        // Por defecto se ven los últimos 30 días: el comentario de 2020 no aparece.
        $this->get('/admin/comments')->assertOk()->assertDontSee('Del sur viejo')->assertSee('Del norte pendiente');

        $this->getJson('/admin/comments?status=otro')->assertStatus(422)->assertJsonValidationErrors('status');
        $this->getJson('/admin/comments?from=2026-02-01&to=2026-01-01')->assertStatus(422)->assertJsonValidationErrors('to');
    }

    public function test_the_summary_counts_by_follow_up_status(): void
    {
        $group = $this->group();
        $this->comment($group);
        $this->comment($group);
        $this->comment($group, null, ['status' => CitizenComment::REVIEWING]);
        $this->comment($group, null, ['status' => CitizenComment::ATTENDED]);

        $response = $this->get('/admin/comments?from=2020-01-01&to=2099-01-01')->assertOk();
        $summary = $response->viewData('summary');

        $this->assertSame(2, (int) $summary['pending']);
        $this->assertSame(1, (int) $summary['reviewing']);
        $this->assertSame(1, (int) $summary['attended']);
        $this->assertSame(4, $response->viewData('total'));
        $response->assertSee('2 pendientes')->assertSee('4 comentarios', false);
    }

    public function test_only_the_most_recent_comments_of_each_zone_are_listed_with_a_notice(): void
    {
        $group = $this->group();
        $programming = $this->programming($group);
        $citizen = Citizen::factory()->create(['zone_id' => $group->zone_id]);

        foreach (range(1, 32) as $number) {
            CitizenComment::forceCreate([
                'citizen_id' => $citizen->id, 'zone_id' => $group->zone_id, 'programming_id' => $programming->id,
                'body' => "Comentario {$number}", 'status' => CitizenComment::PENDING, 'created_at' => now()->subMinutes(100 - $number),
            ]);
        }

        $this->get('/admin/comments?from=2020-01-01&to=2099-01-01')->assertOk()
            ->assertSee('Comentario 32')->assertDontSee('Comentario 2<', false)
            ->assertSee('Se muestran los 30 más recientes de 32');
    }

    public function test_the_fragment_returns_only_the_groups_for_the_automatic_refresh(): void
    {
        $this->comment($this->group(), null, ['body' => 'Para el refresco']);

        $fragment = $this->get('/admin/comments?from=2020-01-01&to=2099-01-01&fragment=1')->assertOk()->assertSee('Para el refresco')->getContent();

        $this->assertStringNotContainsString('<html', $fragment);
        $this->assertStringNotContainsString('Comentarios de los vecinos', $fragment);
    }

    public function test_the_status_changes_and_records_who_did_it_and_when(): void
    {
        $comment = $this->comment($this->group());

        $this->postJson("/admin/comments/{$comment->id}/status", ['status' => 'reviewing'])->assertOk()
            ->assertJsonPath('status', 'reviewing')->assertJsonPath('label', 'En revisión')
            ->assertJsonPath('reviewer', $this->admin->full_name)
            ->assertJsonPath('message', 'Comentario marcado como «En revisión»');

        $comment->refresh();
        $this->assertSame($this->admin->id, $comment->reviewed_by);
        $this->assertNotNull($comment->reviewed_at);

        $this->postJson("/admin/comments/{$comment->id}/status", ['status' => 'pending'])->assertOk()->assertJsonPath('reviewer', null);
        $comment->refresh();
        $this->assertNull($comment->reviewed_by);
        $this->assertNull($comment->reviewed_at);

        $this->postJson("/admin/comments/{$comment->id}/status", ['status' => 'borrado'])->assertStatus(422)->assertJsonValidationErrors('status');
        $this->postJson('/admin/comments/9999/status', ['status' => 'attended'])->assertNotFound();
    }

    public function test_a_photo_is_only_served_by_the_panel_and_only_for_its_own_comment(): void
    {
        Storage::fake('local');
        $group = $this->group();
        $first = $this->comment($group);
        $second = $this->comment($group);
        Storage::disk('local')->put("citizen_comments/{$first->id}/a.jpg", 'contenido-de-la-foto');
        $image = $first->images()->create(['path' => "citizen_comments/{$first->id}/a.jpg"]);

        $this->get("/admin/comments/{$first->id}/images/{$image->id}")->assertOk()->assertHeader('Cache-Control');
        $this->assertSame('contenido-de-la-foto', $this->get("/admin/comments/{$first->id}/images/{$image->id}")->streamedContent());
        $this->get("/admin/comments/{$second->id}/images/{$image->id}")->assertNotFound();

        Storage::disk('local')->delete($image->path);
        $this->get("/admin/comments/{$first->id}/images/{$image->id}")->assertNotFound();

        $this->signOut();
        $this->get("/admin/comments/{$first->id}/images/{$image->id}")->assertRedirect(route('login'));
    }

    public function test_the_photos_appear_in_the_comment(): void
    {
        Storage::fake('local');
        $comment = $this->comment($this->group());
        $image = $comment->images()->create(['path' => "citizen_comments/{$comment->id}/a.jpg"]);

        $this->get('/admin/comments?from=2020-01-01&to=2099-01-01')->assertOk()->assertSee(route('admin.comments.image', [$comment, $image]), false);
    }

    public function test_deleting_a_comment_deletes_its_photos(): void
    {
        Storage::fake('local');
        $comment = $this->comment($this->group());
        Storage::disk('local')->put("citizen_comments/{$comment->id}/a.jpg", 'x');
        $comment->images()->create(['path' => "citizen_comments/{$comment->id}/a.jpg"]);

        $comment->delete();

        Storage::disk('local')->assertMissing("citizen_comments/{$comment->id}/a.jpg");
        $this->assertSame(0, CitizenCommentImage::count());
    }

    public function test_viewing_the_comments_does_not_allow_changing_their_status(): void
    {
        $comment = $this->comment($this->group());
        $profile = Profile::create(['name' => 'Solo ver comentarios']);
        $profile->syncPermissions(['comments.view']);
        $this->signOut();
        $this->actingAs(User::factory()->withProfile($profile->name)->create()->fresh());

        $this->get('/admin/comments?from=2020-01-01&to=2099-01-01')->assertOk()->assertSee('La basura no se recogió hoy.')->assertDontSee('<select class="form-select form-select-sm cm-status"', false)->assertSee('Pendiente');
        $this->postJson("/admin/comments/{$comment->id}/status", ['status' => 'attended'])->assertForbidden();
        $this->assertSame(CitizenComment::PENDING, $comment->fresh()->status);
    }

    public function test_without_the_permission_the_comments_are_closed(): void
    {
        $comment = $this->comment($this->group());
        $profile = Profile::create(['name' => 'Sin comentarios']);
        $profile->syncPermissions(['colors.view']);
        $this->signOut();
        $this->actingAs(User::factory()->withProfile($profile->name)->create()->fresh());

        $this->get('/admin/comments')->assertForbidden();
        $this->get("/admin/comments/{$comment->id}/images/1")->assertForbidden();
        $this->postJson("/admin/comments/{$comment->id}/status", ['status' => 'attended'])->assertForbidden();
    }
}
