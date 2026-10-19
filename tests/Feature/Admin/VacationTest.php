<?php

namespace Tests\Feature\Admin;

use App\Models\Contract;
use App\Models\User;
use App\Models\Vacation;
use Illuminate\Support\Carbon;

/** Vacaciones del Avance 03: solicitudes pendientes que se aprueban o rechazan y que descuentan días del año. */
class VacationTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-10-18 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** Persona con derecho a vacaciones (contrato permanente vigente por defecto). */
    private function entitled(string $type = Contract::PERMANENT, array $overrides = []): User
    {
        $person = $this->makePerson($overrides);
        Contract::create(['user_id' => $person->id, 'type' => $type, 'start_date' => '2025-01-01', 'salary' => 1500]);

        return $person;
    }

    private function request(User $person, string $start, int $days, array $extra = [])
    {
        return $this->postJson('/admin/vacations', array_merge(['user_id' => $person->id, 'start_date' => $start, 'days' => $days], $extra));
    }

    private function vacation(User $person, string $start, int $days, string $status = Vacation::PENDING): Vacation
    {
        return Vacation::create([
            'user_id' => $person->id, 'start_date' => $start, 'days' => $days, 'status' => $status,
            'end_date' => Vacation::endDateFor(Carbon::parse($start), $days)->toDateString(),
        ]);
    }

    // ------------------------------------------------------------------ Registro de la solicitud

    public function test_a_request_is_registered_as_pending_with_the_end_date_calculated(): void
    {
        $person = $this->entitled();

        $this->request($person, '2026-04-13', 15)->assertOk();

        $vacation = Vacation::firstOrFail();
        $this->assertSame(Vacation::PENDING, $vacation->status);
        $this->assertSame('2026-04-27', $vacation->end_date->toDateString()); // el día de inicio cuenta: 13 + 14 = 27
        $this->assertSame(15, $vacation->days);
    }

    public function test_the_end_date_sent_by_the_client_is_ignored(): void
    {
        $person = $this->entitled();

        $this->request($person, '2026-04-13', 5, ['end_date' => '2026-12-31'])->assertOk();

        $this->assertSame('2026-04-17', Vacation::firstOrFail()->end_date->toDateString());
    }

    public function test_appointed_and_permanent_personnel_can_request_but_temporary_cannot(): void
    {
        $this->request($this->entitled(Contract::PERMANENT), '2026-04-13', 5)->assertOk();
        $this->request($this->entitled(Contract::APPOINTED), '2026-04-13', 5)->assertOk();

        $temporary = $this->makePerson();
        Contract::create(['user_id' => $temporary->id, 'type' => Contract::TEMPORARY, 'start_date' => '2026-01-01', 'end_date' => '2026-03-15', 'salary' => 1200]);

        $response = $this->request($temporary, '2026-02-10', 5)->assertJsonValidationErrors('user_id');
        $this->assertStringContainsString('contrato temporal', $response->json('errors.user_id.0'));
        $this->assertStringContainsString('nombrado o con contrato permanente', $response->json('errors.user_id.0'));
        $this->assertSame(2, Vacation::count());
    }

    public function test_personnel_without_a_contract_cannot_request(): void
    {
        $response = $this->request($this->makePerson(), '2026-04-13', 5)->assertJsonValidationErrors('user_id');

        $this->assertStringContainsString('no tiene un contrato vigente', $response->json('errors.user_id.0'));
    }

    public function test_an_inactive_contract_does_not_give_the_right_to_vacations(): void
    {
        $person = $this->entitled();
        Contract::query()->update(['is_active' => false]);

        $this->request($person, '2026-04-13', 5)->assertJsonValidationErrors('user_id');
    }

    public function test_the_contract_must_be_in_force_on_the_start_date(): void
    {
        $person = $this->makePerson();
        Contract::create(['user_id' => $person->id, 'type' => Contract::PERMANENT, 'start_date' => '2026-06-01', 'salary' => 1500]);

        $this->request($person, '2026-04-13', 5)->assertJsonValidationErrors('user_id'); // aún no tenía contrato
        $this->request($person, '2026-07-13', 5)->assertOk();
    }

    public function test_inactive_personnel_and_system_accounts_are_not_valid(): void
    {
        $this->request($this->entitled(Contract::PERMANENT, ['status' => false]), '2026-04-13', 5)->assertJsonValidationErrors('user_id');
        $this->request($this->entitled(Contract::PERMANENT, ['usertype_id' => null]), '2026-04-13', 5)->assertJsonValidationErrors('user_id');
        $this->postJson('/admin/vacations', ['start_date' => '2026-04-13', 'days' => 5])->assertJsonValidationErrors('user_id');
    }

    public function test_the_fields_are_validated_in_spanish(): void
    {
        $person = $this->entitled();

        $this->request($person, '2026-04-13', 0)->assertJsonPath('errors.days.0', 'Solicite al menos 1 día.');
        $this->request($person, '2026-04-13', 31)->assertJsonPath('errors.days.0', 'Se pueden solicitar como máximo 30 días por año.');
        $this->request($person, '2026-04-13', 2)->assertOk();
        $this->postJson('/admin/vacations', ['user_id' => $person->id, 'days' => 5])->assertJsonPath('errors.start_date.0', 'Indique la fecha de inicio de las vacaciones.');
        $this->postJson('/admin/vacations', ['user_id' => $person->id, 'start_date' => '2026-06-01'])->assertJsonPath('errors.days.0', 'Indique cuántos días de vacaciones solicita.');
        $this->postJson('/admin/vacations', ['user_id' => $person->id, 'start_date' => 'mañana', 'days' => 5])->assertJsonValidationErrors('start_date');
    }

    // ------------------------------------------------------------------ Cruces de fechas

    public function test_dates_cannot_coincide_with_a_pending_or_approved_request(): void
    {
        $person = $this->entitled();
        $this->vacation($person, '2026-04-13', 15); // pendiente, hasta el 27
        $this->vacation($person, '2026-06-01', 10, Vacation::APPROVED); // aprobada, hasta el 10

        // Inicio dentro de otra solicitud: el aviso va en la fecha de inicio.
        $this->request($person, '2026-04-20', 3)->assertJsonValidationErrors('start_date');
        $this->request($person, '2026-06-10', 3)->assertJsonValidationErrors('start_date');

        // Inicio libre pero los días llegan hasta otra solicitud: el aviso va en los días.
        $this->request($person, '2026-03-30', 20)->assertJsonValidationErrors('days')->assertJsonMissingValidationErrors('start_date');

        // Fechas pegadas (28 de abril) están bien.
        $this->request($person, '2026-04-28', 5)->assertOk();
        $this->assertSame(3, Vacation::count());
    }

    public function test_a_rejected_request_does_not_block_its_dates(): void
    {
        $person = $this->entitled();
        $this->vacation($person, '2026-04-13', 15, Vacation::REJECTED);

        $this->request($person, '2026-04-13', 15)->assertOk();
    }

    public function test_requests_of_different_people_do_not_affect_each_other(): void
    {
        $this->vacation($this->entitled(), '2026-04-13', 15);

        $this->request($this->entitled(), '2026-04-13', 15)->assertOk();
    }

    public function test_the_start_date_is_validated_first_and_hides_the_days_errors(): void
    {
        $person = $this->entitled();
        $this->vacation($person, '2026-04-13', 15);

        // Inicio dentro de otra solicitud + días fuera de rango: solo se avisa del inicio.
        $response = $this->request($person, '2026-04-20', 99)->assertStatus(422);
        $this->assertSame(['start_date'], array_keys($response->json('errors')));

        $live = $this->postJson('/admin/vacations/check', ['user_id' => $person->id, 'start_date' => '2026-04-20', 'days' => 99])->assertStatus(422);
        $this->assertSame(['start_date'], array_keys($live->json('errors')));
    }

    // ------------------------------------------------------------------ Días del año

    public function test_approved_days_reduce_the_days_available_in_the_year(): void
    {
        $person = $this->entitled();
        $this->vacation($person, '2026-02-02', 20, Vacation::APPROVED);

        $this->assertSame(10, Vacation::daysAvailable($person->id, 2026));
        $this->assertSame(30, Vacation::daysAvailable($person->id, 2027)); // cada año tiene sus 30 días

        $response = $this->request($person, '2026-05-04', 11)->assertJsonValidationErrors('days');
        $this->assertSame('La persona solo tiene 10 días disponibles en 2026 (20 ya aprobados de 30).', $response->json('errors.days.0'));

        $this->request($person, '2026-05-04', 10)->assertOk();
    }

    public function test_pending_and_rejected_requests_do_not_reduce_the_days_available(): void
    {
        $person = $this->entitled();
        $this->vacation($person, '2026-02-02', 20);
        $this->vacation($person, '2026-03-02', 20, Vacation::REJECTED);

        $this->assertSame(30, Vacation::daysAvailable($person->id, 2026));
        $this->request($person, '2026-05-04', 30)->assertOk();
    }

    public function test_the_vacations_must_end_in_the_same_year(): void
    {
        $person = $this->entitled();

        $response = $this->request($person, '2026-12-20', 20)->assertJsonValidationErrors('days');
        $this->assertStringContainsString('dentro del mismo año', $response->json('errors.days.0'));

        $this->request($person, '2026-12-20', 12)->assertOk(); // del 20 al 31
    }

    // ------------------------------------------------------------------ Aprobar y rechazar

    public function test_approving_subtracts_the_days_and_closes_the_request(): void
    {
        $person = $this->entitled();
        $vacation = $this->vacation($person, '2026-04-13', 15);

        $this->postJson("/admin/vacations/{$vacation->id}/approve")
            ->assertOk()
            ->assertJsonPath('message', 'Vacaciones aprobadas: se descontaron 15 días de 2026 (le quedan 15)');

        $this->assertSame(Vacation::APPROVED, $vacation->fresh()->status);
        $this->assertSame(15, Vacation::daysAvailable($person->id, 2026));
    }

    public function test_rejecting_does_not_subtract_days(): void
    {
        $person = $this->entitled();
        $vacation = $this->vacation($person, '2026-04-13', 15);

        $this->postJson("/admin/vacations/{$vacation->id}/reject")->assertOk();

        $this->assertSame(Vacation::REJECTED, $vacation->fresh()->status);
        $this->assertSame(30, Vacation::daysAvailable($person->id, 2026));
    }

    public function test_only_pending_requests_can_be_approved_or_rejected(): void
    {
        $person = $this->entitled();
        $approved = $this->vacation($person, '2026-04-13', 5, Vacation::APPROVED);
        $rejected = $this->vacation($person, '2026-05-13', 5, Vacation::REJECTED);

        foreach ([$approved, $rejected] as $closed) {
            $this->postJson("/admin/vacations/{$closed->id}/approve")->assertStatus(409);
            $this->postJson("/admin/vacations/{$closed->id}/reject")->assertStatus(409);
        }

        $this->assertSame(Vacation::APPROVED, $approved->fresh()->status);
        $this->assertSame(Vacation::REJECTED, $rejected->fresh()->status);
    }

    public function test_a_request_cannot_be_approved_without_enough_days(): void
    {
        $person = $this->entitled();
        $first = $this->vacation($person, '2026-02-02', 20);
        $second = $this->vacation($person, '2026-05-04', 20); // las dos pendientes caben por separado, juntas no

        $this->postJson("/admin/vacations/{$first->id}/approve")->assertOk();

        $this->postJson("/admin/vacations/{$second->id}/approve")
            ->assertStatus(409)
            ->assertJsonPath('message', 'No se puede aprobar: la persona solo tiene 10 días disponibles en 2026 y la solicitud es de 20.');
        $this->assertSame(Vacation::PENDING, $second->fresh()->status);
    }

    public function test_a_request_cannot_be_approved_if_the_person_lost_the_contract(): void
    {
        $person = $this->entitled();
        $vacation = $this->vacation($person, '2026-04-13', 5);
        Contract::query()->update(['is_active' => false]);

        $this->postJson("/admin/vacations/{$vacation->id}/approve")->assertStatus(409);
        $this->assertSame(Vacation::PENDING, $vacation->fresh()->status);
    }

    // ------------------------------------------------------------------ Editar y eliminar

    public function test_a_pending_request_can_be_edited_and_the_end_is_recalculated(): void
    {
        $person = $this->entitled();
        $vacation = $this->vacation($person, '2026-04-13', 15);

        // Cambiar solo los días no choca con la propia solicitud.
        $this->putJson("/admin/vacations/{$vacation->id}", ['start_date' => '2026-04-13', 'days' => 20, 'notes' => 'Viaje'])->assertOk();

        $vacation->refresh();
        $this->assertSame('2026-05-02', $vacation->end_date->toDateString());
        $this->assertSame(20, $vacation->days);
        $this->assertSame('Viaje', $vacation->notes);
        $this->assertSame(Vacation::PENDING, $vacation->status);
    }

    public function test_the_person_of_a_request_cannot_be_changed(): void
    {
        $person = $this->entitled();
        $vacation = $this->vacation($person, '2026-04-13', 5);

        $this->putJson("/admin/vacations/{$vacation->id}", ['user_id' => $this->entitled()->id, 'start_date' => '2026-04-13', 'days' => 5])->assertOk();

        $this->assertSame($person->id, $vacation->fresh()->user_id);
    }

    public function test_an_edit_is_validated_like_a_new_request(): void
    {
        $person = $this->entitled();
        $this->vacation($person, '2026-06-01', 10);
        $vacation = $this->vacation($person, '2026-04-13', 5);

        $this->putJson("/admin/vacations/{$vacation->id}", ['start_date' => '2026-06-05', 'days' => 5])->assertJsonValidationErrors('start_date');
        $this->putJson("/admin/vacations/{$vacation->id}", ['start_date' => '2026-05-20', 'days' => 20])->assertJsonValidationErrors('days');
    }

    public function test_approved_and_rejected_requests_cannot_be_edited_or_deleted(): void
    {
        $person = $this->entitled();
        $approved = $this->vacation($person, '2026-04-13', 5, Vacation::APPROVED);
        $rejected = $this->vacation($person, '2026-05-13', 5, Vacation::REJECTED);

        foreach ([$approved, $rejected] as $closed) {
            $this->get("/admin/vacations/{$closed->id}/edit", ['X-Requested-With' => 'XMLHttpRequest'])->assertStatus(409);
            $this->putJson("/admin/vacations/{$closed->id}", ['start_date' => '2026-08-03', 'days' => 5])->assertStatus(409);
            $this->deleteJson("/admin/vacations/{$closed->id}")->assertStatus(409);
        }

        $this->assertSame('2026-04-13', $approved->fresh()->start_date->toDateString());
        $this->assertSame(2, Vacation::count());
    }

    public function test_a_pending_request_can_be_deleted(): void
    {
        $vacation = $this->vacation($this->entitled(), '2026-04-13', 5);

        $this->deleteJson("/admin/vacations/{$vacation->id}")->assertOk();

        $this->assertDatabaseCount('vacations', 0);
    }

    public function test_personnel_with_vacation_requests_cannot_be_deleted(): void
    {
        $person = $this->entitled();
        $this->vacation($person, '2026-04-13', 5);

        $this->deleteJson("/admin/personnel/{$person->id}")->assertStatus(409);
    }

    // ------------------------------------------------------------------ Datos para el formulario y el listado

    public function test_the_preview_reports_the_contract_and_the_days_of_the_year(): void
    {
        $person = $this->entitled(Contract::APPOINTED, ['name' => 'Miguel', 'lastname' => 'Díaz']);
        $this->vacation($person, '2026-02-02', 20, Vacation::APPROVED);
        $this->vacation($person, '2026-05-04', 3);
        $this->vacation($person, '2026-07-06', 3, Vacation::REJECTED);

        $this->getJson('/admin/vacations/preview?' . http_build_query(['user_id' => $person->id, 'start_date' => '2026-09-01']))
            ->assertOk()
            ->assertJsonPath('person.name', 'Miguel Díaz')
            ->assertJsonPath('contract', 'Nombrado')
            ->assertJsonPath('entitled', true)
            ->assertJsonPath('year', 2026)
            ->assertJsonPath('taken', 20)
            ->assertJsonPath('available', 10)
            ->assertJsonCount(2, 'requests'); // la rechazada no se muestra
    }

    public function test_the_preview_says_when_the_person_is_not_entitled(): void
    {
        $this->getJson('/admin/vacations/preview?' . http_build_query(['user_id' => $this->makePerson()->id]))
            ->assertOk()->assertJsonPath('entitled', false)->assertJsonPath('contract', null);
    }

    public function test_the_live_check_reports_errors_and_ignores_what_is_empty(): void
    {
        $person = $this->entitled();
        $this->vacation($person, '2026-04-13', 15, Vacation::APPROVED);

        $this->postJson('/admin/vacations/check', [])->assertOk();
        $this->postJson('/admin/vacations/check', ['user_id' => $person->id])->assertOk();
        $this->postJson('/admin/vacations/check', ['user_id' => $person->id, 'start_date' => '2026-04-20'])->assertJsonValidationErrors('start_date');
        $this->postJson('/admin/vacations/check', ['user_id' => $person->id, 'start_date' => '2026-08-03', 'days' => 40])->assertJsonValidationErrors('days');
        $this->postJson('/admin/vacations/check', ['user_id' => $this->makePerson()->id])->assertJsonValidationErrors('user_id');
    }

    public function test_the_live_check_on_edit_ignores_the_request_itself(): void
    {
        $person = $this->entitled();
        $vacation = $this->vacation($person, '2026-04-13', 15);

        $this->postJson("/admin/vacations/check/{$vacation->id}", ['start_date' => '2026-04-14', 'days' => 15])->assertOk();
    }

    public function test_the_list_shows_the_remaining_days_and_the_actions_only_for_pending_requests(): void
    {
        $person = $this->entitled(Contract::PERMANENT, ['name' => 'Miguel', 'lastname' => 'Díaz Vidarte']);
        $this->vacation($person, '2026-02-02', 20, Vacation::APPROVED);
        $this->vacation($person, '2026-05-04', 5);

        $rows = $this->getJson('/admin/vacations?draw=1&start=0&length=10&order[0][column]=2&order[0][dir]=asc&columns[2][data]=start_date&columns[2][name]=start_date&columns[2][orderable]=true',
            ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data');

        $this->assertCount(2, $rows);

        [$approved, $pending] = $rows;
        $this->assertStringContainsString('Aprobada', $approved['status']);
        $this->assertStringContainsString('bi-lock', $approved['actions']);
        $this->assertStringNotContainsString('btnEditar', $approved['actions']);

        $this->assertStringContainsString('Pendiente', $pending['status']);
        foreach (['frmDecision', 'data-kind="approve"', 'data-kind="reject"', 'btnEditar', 'frmEliminar'] as $needle) {
            $this->assertStringContainsString($needle, $pending['actions']);
        }
        $this->assertStringContainsString('>10<', $pending['remaining']); // 30 - 20 aprobados
        $this->assertSame('04/05/2026', $pending['start_date']);
        $this->assertStringContainsString('Miguel Díaz Vidarte', $pending['person']);
    }

    public function test_the_list_page_has_the_guide_columns(): void
    {
        $this->get('/admin/vacations')
            ->assertOk()
            ->assertSee('Vacaciones')
            ->assertSee('<th>Inicio</th>', false)
            ->assertSee('<th>Estado</th>', false)
            ->assertSee('<th>Restantes</th>', false)
            ->assertSee('<th>Notas</th>', false)
            ->assertSee('Nueva solicitud');
    }

    // ------------------------------------------------------------------ Disponibilidad para la programación

    public function test_only_approved_vacations_take_the_person_out_of_the_programming(): void
    {
        $person = $this->entitled();
        $this->vacation($person, '2026-10-16', 16, Vacation::APPROVED); // del 16 al 31 de octubre
        $this->vacation($person, '2026-11-02', 5);
        $this->vacation($person, '2026-12-01', 5, Vacation::REJECTED);

        $this->assertTrue($person->isOnVacationOn('2026-10-16'));
        $this->assertTrue($person->isOnVacationOn('2026-10-31'));
        $this->assertFalse($person->isOnVacationOn('2026-10-15'));
        $this->assertFalse($person->isOnVacationOn('2026-11-03')); // pendiente
        $this->assertFalse($person->isOnVacationOn('2026-12-02')); // rechazada

        $this->assertFalse($person->isAvailableOn('2026-10-20')); // de vacaciones
        $this->assertTrue($person->isAvailableOn('2026-11-03'));
    }

    public function test_availability_also_requires_an_active_contract(): void
    {
        $this->assertFalse($this->makePerson()->isAvailableOn('2026-10-20')); // sin contrato
        $this->assertTrue($this->entitled()->isAvailableOn('2026-10-20'));
    }
}
