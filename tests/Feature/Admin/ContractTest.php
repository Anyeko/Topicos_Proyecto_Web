<?php

namespace Tests\Feature\Admin;

use App\Models\Contract;

/** Reglas de contratos del Avance 02: tipos, fechas, un solo contrato activo y descanso entre temporales. */
class ContractTest extends AdminTestCase
{
    private function contractData(array $overrides = []): array
    {
        return array_merge([
            'user_id' => $this->makePerson()->id,
            'type' => Contract::PERMANENT,
            'start_date' => '2026-01-01',
            'salary' => '1850.50',
            'is_active' => 1,
        ], $overrides);
    }

    private function temporary(int $userId, string $start, string $end, bool $active = true): Contract
    {
        return Contract::create([
            'user_id' => $userId, 'type' => Contract::TEMPORARY, 'start_date' => $start,
            'end_date' => $end, 'salary' => 1200, 'is_active' => $active,
        ]);
    }

    public function test_a_permanent_or_appointed_contract_only_needs_the_start_date(): void
    {
        foreach ([Contract::PERMANENT, Contract::APPOINTED] as $type) {
            $this->postJson('/admin/contracts', $this->contractData(['type' => $type]))->assertOk();
        }

        $this->assertDatabaseCount('contracts', 2);
        $this->assertDatabaseMissing('contracts', ['end_date' => '2026-12-31']);
    }

    public function test_the_end_date_is_ignored_for_permanent_and_appointed_contracts(): void
    {
        $data = $this->contractData(['end_date' => '2026-12-31']);

        $this->postJson('/admin/contracts', $data)->assertOk();

        $this->assertNull(Contract::where('user_id', $data['user_id'])->first()->end_date);
    }

    public function test_a_temporary_contract_needs_start_and_end_dates(): void
    {
        $this->postJson('/admin/contracts', $this->contractData(['type' => Contract::TEMPORARY]))
            ->assertJsonValidationErrors('end_date');

        $this->postJson('/admin/contracts', $this->contractData([
            'type' => Contract::TEMPORARY, 'start_date' => '2026-10-10', 'end_date' => '2026-10-01',
        ]))->assertJsonValidationErrors('end_date');

        $this->postJson('/admin/contracts', $this->contractData([
            'type' => Contract::TEMPORARY, 'start_date' => '2026-10-01', 'end_date' => '2026-10-31',
        ]))->assertOk();
    }

    public function test_the_end_before_start_error_is_a_readable_spanish_message(): void
    {
        $response = $this->postJson('/admin/contracts', $this->contractData([
            'type' => Contract::TEMPORARY, 'start_date' => '2026-10-10', 'end_date' => '2026-10-01',
        ]))->assertJsonValidationErrors('end_date');

        $this->assertSame('La fecha de fin no puede ser anterior a la fecha de inicio.', $response->json('errors.end_date.0'));
    }

