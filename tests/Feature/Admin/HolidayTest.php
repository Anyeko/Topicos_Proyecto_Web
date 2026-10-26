<?php

namespace Tests\Feature\Admin;

use App\Models\Holiday;
use App\Models\Programming;
use App\Support\PeruHolidays;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

class HolidayTest extends ProgrammingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // «Cargar feriados Perú» consulta un servicio en línea: ninguna prueba debe salir a internet.
        Http::preventStrayRequests();
    }

    /** Responde como Nager.Date: los feriados del sistema de ese año, con la forma que devuelve el servicio. */
    private function fakeService(int $year, array $extra = []): void
    {
        $items = collect(PeruHolidays::forYear($year))->map(fn (string $name, string $date) => [
            'date' => $date, 'localName' => $name, 'name' => $name, 'countryCode' => 'PE', 'fixed' => false,
            'global' => true, 'counties' => null, 'launchYear' => null, 'types' => ['Public'],
        ])->values()->all();

        Http::fake(['date.nager.at/*' => Http::response(array_merge($items, $extra))]);
    }

    private function holiday(string $date, string $description = 'Feriado de prueba', bool $status = true): Holiday
    {
        return Holiday::create(['date' => $date, 'description' => $description, 'status' => $status]);
    }

    public function test_the_list_page_shows_the_summary_and_the_buttons(): void
    {
        $this->holiday('2027-05-01', 'Día del Trabajo');
        $this->holiday('2027-07-28', 'Fiestas Patrias', false);

        $this->get('/admin/holidays')
            ->assertOk()
            ->assertSee('Cargar feriados Perú')
            ->assertSee('Nuevo feriado')
            ->assertSee('Total feriados')
            ->assertSee('Feriados activos')
            ->assertSee('Próximos feriados')
            ->assertSee('Año actual')
            ->assertSee('Fecha inicio')
            ->assertSee('Fecha fin')
            ->assertSee('Estado');
    }

    public function test_the_list_data_has_date_description_status_and_weekday(): void
    {
        $this->holiday('2026-11-01', 'Día de Todos los Santos');

        $json = $this->getJson('/admin/holidays?draw=1&start=0&length=10', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $row = $json->json('data.0');

        $this->assertStringContainsString('01/11/2026', $row['date']);
        $this->assertSame('Día de Todos los Santos', $row['description']);
        $this->assertStringContainsString('Activo', $row['status']);
        $this->assertStringContainsString('domingo', $row['weekday']);
    }

    public function test_active_is_shown_in_green_and_inactive_in_red(): void
    {
        $this->holiday('2027-05-01', 'Activo');
        $this->holiday('2027-07-28', 'Inactivo', false);

        $rows = collect($this->rows('/admin/holidays'))->keyBy('description');

        $this->assertStringContainsString('status-on">Activo', $rows['Activo']['status']);
        $this->assertStringContainsString('status-bad">Inactivo', $rows['Inactivo']['status']);
    }

    public function test_the_list_data_carries_the_summary_numbers(): void
    {
        $this->holiday(now()->addDays(5)->toDateString(), 'Próximo');
        $this->holiday(now()->addDays(80)->toDateString(), 'Lejano');
        $this->holiday(now()->addDays(10)->toDateString(), 'Inactivo próximo', false);

        $stats = $this->getJson('/admin/holidays?draw=1&start=0&length=10', ['X-Requested-With' => 'XMLHttpRequest'])->json('stats');

        $this->assertSame(['total' => 3, 'active' => 2, 'upcoming' => 1, 'year' => now()->year], $stats);
    }

    public function test_the_list_can_be_filtered_by_dates_and_status(): void
    {
        $this->holiday('2027-05-01', 'Mayo');
        $this->holiday('2027-07-28', 'Julio');
        $this->holiday('2027-12-25', 'Navidad', false);

        $descriptions = fn (string $query) => collect($this->rows('/admin/holidays?' . $query))->pluck('description')->sort()->values()->all();

        $this->assertSame(['Julio'], $descriptions('from=2027-06-01&to=2027-08-01'));
        $this->assertSame(['Navidad'], $descriptions('status=0'));
        $this->assertSame(['Julio', 'Mayo'], $descriptions('status=1'));
        $this->assertSame(['Julio', 'Mayo', 'Navidad'], $descriptions(''));
    }

    public function test_a_holiday_can_be_created(): void
    {
        $this->postJson('/admin/holidays', ['date' => '2027-05-01', 'description' => 'Día del Trabajo', 'status' => 1])
            ->assertOk()->assertJson(['message' => 'Feriado registrado']);

        $holiday = Holiday::first();
        $this->assertSame('2027-05-01', $holiday->date->toDateString());
        $this->assertSame('Día del Trabajo', $holiday->description);
        $this->assertTrue($holiday->status);
    }

    public function test_it_can_be_created_inactive(): void
    {
        $this->postJson('/admin/holidays', ['date' => '2027-05-09', 'description' => 'Día de la Madre', 'status' => 0])->assertOk();

        $this->assertFalse(Holiday::first()->status);
    }

    public function test_date_description_and_status_are_required(): void
    {
        $this->postJson('/admin/holidays', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['date', 'description', 'status'])
            ->assertJsonPath('errors.date.0', 'Indique la fecha del feriado.')
            ->assertJsonPath('errors.description.0', 'Escriba la descripción del feriado.');
    }

    public function test_the_date_must_be_a_real_date(): void
    {
        $this->postJson('/admin/holidays', ['date' => '2027-02-30', 'description' => 'X', 'status' => 1])->assertJsonValidationErrors('date');
        $this->postJson('/admin/holidays', ['date' => '01/05/2027', 'description' => 'X', 'status' => 1])->assertJsonValidationErrors('date');
        $this->assertSame(0, Holiday::count());
    }

    public function test_two_holidays_cannot_share_a_date(): void
    {
        $this->holiday('2027-05-01', 'Día del Trabajo');

        $this->postJson('/admin/holidays', ['date' => '2027-05-01', 'description' => 'Otro', 'status' => 1])
            ->assertStatus(422)
            ->assertJsonPath('errors.date.0', 'Ya hay un feriado registrado en esa fecha: «Día del Trabajo».');
    }

    public function test_the_live_check_reports_a_taken_date_but_not_missing_fields(): void
    {
        $this->holiday('2027-05-01', 'Día del Trabajo');

        $this->postJson('/admin/holidays/check', ['date' => '2027-05-01'])->assertStatus(422)->assertJsonValidationErrors('date');
        $this->postJson('/admin/holidays/check', ['date' => '2027-05-02'])->assertOk();
        $this->postJson('/admin/holidays/check', [])->assertOk();
    }

    public function test_a_holiday_can_be_edited_keeping_its_own_date(): void
    {
        $holiday = $this->holiday('2027-05-01', 'Día del Trabajo');

        $this->putJson("/admin/holidays/{$holiday->id}", ['date' => '2027-05-01', 'description' => 'Día del Trabajo (editado)', 'status' => 0])
            ->assertOk()->assertJson(['message' => 'Feriado actualizado']);

        $holiday->refresh();
        $this->assertSame('Día del Trabajo (editado)', $holiday->description);
        $this->assertFalse($holiday->status);
    }

    public function test_a_holiday_cannot_be_moved_onto_another_holiday(): void
    {
        $this->holiday('2027-05-01');
        $other = $this->holiday('2027-05-02');

        $this->putJson("/admin/holidays/{$other->id}", ['date' => '2027-05-01', 'description' => 'X', 'status' => 1])->assertJsonValidationErrors('date');
    }

    public function test_the_edit_form_loads_the_holiday(): void
    {
        $holiday = $this->holiday('2027-05-01', 'Día del Trabajo');

        $this->get("/admin/holidays/{$holiday->id}/edit")->assertOk()->assertSee('2027-05-01')->assertSee('Día del Trabajo')->assertSee('sábado');
    }

    public function test_a_holiday_can_be_deleted(): void
    {
        $holiday = $this->holiday('2027-05-01');

        $this->deleteJson("/admin/holidays/{$holiday->id}")->assertOk()->assertJson(['message' => 'Feriado eliminado']);
        $this->assertSame(0, Holiday::count());
    }

    public function test_the_status_can_be_switched_from_the_list_without_editing(): void
    {
        $holiday = $this->holiday('2027-05-01', 'Día del Trabajo');

        $this->postJson("/admin/holidays/{$holiday->id}/toggle")->assertOk()->assertJson(['message' => 'Feriado desactivado']);
        $this->assertFalse($holiday->fresh()->status);

        $this->postJson("/admin/holidays/{$holiday->id}/toggle")->assertOk()->assertJson(['message' => 'Feriado activado']);
        $this->assertTrue($holiday->fresh()->status);

        // Solo cambia el estado: la fecha y la descripción quedan como estaban.
        $this->assertSame('2027-05-01', $holiday->fresh()->date->toDateString());
        $this->assertSame('Día del Trabajo', $holiday->fresh()->description);
    }

    public function test_activating_a_holiday_from_the_list_warns_about_programmings_that_day(): void
    {
        $this->programming($this->group(), '2027-03-03');
        $holiday = $this->holiday('2027-03-03', 'Local', false);

        $this->postJson("/admin/holidays/{$holiday->id}/toggle")
            ->assertOk()->assertJsonPath('message', 'Feriado activado. Atención: ya hay 1 programación ese día; revíselas en Programación.');

        // Al desactivarlo ya no afecta la programación: no hay nada que avisar.
        $this->postJson("/admin/holidays/{$holiday->id}/toggle")->assertOk()->assertJsonPath('message', 'Feriado desactivado');
    }

    public function test_switching_the_status_updates_the_summary_and_the_filter(): void
    {
        $holiday = $this->holiday('2027-05-01', 'Día del Trabajo');
        $this->holiday('2027-07-28', 'Fiestas Patrias');

        $this->postJson("/admin/holidays/{$holiday->id}/toggle")->assertOk();

        $this->assertSame(1, $this->getJson('/admin/holidays?draw=1&start=0&length=10', ['X-Requested-With' => 'XMLHttpRequest'])->json('stats.active'));
        $this->assertSame(['Día del Trabajo'], collect($this->rows('/admin/holidays?status=0'))->pluck('description')->all());
    }

    public function test_an_unknown_holiday_cannot_be_switched(): void
    {
        $this->postJson('/admin/holidays/999/toggle')->assertNotFound();
    }

    public function test_each_row_offers_the_switch_that_matches_its_state(): void
    {
        $this->holiday('2027-05-01', 'Activo');
        $this->holiday('2027-07-28', 'Inactivo', false);

        $rows = collect($this->rows('/admin/holidays'))->keyBy('description');

        $this->assertStringContainsString('class="frmToggle', $rows['Activo']['actions']);
        $this->assertStringContainsString('title="Desactivar"', $rows['Activo']['actions']);
        $this->assertStringContainsString('title="Activar"', $rows['Inactivo']['actions']);
        // Se mantienen los botones de editar y eliminar.
        $this->assertStringContainsString('btnEditar', $rows['Activo']['actions']);
        $this->assertStringContainsString('frmEliminar', $rows['Activo']['actions']);
    }

    public function test_saving_an_active_holiday_warns_about_existing_programmings_that_day(): void
    {
        $group = $this->group();
        $this->programming($group, '2027-03-03');
        $this->programming($group, '2027-03-05');

        $this->postJson('/admin/holidays', ['date' => '2027-03-03', 'description' => 'Local', 'status' => 1])
            ->assertOk()->assertJsonPath('message', 'Feriado registrado. Atención: ya hay 1 programación ese día; revíselas en Programación.');

        // Inactivo: no afecta la programación, no hay nada que avisar.
        $this->postJson('/admin/holidays', ['date' => '2027-03-05', 'description' => 'Local 2', 'status' => 0])
            ->assertOk()->assertJsonPath('message', 'Feriado registrado');
        $this->assertSame(2, Programming::count());
    }

    public function test_loading_the_peru_holidays_adds_the_official_ones_of_the_current_year(): void
    {
        $year = now()->year;
        $this->fakeService($year);

        $this->postJson('/admin/holidays/load')->assertOk()
            ->assertJsonPath('message', "Se cargaron 16 feriados de {$year}. Fuente: Nager.Date.")
            ->assertJsonPath('source', 'api');

        $this->assertSame(16, Holiday::count());
        $this->assertSame(16, Holiday::active()->count());
        $this->assertTrue(Holiday::whereDate('date', "{$year}-12-25")->where('description', 'Navidad')->exists());
        $this->assertTrue(Holiday::whereDate('date', "{$year}-07-28")->exists());
        Http::assertSent(fn (Request $request) => $request->url() === "https://date.nager.at/api/v3/PublicHolidays/{$year}/PE");
    }

    public function test_the_holidays_are_the_ones_the_service_returns(): void
    {
        $year = now()->year;
        Http::fake(['date.nager.at/*' => Http::response([
            ['date' => "{$year}-04-05", 'localName' => 'Domingo Santo', 'name' => 'Easter Sunday', 'global' => true, 'types' => ['Public']],
            ['date' => "{$year}-12-25", 'localName' => 'Navidad', 'name' => 'Christmas Day', 'global' => true, 'types' => ['Public']],
        ])]);

        $this->postJson('/admin/holidays/load')->assertOk()
            ->assertJsonPath('message', "Se cargaron 2 feriados de {$year}. Fuente: Nager.Date.");

        $this->assertSame(['Domingo Santo', 'Navidad'], Holiday::orderBy('date')->pluck('description')->all());
        $this->assertSame(2, Holiday::count());
    }

    public function test_loading_the_peru_holidays_twice_does_not_duplicate_them(): void
    {
        $year = now()->year;
        $this->fakeService($year);
        $this->holiday("{$year}-12-25", 'Navidad (editada)', false);

        $this->postJson('/admin/holidays/load')->assertOk()
            ->assertJsonPath('message', "Se cargaron 15 feriados de {$year} (1 ya estaba registrado). Fuente: Nager.Date.");
        $this->postJson('/admin/holidays/load')->assertOk()
            ->assertJsonPath('message', "Los 16 feriados de {$year} ya estaban registrados. Fuente: Nager.Date.");

        $this->assertSame(16, Holiday::count());
        // El que ya existía no se toca.
        $christmas = Holiday::whereDate('date', "{$year}-12-25")->first();
        $this->assertSame('Navidad (editada)', $christmas->description);
        $this->assertFalse($christmas->status);
    }

    public function test_without_the_service_the_system_list_is_loaded_and_the_message_says_so(): void
    {
        $year = now()->year;
        Http::fake(['date.nager.at/*' => Http::response('Servicio no disponible', 503)]);

        $this->postJson('/admin/holidays/load')->assertOk()
            ->assertJsonPath('message', "Se cargaron 16 feriados de {$year}. No se pudo consultar Nager.Date: se usó la lista de feriados incluida en el sistema.")
            ->assertJsonPath('source', 'local');

        $this->assertSame(16, Holiday::count());
        $this->assertTrue(Holiday::whereDate('date', "{$year}-06-07")->where('description', 'Batalla de Arica y Día de la Bandera')->exists());
    }

    public function test_without_internet_the_system_list_is_loaded_too(): void
    {
        Http::fake(['date.nager.at/*' => fn () => throw new ConnectionException('cURL error 6: Could not resolve host')]);

        $this->postJson('/admin/holidays/load')->assertOk()->assertJsonPath('source', 'local');

        $this->assertSame(16, Holiday::count());
    }

    public function test_the_load_message_uses_the_singular_when_only_one_holiday_is_involved(): void
    {
        $year = now()->year;
        Http::fake(['date.nager.at/*' => Http::response([
            ['date' => "{$year}-12-25", 'localName' => 'Navidad', 'global' => true, 'types' => ['Public']],
        ])]);

        $this->postJson('/admin/holidays/load')->assertJsonPath('message', "Se cargó 1 feriado de {$year}. Fuente: Nager.Date.");
        $this->postJson('/admin/holidays/load')->assertJsonPath('message', "El feriado de {$year} ya estaba registrado. Fuente: Nager.Date.");
    }

    public function test_the_programming_dates_skip_active_holidays_only(): void
    {
        $this->holiday('2027-03-03', 'Activo');
        $this->holiday('2027-03-05', 'Inactivo', false);

        [$dates, $skipped] = \App\Support\ProgrammingPlanner::dates(self::MONDAY, self::SUNDAY, [1, 3, 5]);

        $this->assertSame(['2027-03-01', '2027-03-05'], $dates);
        $this->assertSame(['2027-03-03' => 'Activo'], $skipped);
    }

    public function test_the_programming_dates_can_include_only_the_chosen_holidays(): void
    {
        $this->holiday('2027-03-03', 'Miércoles');
        $this->holiday('2027-03-05', 'Viernes');

        [$dates, $skipped, $included] = \App\Support\ProgrammingPlanner::dates(self::MONDAY, self::SUNDAY, [1, 3, 5], ['2027-03-05']);

        $this->assertSame(['2027-03-01', '2027-03-05'], $dates);
        $this->assertSame(['2027-03-03' => 'Miércoles'], $skipped);
        $this->assertSame(['2027-03-05' => 'Viernes'], $included);

        // Verdadero las incluye todas y falso (o una lista vacía) ninguna.
        $this->assertSame(['2027-03-01', '2027-03-03', '2027-03-05'], \App\Support\ProgrammingPlanner::dates(self::MONDAY, self::SUNDAY, [1, 3, 5], true)[0]);
        $this->assertSame(['2027-03-01'], \App\Support\ProgrammingPlanner::dates(self::MONDAY, self::SUNDAY, [1, 3, 5], [])[0]);
    }

    public function test_activating_a_holiday_also_warns_about_rescheduled_programmings(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, '2027-03-03');
        $night = $this->schedule('Noche', '20:00', '04:00');
        $this->putJson("/admin/programmings/{$programming->id}", ['changes' => [['type' => 'schedule', 'new_id' => $night->id, 'description' => 'Obras']]])->assertOk();
        $holiday = $this->holiday('2027-03-03', 'Local', false);

        $this->assertTrue($programming->fresh()->isRescheduled());
        $this->postJson("/admin/holidays/{$holiday->id}/toggle")
            ->assertOk()->assertJsonPath('message', 'Feriado activado. Atención: ya hay 1 programación ese día; revíselas en Programación.');
    }

    public function test_the_menu_and_the_home_page_link_to_the_new_modules(): void
    {
        $this->get('/admin')->assertOk()
            ->assertSee(route('admin.holidays.index'), false)
            ->assertSee(route('admin.staffgroups.index'), false)
            ->assertSee(route('admin.programmings.index'), false)
            ->assertSee('Grupos de personal')
            ->assertSee('Feriados');
    }
}
