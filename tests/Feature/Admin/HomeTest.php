<?php

namespace Tests\Feature\Admin;

use App\Models\CitizenComment;
use App\Models\Citizen;
use App\Models\Contract;
use App\Models\Incident;
use App\Models\Profile;
use App\Models\Tour;
use App\Models\User;
use App\Support\HomeSummary;
use Illuminate\Support\Carbon;

/**
 * El inicio del panel: cómo va el día de un vistazo (indicadores, zonas de hoy, atención y accesos), solo con lo que cada cuenta puede abrir,
 * y el menú lateral por sectores desplegables.
 *
 * «Hoy» es el lunes 1 de marzo de 2027 a las 06:00 (hora de Lima), dentro del turno Mañana (04:00 a 12:00).
 */
class HomeTest extends ProgrammingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse(self::MONDAY . ' 06:00', 'America/Lima'));
    }

    private function summary(?User $user = null): array
    {
        return HomeSummary::for($user ?? $this->admin)->toArray();
    }

    private function kpi(array $summary, string $key): ?array
    {
        return collect($summary['kpis'])->firstWhere('key', $key);
    }

    private function profileWith(array $permissions): User
    {
        $profile = Profile::create(['name' => 'Perfil ' . implode('-', $permissions)]);
        $profile->syncPermissions($permissions);

        return User::factory()->withProfile($profile->name)->create()->fresh();
    }

    // ---- Zonas de hoy -------------------------------------------------------------------------------------------------------

    public function test_each_programming_of_today_shows_its_state(): void
    {
        $running = $this->group(['name' => 'En ruta']);
        $late = $this->group(['name' => 'Atrasado', 'zone_id' => $this->zone('Zona B')->id, 'vehicle_id' => $this->vehicle()->id]);
        $finished = $this->group(['name' => 'Listo', 'zone_id' => $this->zone('Zona C')->id, 'vehicle_id' => $this->vehicle()->id]);
        $evening = $this->group([
            'name' => 'Tarde', 'zone_id' => $this->zone('Zona D')->id, 'vehicle_id' => $this->vehicle()->id,
            'schedule_id' => $this->schedule('Tarde', '14:00', '22:00')->id,
        ]);

        Tour::create(['programming_id' => $this->programming($running)->id, 'driver_id' => $running->driver_id, 'started_at' => now()->subMinutes(20)]);
        $this->programming($late);
        $done = $this->programming($finished);
        $done->update(['status' => 'finalizado', 'finished_at' => now()]);
        $this->programming($evening);

        $summary = $this->summary();
        $states = collect($summary['today'])->pluck('state', 'zone');

        $this->assertSame('running', $states[$running->zone->name]);
        $this->assertSame('late', $states['Zona B']);
        $this->assertSame('finished', $states['Zona C']);
        $this->assertSame('pending', $states['Zona D']);
        $this->assertSame(['programmings' => 4, 'finished' => 1, 'running' => 1, 'paused' => 0, 'late' => 1], $summary['counts']);
        $this->assertSame(4, $this->kpi($summary, 'today')['value']);
        $this->assertSame(1, $this->kpi($summary, 'late')['value']);
        $this->assertSame(1, $this->kpi($summary, 'running')['value']);
    }

    public function test_a_tour_paused_for_a_long_time_needs_attention(): void
    {
        $group = $this->group();
        $tour = Tour::create(['programming_id' => $this->programming($group)->id, 'driver_id' => $group->driver_id, 'started_at' => now()->subHour()]);
        $tour->pauses()->create(['reason' => 'almuerzo', 'started_at' => now()->subMinutes(45)]);

        $summary = $this->summary();

        $this->assertSame('paused', $summary['today'][0]['state']);
        $this->assertSame(45, $summary['today'][0]['paused_minutes']);
        $alert = collect($summary['attention'])->firstWhere('route', 'admin.tours.live');
        $this->assertSame('Un recorrido lleva mucho en pausa', $alert['title']);
        $this->assertStringContainsString('45 min', $alert['detail']);
    }

    public function test_zones_that_did_not_start_are_listed_in_the_attention_box(): void
    {
        $this->programming($this->group());

        $alert = collect($this->summary()['attention'])->firstWhere('icon', 'bi-hourglass-split');

        $this->assertSame('Una zona no ha iniciado su recorrido', $alert['title']);
        $this->assertSame('admin.dashboard', $alert['route']);
    }

    public function test_the_list_of_today_is_limited_but_says_how_many_there_are(): void
    {
        foreach (range(1, HomeSummary::TODAY_LIMIT + 3) as $n) {
            $this->programming($this->group([
                'name' => "Grupo {$n}", 'zone_id' => $this->zone("Zona {$n}")->id, 'vehicle_id' => $this->vehicle()->id,
            ]));
        }

        $summary = $this->summary();

        $this->assertCount(HomeSummary::TODAY_LIMIT, $summary['today']);
        $this->assertSame(HomeSummary::TODAY_LIMIT + 3, $summary['today_total']);
        $this->get('/admin')->assertOk()->assertSee('Mostrando ' . HomeSummary::TODAY_LIMIT . ' de ' . (HomeSummary::TODAY_LIMIT + 3));
    }

    // ---- Vecinos, incidencias y contratos --------------------------------------------------------------------------------

    public function test_pending_comments_and_todays_incidents_show_in_the_indicators(): void
    {
        $group = $this->group();
        $citizen = Citizen::factory()->create(['zone_id' => $group->zone_id]);
        CitizenComment::create(['citizen_id' => $citizen->id, 'zone_id' => $group->zone_id, 'body' => 'No pasó el camión.', 'status' => 'pending']);
        CitizenComment::create(['citizen_id' => $citizen->id, 'zone_id' => $group->zone_id, 'body' => 'Ya me atendieron.', 'status' => 'attended']);
        $tour = Tour::create(['programming_id' => $this->programming($group)->id, 'driver_id' => $group->driver_id, 'started_at' => now()->subMinutes(10)]);
        Incident::create(['tour_id' => $tour->id, 'type' => 'otro', 'note' => 'Prueba', 'reported_at' => now()]);
        Incident::create(['tour_id' => $tour->id, 'type' => 'otro', 'note' => 'De ayer', 'reported_at' => now()->subDay()]);

        $summary = $this->summary();

        $this->assertSame(1, $this->kpi($summary, 'comments')['value']);
        $this->assertSame(1, $this->kpi($summary, 'incidents')['value']);
        $alert = collect($summary['attention'])->firstWhere('route', 'admin.comments.index');
        $this->assertSame('Un comentario de un vecino espera respuesta', $alert['title']);
    }

    public function test_contracts_about_to_expire_are_flagged(): void
    {
        $person = $this->assistant([], false);
        Contract::create([
            'user_id' => $person->id, 'type' => Contract::TEMPORARY, 'start_date' => '2027-01-01', 'end_date' => '2027-03-10', 'salary' => 1200,
        ]);
        Contract::create([
            'user_id' => $this->assistant([], false)->id, 'type' => Contract::TEMPORARY, 'start_date' => '2027-01-01', 'end_date' => '2027-06-30', 'salary' => 1200,
        ]);

        $alert = collect($this->summary()['attention'])->firstWhere('route', 'admin.contracts.index');

        $this->assertSame('Un contrato vence pronto', $alert['title']);
    }

    public function test_a_calm_day_says_everything_is_in_order(): void
    {
        $this->get('/admin')->assertOk()
            ->assertSee('Todo en orden por ahora.')
            ->assertSee('Hoy no hay recorridos programados.');
    }

    // ---- La pantalla y los permisos -------------------------------------------------------------------------------------------

    public function test_the_home_shows_the_day_and_no_longer_lists_the_modules(): void
    {
        $this->programming($this->group());

        $html = $this->get('/admin')->assertOk()
            ->assertSee('Hoy en las zonas')
            ->assertSee('Requiere atención')
            ->assertSee('Accesos rápidos')
            // Los módulos se buscan y se abren desde el menú lateral: el inicio ya no los repite ni tiene su propio buscador.
            ->assertDontSee('Todos los módulos')
            ->assertDontSee('id="hmSearch"', false)
            ->assertDontSee('hm-sec', false)
            ->assertDontSee('Perímetros en el mapa') // la descripción de un módulo (Zonas)
            ->getContent();

        // Los accesos rápidos son pocos (no las decenas de tarjetas de antes).
        $this->assertLessThanOrEqual(6, substr_count($html, 'class="hm-action"'));
        $this->assertTrue($this->summary()['has_access']);
    }

    public function test_an_account_that_only_reaches_a_module_is_pointed_to_the_side_menu(): void
    {
        $this->signOut();
        $user = $this->profileWith(['zones.view']);
        $this->actingAs($user);

        $html = $this->get('/admin')->assertOk()
            ->assertSee('Sus módulos están en el menú lateral')
            ->assertDontSee('todavía no tiene permisos')
            ->getContent();

        // El módulo está en el menú (y solo ahí).
        $this->assertStringContainsString(route('admin.zones.index'), $html);
        $this->assertStringNotContainsString('Hoy en las zonas', $html);
    }

    public function test_an_account_only_sees_the_indicators_and_actions_it_can_open(): void
    {
        $this->signOut();
        $user = $this->profileWith(['comments.view']);
        $this->actingAs($user);

        $summary = $this->summary($user);

        $this->assertSame(['comments'], array_column($summary['kpis'], 'key'));
        $this->assertSame([], $summary['today']);
        $this->assertSame(['admin.comments.index'], array_column($summary['actions'], 'route'));

        $html = $this->get('/admin')->assertOk()->getContent();
        $this->assertStringContainsString('Comentarios pendientes', $html);
        $this->assertStringNotContainsString('Hoy en las zonas', $html);
        $this->assertStringNotContainsString('Recorridos en vivo', $html);
        $this->assertStringNotContainsString('Incidencias de hoy', $html);
    }

    public function test_an_account_without_permissions_only_gets_the_notice(): void
    {
        $this->signOut();
        $this->actingAs(User::factory()->create()->fresh());

        $this->get('/admin')->assertOk()
            ->assertSee('todavía no tiene permisos')
            ->assertDontSee('Sus módulos están en el menú lateral')
            ->assertDontSee('Hoy en las zonas');
    }

    // ---- El menú lateral por sectores ----------------------------------------------------------------------------------------

    public function test_the_side_menu_groups_the_modules_by_sector_with_a_search_box(): void
    {
        $html = $this->get('/admin')->assertOk()->getContent();

        $this->assertStringContainsString('data-lte-toggle="sidebar-search"', $html);
        // Seis sectores desplegables y, dentro, sus módulos.
        $this->assertSame(6, substr_count($html, 'nav-arrow'));
        $this->assertSame(6, substr_count($html, 'class="nav nav-treeview"'));
        foreach (['Monitoreo', 'Flota', 'Personal', 'Programación', 'Gestión de cambios', 'Gestión de usuarios'] as $sector) {
            $this->assertStringContainsString($sector, $html);
        }
        $this->assertStringContainsString(route('admin.comments.index'), $html);
        // Se pueden abrir varios sectores a la vez (no es un acordeón) y el menú recuerda cuáles quedaron abiertos al cambiar de página.
        $this->assertFalse(config('adminlte.sidebar_nav_accordion'));
        $this->assertStringContainsString('js/sidebar-memory.js', $html);
        $this->assertFileExists(public_path('js/sidebar-memory.js'));
    }

    public function test_the_sector_of_the_current_page_opens_by_itself(): void
    {
        $html = $this->get('/admin/vehiclecolors')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<li[^>]*class="nav-item [^"]*menu-open[^"]*"[^>]*>\s*<a class="nav-link[^"]*"[^>]*>\s*<i class="nav-icon bi bi-truck/', $html);
    }

    public function test_a_limited_account_only_sees_its_sectors_in_the_menu(): void
    {
        $this->signOut();
        $user = $this->profileWith(['colors.view']);
        $this->actingAs($user);

        $html = $this->get('/admin')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'class="nav nav-treeview"'));
        $this->assertStringContainsString('Flota', $html);
        $this->assertStringNotContainsString('Monitoreo', $html);
        $this->assertStringNotContainsString('Gestión de usuarios', $html);
        $this->assertStringContainsString(route('admin.vehiclecolors.index'), $html);
    }
}