    public function test_the_live_check_reports_date_errors_before_saving(): void
    {
        $person = $this->makePerson();
        $this->temporary($person->id, '2026-10-01', '2026-10-31');

        $check = fn (array $data) => $this->postJson('/admin/contracts/check', $data + ['user_id' => $person->id, 'is_active' => 1]);

        // Fin anterior al inicio.
        $check(['type' => 'temporal', 'start_date' => '2027-03-10', 'end_date' => '2027-03-01'])
            ->assertJsonPath('errors.end_date.0', 'La fecha de fin no puede ser anterior a la fecha de inicio.');

        // Más de 75 días.
        $check(['type' => 'temporal', 'start_date' => '2027-03-01', 'end_date' => '2027-06-30'])
            ->assertJsonPath('errors.end_date.0', 'Un contrato temporal dura como máximo 75 días.');

        // Cruce con otro contrato y descanso de 2 meses entre temporales.
        $check(['type' => 'temporal', 'start_date' => '2026-10-15', 'end_date' => '2026-11-15'])->assertJsonValidationErrors('start_date');
        $check(['type' => 'temporal', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31'])->assertJsonValidationErrors('start_date');
        $check(['type' => 'permanente', 'start_date' => '2026-10-15'])->assertJsonValidationErrors('start_date');

        // Fechas válidas.
        $check(['type' => 'temporal', 'start_date' => '2027-01-31', 'end_date' => '2027-02-28'])->assertOk();
    }

    public function test_the_start_date_is_validated_first_and_hides_the_end_date_errors(): void
    {
        $person = $this->makePerson();
        $this->temporary($person->id, '2026-10-01', '2026-10-31');

        // Inicio dentro de otro contrato + fin anterior al inicio: solo se avisa del inicio.
        $data = ['user_id' => $person->id, 'type' => 'temporal', 'start_date' => '2026-10-15', 'end_date' => '2026-10-01', 'is_active' => 1];

        $live = $this->postJson('/admin/contracts/check', $data)->assertStatus(422);
        $this->assertSame(['start_date'], array_keys($live->json('errors')));

        $save = $this->postJson('/admin/contracts', $data + ['salary' => 1500])->assertStatus(422);
        $this->assertSame(['start_date'], array_keys($save->json('errors')));

        // Inicio dentro de otro contrato + fin pasado de los 75 días: tampoco se avisa del fin.
        $long = $this->postJson('/admin/contracts/check', ['end_date' => '2027-12-31'] + $data);
        $this->assertSame(['start_date'], array_keys($long->json('errors')));

        // Corregido el inicio, ahora sí aparece el aviso del fin.
        $fixed = $this->postJson('/admin/contracts/check', ['start_date' => '2027-03-10', 'end_date' => '2027-03-01'] + $data);
        $this->assertSame(['end_date'], array_keys($fixed->json('errors')));
    }

    public function test_a_start_error_with_the_end_still_empty_is_reported_right_away(): void
    {
        $person = $this->makePerson();
        $this->temporary($person->id, '2026-10-01', '2026-10-31');

        $this->postJson('/admin/contracts/check', ['user_id' => $person->id, 'type' => 'temporal', 'start_date' => '2026-10-20'])
            ->assertJsonValidationErrors('start_date');
    }

    public function test_the_end_date_is_checked_against_contracts_that_start_later(): void
    {
        $person = $this->makePerson();
        $this->temporary($person->id, '2027-01-01', '2027-01-31');

        // Inicio libre (diciembre), pero el fin se cruzaría con enero: el error es de la fecha de fin.
        $this->postJson('/admin/contracts/check', [
            'user_id' => $person->id, 'type' => 'temporal', 'start_date' => '2026-12-01', 'end_date' => '2027-01-10', 'is_active' => 1,
        ])->assertJsonPath('errors.end_date.0', 'La fecha de fin se cruza con un contrato temporal activo de la persona (del 01/01/2027 al 31/01/2027). Debe terminar antes del 31/12/2026.')
            ->assertJsonMissingValidationErrors('start_date');
    }

    public function test_a_permanent_contract_cannot_start_before_an_existing_later_contract(): void
    {
        $person = $this->makePerson();
        $this->temporary($person->id, '2027-01-01', '2027-01-31');

        // No tiene fin, así que se cruzaría con el de enero: depende solo del inicio.
        $this->postJson('/admin/contracts', $this->contractData(['user_id' => $person->id, 'start_date' => '2026-11-01']))
            ->assertJsonValidationErrors('start_date');
        $this->postJson('/admin/contracts', $this->contractData(['user_id' => $person->id, 'start_date' => '2027-02-01']))->assertOk();
    }

    public function test_the_live_check_does_not_complain_about_what_is_still_empty(): void
    {
        $this->postJson('/admin/contracts/check', [])->assertOk();
        $this->postJson('/admin/contracts/check', ['type' => 'temporal', 'start_date' => '2026-10-01'])->assertOk(); // falta el fin
        $this->postJson('/admin/contracts/check', ['type' => 'temporal', 'start_date' => '2026-10-01', 'end_date' => '2026-10-31'])->assertOk(); // sin persona aún
    }

    public function test_the_live_check_on_edit_ignores_the_contract_itself(): void
    {
        $person = $this->makePerson();
        $contract = $this->temporary($person->id, '2026-10-01', '2026-10-31');

        $this->postJson("/admin/contracts/check/{$contract->id}", [
            'type' => 'temporal', 'start_date' => '2026-10-05', 'end_date' => '2026-11-05', 'is_active' => 1,
        ])->assertOk();
    }

    public function test_a_temporary_contract_lasts_at_most_75_days(): void
    {
        // 1 oct → 14 dic = 75 días (inclusive): permitido. 1 oct → 15 dic = 76 días: no.
        $this->postJson('/admin/contracts', $this->contractData([
            'type' => Contract::TEMPORARY, 'start_date' => '2026-10-01', 'end_date' => '2026-12-14',
        ]))->assertOk();

        $this->postJson('/admin/contracts', $this->contractData([
            'type' => Contract::TEMPORARY, 'start_date' => '2026-10-01', 'end_date' => '2026-12-15',
        ]))->assertJsonValidationErrors('end_date');
    }

    public function test_the_type_the_salary_and_the_person_are_validated(): void
    {
        $this->postJson('/admin/contracts', $this->contractData(['type' => 'honorarios']))->assertJsonValidationErrors('type');
        $this->postJson('/admin/contracts', $this->contractData(['salary' => '']))->assertJsonValidationErrors('salary');
        $this->postJson('/admin/contracts', $this->contractData(['salary' => '-5']))->assertJsonValidationErrors('salary');
        $this->postJson('/admin/contracts', $this->contractData(['user_id' => null]))->assertJsonValidationErrors('user_id');
        $this->postJson('/admin/contracts', $this->contractData(['user_id' => 9999]))->assertJsonValidationErrors('user_id');
    }

    public function test_inactive_personnel_and_system_accounts_cannot_be_contracted(): void
    {
        $inactive = $this->makePerson(['status' => false]);
        $systemAccount = $this->makePerson(['usertype_id' => null]);

        $this->postJson('/admin/contracts', $this->contractData(['user_id' => $inactive->id]))->assertJsonValidationErrors('user_id');
        $this->postJson('/admin/contracts', $this->contractData(['user_id' => $systemAccount->id]))->assertJsonValidationErrors('user_id');
    }

    public function test_a_person_cannot_have_two_active_contracts_when_one_is_permanent_or_appointed(): void
    {
        $person = $this->makePerson();
        $this->postJson('/admin/contracts', $this->contractData(['user_id' => $person->id]))->assertOk();

        // Otro indefinido, aunque empiece mucho después.
        $this->postJson('/admin/contracts', $this->contractData(['user_id' => $person->id, 'type' => Contract::APPOINTED, 'start_date' => '2027-06-01']))
            ->assertJsonValidationErrors('start_date');

        // Un temporal dentro del periodo del permanente.
        $this->postJson('/admin/contracts', $this->contractData([
            'user_id' => $person->id, 'type' => Contract::TEMPORARY, 'start_date' => '2026-03-01', 'end_date' => '2026-03-31',
        ]))->assertJsonValidationErrors('start_date');

        $this->assertDatabaseCount('contracts', 1);
    }

    public function test_temporary_contracts_of_the_same_person_cannot_overlap(): void
    {
        $person = $this->makePerson();
        $this->temporary($person->id, '2026-10-01', '2026-10-31');

        // Del 15 de octubre al 15 de noviembre se cruza con octubre.
        $this->postJson('/admin/contracts', $this->contractData([
            'user_id' => $person->id, 'type' => Contract::TEMPORARY, 'start_date' => '2026-10-15', 'end_date' => '2026-11-15',
        ]))->assertJsonValidationErrors('start_date');
    }

    public function test_two_months_must_pass_between_temporary_contracts(): void
    {
        $person = $this->makePerson();
        $this->temporary($person->id, '2026-10-01', '2026-11-30');

        $new = fn (string $start, string $end) => $this->postJson('/admin/contracts', $this->contractData([
            'user_id' => $person->id, 'type' => Contract::TEMPORARY, 'start_date' => $start, 'end_date' => $end,
        ]));

        // Al día siguiente (o antes de 2 meses) no se puede volver a contratar de forma temporal.
        $new('2026-12-01', '2026-12-31')->assertJsonValidationErrors('start_date');
        $new('2027-01-29', '2027-02-28')->assertJsonValidationErrors('start_date');

        // Pasados 2 meses desde el fin (30 nov → 30 ene) ya se puede.
        $new('2027-01-30', '2027-02-28')->assertOk();
    }

    public function test_the_rest_period_also_applies_to_a_contract_that_ends_before_an_existing_one(): void
    {
        $person = $this->makePerson();
        $this->temporary($person->id, '2027-01-01', '2027-01-31');

        $new = fn (string $start, string $end) => $this->postJson('/admin/contracts', $this->contractData([
            'user_id' => $person->id, 'type' => Contract::TEMPORARY, 'start_date' => $start, 'end_date' => $end,
        ]));

        $new('2026-10-15', '2026-11-15')->assertJsonValidationErrors('end_date'); // termina a menos de 2 meses
        $new('2026-10-01', '2026-10-31')->assertOk(); // termina el 31 oct: hay 2 meses hasta el 1 ene
    }

    public function test_a_permanent_contract_can_follow_a_temporary_one_without_waiting(): void
    {
        $person = $this->makePerson();
        $this->temporary($person->id, '2026-10-01', '2026-10-31');

        $this->postJson('/admin/contracts', $this->contractData(['user_id' => $person->id, 'start_date' => '2026-11-01']))->assertOk();
    }

    public function test_different_people_do_not_affect_each_other(): void
    {
        $this->temporary($this->makePerson()->id, '2026-10-01', '2026-10-31');

        $this->postJson('/admin/contracts', $this->contractData([
            'type' => Contract::TEMPORARY, 'start_date' => '2026-10-15', 'end_date' => '2026-11-15',
        ]))->assertOk();
    }

    public function test_inactive_contracts_do_not_block_new_ones(): void
    {
        $person = $this->makePerson();
        $this->temporary($person->id, '2026-10-01', '2026-10-31', active: false);

        $this->postJson('/admin/contracts', $this->contractData([
            'user_id' => $person->id, 'type' => Contract::TEMPORARY, 'start_date' => '2026-10-15', 'end_date' => '2026-11-15',
        ]))->assertOk();
    }

    public function test_the_rules_apply_even_if_the_contract_is_saved_as_inactive(): void
    {
        $person = $this->makePerson();
        $this->temporary($person->id, '2026-10-01', '2026-10-31');   // activo
        $inactive = fn (array $data) => $this->postJson('/admin/contracts', $this->contractData(array_merge(['user_id' => $person->id, 'is_active' => 0], $data)));

        // Se cruza con el contrato activo.
        $response = $inactive(['type' => Contract::TEMPORARY, 'start_date' => '2026-10-15', 'end_date' => '2026-11-15'])->assertJsonValidationErrors('start_date');
        $this->assertStringContainsString('Los contratos de una persona no pueden cruzarse.', $response->json('errors.start_date.0'));

        // Un permanente que empieza dentro del contrato activo.
        $inactive(['type' => Contract::PERMANENT, 'start_date' => '2026-10-15'])->assertJsonValidationErrors('start_date');

        // Entre dos temporales deben pasar 2 meses.
        $inactive(['type' => Contract::TEMPORARY, 'start_date' => '2026-12-01', 'end_date' => '2026-12-31'])->assertJsonValidationErrors('start_date');

        // La duración máxima del temporal y la fecha de fin también.
        $inactive(['type' => Contract::TEMPORARY, 'start_date' => '2027-03-01', 'end_date' => '2027-06-30'])->assertJsonValidationErrors('end_date');
        $inactive(['type' => Contract::TEMPORARY, 'start_date' => '2027-03-10', 'end_date' => '2027-03-01'])->assertJsonValidationErrors('end_date');

        $this->assertDatabaseCount('contracts', 1);

        // Con fechas válidas sí se puede guardar como inactivo.
        $inactive(['type' => Contract::TEMPORARY, 'start_date' => '2027-01-31', 'end_date' => '2027-02-28'])->assertOk();
        $this->assertDatabaseCount('contracts', 2);
        $this->assertFalse(Contract::latest('id')->first()->is_active);
    }

    public function test_the_end_date_of_an_inactive_contract_cannot_cross_a_later_active_one(): void
    {
        $person = $this->makePerson();
        $this->temporary($person->id, '2027-03-01', '2027-03-31');

        $this->postJson('/admin/contracts', $this->contractData([
            'user_id' => $person->id, 'type' => Contract::TEMPORARY, 'start_date' => '2027-01-01', 'end_date' => '2027-01-20', 'is_active' => 0,
        ]))->assertJsonValidationErrors('end_date');
    }

    public function test_the_live_check_validates_an_inactive_contract_too(): void
    {
        $person = $this->makePerson();
        $this->temporary($person->id, '2026-10-01', '2026-10-31');

        $this->postJson('/admin/contracts/check', [
            'user_id' => $person->id, 'type' => 'temporal', 'start_date' => '2026-10-15', 'end_date' => '2026-11-15', 'is_active' => 0,
        ])->assertJsonValidationErrors('start_date');

        $this->postJson('/admin/contracts/check', [
            'user_id' => $person->id, 'type' => 'temporal', 'start_date' => '2027-01-31', 'end_date' => '2027-02-28', 'is_active' => 0,
        ])->assertOk();
    }

    public function test_an_existing_contract_cannot_be_edited_into_a_conflict_even_as_inactive(): void
    {
        $person = $this->makePerson();
        $this->temporary($person->id, '2026-10-01', '2026-10-31');                     // activo
        $other = $this->temporary($person->id, '2027-06-01', '2027-06-30', active: false);

        $this->putJson("/admin/contracts/{$other->id}", [
            'type' => Contract::TEMPORARY, 'start_date' => '2026-10-15', 'end_date' => '2026-11-15', 'salary' => 1200, 'is_active' => 0,
        ])->assertJsonValidationErrors('start_date');

        $this->assertSame('2027-06-01', $other->fresh()->start_date->toDateString());
    }

    public function test_inactive_contracts_are_only_history_so_a_new_inactive_one_may_overlap_them(): void
    {
        $person = $this->makePerson();
        $this->temporary($person->id, '2026-10-01', '2026-10-31', active: false);

        $this->postJson('/admin/contracts', $this->contractData([
            'user_id' => $person->id, 'type' => Contract::TEMPORARY, 'start_date' => '2026-10-15', 'end_date' => '2026-11-15', 'is_active' => 0,
        ]))->assertOk();
    }

    public function test_a_contract_can_be_edited_without_conflicting_with_itself(): void
    {
        $person = $this->makePerson();
        $contract = $this->temporary($person->id, '2026-10-01', '2026-10-31');

        $this->putJson("/admin/contracts/{$contract->id}", [
            'type' => Contract::TEMPORARY, 'start_date' => '2026-10-05', 'end_date' => '2026-11-05', 'salary' => 1300, 'is_active' => 1,
        ])->assertOk();

        $contract->refresh();
        $this->assertSame('2026-10-05', $contract->start_date->toDateString());
        $this->assertSame('1300.00', $contract->salary);
    }

    public function test_the_person_of_a_contract_cannot_be_changed(): void
    {
        $contract = $this->temporary($this->makePerson()->id, '2026-10-01', '2026-10-31');
        $original = $contract->user_id;

        $this->putJson("/admin/contracts/{$contract->id}", [
            'user_id' => $this->makePerson()->id, 'type' => Contract::TEMPORARY,
            'start_date' => '2026-10-01', 'end_date' => '2026-10-31', 'salary' => 1200, 'is_active' => 1,
        ])->assertOk();

        $this->assertSame($original, $contract->fresh()->user_id);
    }

    public function test_a_contract_can_be_deactivated_and_reactivated(): void
    {
        $contract = $this->temporary($this->makePerson()->id, '2026-10-01', '2026-10-31');

        $this->postJson("/admin/contracts/{$contract->id}/toggle")->assertOk()->assertJsonPath('message', 'Contrato desactivado');
        $this->assertFalse($contract->fresh()->is_active);

        $this->postJson("/admin/contracts/{$contract->id}/toggle")->assertOk()->assertJsonPath('message', 'Contrato activado');
        $this->assertTrue($contract->fresh()->is_active);
    }

    public function test_reactivating_a_contract_validates_the_overlap_again(): void
    {
        $person = $this->makePerson();
        $old = $this->temporary($person->id, '2026-10-01', '2026-10-31', active: false);
        $this->temporary($person->id, '2026-10-15', '2026-11-15');

        $this->postJson("/admin/contracts/{$old->id}/toggle")->assertStatus(409);
        $this->assertFalse($old->fresh()->is_active);
    }

    public function test_contracts_cannot_be_deleted(): void
    {
        $contract = $this->temporary($this->makePerson()->id, '2026-10-01', '2026-10-31');

        $this->deleteJson("/admin/contracts/{$contract->id}")->assertStatus(405);
        $this->assertDatabaseCount('contracts', 1);
    }

    public function test_the_contract_decides_who_is_available_on_a_date(): void
    {
        $permanent = $this->makePerson();
        $temporary = $this->makePerson();
        $none = $this->makePerson();

        Contract::create(['user_id' => $permanent->id, 'type' => Contract::PERMANENT, 'start_date' => '2026-01-01', 'salary' => 1500]);
        $this->temporary($temporary->id, '2026-10-01', '2026-10-31');

        $this->assertNotNull($permanent->contractOn('2026-10-20'));
        $this->assertNull($permanent->contractOn('2025-12-31'));
        $this->assertNotNull($temporary->contractOn('2026-10-31'));
        $this->assertNull($temporary->contractOn('2026-11-01'));
        $this->assertNull($none->contractOn('2026-10-20'));
    }

    public function test_the_list_shows_the_person_the_type_and_the_state(): void
    {
        $person = $this->makePerson(['name' => 'Miguel', 'lastname' => 'Díaz Vidarte']);
        $this->temporary($person->id, now()->subDays(5)->toDateString(), now()->addDays(20)->toDateString());

        $row = $this->getJson(
            '/admin/contracts?draw=1&start=0&length=10&columns[0][data]=person&columns[0][searchable]=true&columns[0][orderable]=true',
            ['X-Requested-With' => 'XMLHttpRequest']
        )->assertOk()->json('data.0');

        $this->assertStringContainsString('Miguel Díaz Vidarte', $row['person']);
        $this->assertStringContainsString('Temporal', $row['type']);
        $this->assertStringContainsString('Vigente', $row['state']);
        $this->assertSame($person->dni, $row['dni']);
    }

    public function test_the_list_can_be_searched_by_the_name_or_dni_of_the_person(): void
    {
        $miguel = $this->makePerson(['name' => 'Miguel', 'lastname' => 'Díaz Vidarte']);
        $other = $this->makePerson(['name' => 'Rosa', 'lastname' => 'Quispe']);
        foreach ([$miguel, $other] as $person) {
            Contract::create(['user_id' => $person->id, 'type' => Contract::PERMANENT, 'start_date' => '2026-01-01', 'salary' => 1500]);
        }

        $query = fn (string $search) => $this->getJson(
            '/admin/contracts?draw=1&start=0&length=10&search[value]=' . urlencode($search)
                . '&columns[0][data]=person&columns[0][name]=person&columns[0][searchable]=true&columns[0][orderable]=true',
            ['X-Requested-With' => 'XMLHttpRequest']
        )->assertOk()->json('recordsFiltered');

        $this->assertSame(1, $query('vidarte'));
        $this->assertSame(1, $query($other->dni));
        $this->assertSame(0, $query('inexistente'));
    }
}
