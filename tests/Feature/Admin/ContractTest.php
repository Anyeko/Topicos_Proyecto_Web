<?php

namespace Tests\Feature\Admin;

use App\Models\Contract;
use App\Models\User;
use Carbon\Carbon;

class ContractTest extends AdminTestCase
{
    private function contractData(User $person, array $overrides = []): array
    {
        return array_merge([
            'user_id' => $person->id,
            'type' => Contract::TEMPORARY,
            'start_date' => '2026-01-01',
            'end_date' => '2026-03-16', // 75 días
        ], $overrides);
    }

    public function test_a_temporary_contract_can_last_exactly_75_days(): void
    {
        $person = $this->makePerson();

        // 1 de enero al 16 de marzo de 2026, ambos inclusive, son 75 días.
        $this->postJson('/admin/contracts', $this->contractData($person))->assertOk();

        $this->assertSame(75, Contract::firstOrFail()->duration_days);
    }

    public function test_a_temporary_contract_cannot_exceed_75_days(): void
    {
        $person = $this->makePerson();

        $this->postJson('/admin/contracts', $this->contractData($person, ['end_date' => '2026-03-17'])) // 76 días
            ->assertJsonValidationErrors('end_date');

        $this->assertDatabaseCount('contracts', 0);
    }

    public function test_a_temporary_contract_requires_an_end_date(): void
    {
        $person = $this->makePerson();

        $this->postJson('/admin/contracts', $this->contractData($person, ['end_date' => null]))
            ->assertJsonValidationErrors('end_date');
    }

    public function test_the_end_date_cannot_precede_the_start_date(): void
    {
        $person = $this->makePerson();

        $this->postJson('/admin/contracts', $this->contractData($person, ['end_date' => '2025-12-31']))
            ->assertJsonValidationErrors('end_date');
    }

    public function test_appointed_and_permanent_contracts_can_be_indefinite(): void
    {
        $this->postJson('/admin/contracts', $this->contractData($this->makePerson(), ['type' => Contract::APPOINTED, 'end_date' => null]))->assertOk();
        $this->postJson('/admin/contracts', $this->contractData($this->makePerson(), ['type' => Contract::PERMANENT, 'end_date' => null]))->assertOk();

        $this->assertSame(2, Contract::whereNull('end_date')->count());
    }

    public function test_the_75_day_limit_only_applies_to_temporary_contracts(): void
    {
        $this->postJson('/admin/contracts', $this->contractData($this->makePerson(), [
            'type' => Contract::PERMANENT, 'end_date' => '2027-12-31',
        ]))->assertOk();
    }

    public function test_the_contract_type_must_be_valid(): void
    {
        $this->postJson('/admin/contracts', $this->contractData($this->makePerson(), ['type' => 'practicante']))
            ->assertJsonValidationErrors('type');
    }

    public function test_contracts_of_the_same_person_cannot_overlap(): void
    {
        $person = $this->makePerson();
        $this->postJson('/admin/contracts', $this->contractData($person))->assertOk();

        $this->postJson('/admin/contracts', $this->contractData($person, ['start_date' => '2026-03-16', 'end_date' => '2026-04-30']))
            ->assertJsonValidationErrors('start_date');

        // Al día siguiente ya no se cruza.
        $this->postJson('/admin/contracts', $this->contractData($person, ['start_date' => '2026-03-17', 'end_date' => '2026-05-30']))
            ->assertOk();
    }

    public function test_an_indefinite_contract_blocks_any_later_contract(): void
    {
        $person = $this->makePerson();
        $this->postJson('/admin/contracts', $this->contractData($person, ['type' => Contract::APPOINTED, 'end_date' => null]))->assertOk();

        $this->postJson('/admin/contracts', $this->contractData($person, ['start_date' => '2030-01-01', 'end_date' => '2030-02-01']))
            ->assertJsonValidationErrors('start_date');
    }

    public function test_the_same_dates_are_allowed_for_different_people(): void
    {
        $this->postJson('/admin/contracts', $this->contractData($this->makePerson()))->assertOk();
        $this->postJson('/admin/contracts', $this->contractData($this->makePerson()))->assertOk();
    }

    public function test_updating_a_contract_does_not_conflict_with_itself(): void
    {
        $person = $this->makePerson();
        $this->postJson('/admin/contracts', $this->contractData($person))->assertOk();
        $contract = Contract::firstOrFail();

        $this->putJson("/admin/contracts/{$contract->id}", $this->contractData($person, ['end_date' => '2026-02-01']))->assertOk();

        $this->assertSame('2026-02-01', $contract->fresh()->end_date->toDateString());
    }

    public function test_system_accounts_cannot_have_contracts(): void
    {
        $admin = User::factory()->create(); // sin función

        $this->postJson('/admin/contracts', $this->contractData($admin))->assertJsonValidationErrors('user_id');
    }

    public function test_the_active_contract_on_a_date_is_found_for_scheduling(): void
    {
        $person = $this->makePerson();
        Contract::create(['user_id' => $person->id, 'type' => Contract::TEMPORARY, 'start_date' => '2026-01-01', 'end_date' => '2026-02-28']);
        Contract::create(['user_id' => $person->id, 'type' => Contract::PERMANENT, 'start_date' => '2026-03-01', 'end_date' => null]);

        $this->assertSame(Contract::TEMPORARY, $person->contractOn('2026-01-15')->type);
        $this->assertSame(Contract::TEMPORARY, $person->contractOn('2026-02-28')->type); // último día
        $this->assertSame(Contract::PERMANENT, $person->contractOn('2026-03-01')->type);
        $this->assertNull($person->contractOn('2025-12-31'));
    }

    public function test_the_status_reflects_the_dates(): void
    {
        Carbon::setTestNow('2026-06-15');
        $person = $this->makePerson();

        $upcoming = Contract::create(['user_id' => $person->id, 'type' => Contract::PERMANENT, 'start_date' => '2026-07-01']);
        $expired = Contract::create(['user_id' => $this->makePerson()->id, 'type' => Contract::TEMPORARY, 'start_date' => '2026-01-01', 'end_date' => '2026-03-01']);
        $current = Contract::create(['user_id' => $this->makePerson()->id, 'type' => Contract::APPOINTED, 'start_date' => '2020-01-01']);

        $this->assertSame('Por iniciar', $upcoming->status);
        $this->assertSame('Vencido', $expired->status);
        $this->assertSame('Vigente', $current->status);

        Carbon::setTestNow();
    }

    public function test_the_list_shows_the_contracts(): void
    {
        $this->postJson('/admin/contracts', $this->contractData($this->makePerson()))->assertOk();

        $this->getJson(
            '/admin/contracts?draw=1&start=0&length=10&order[0][column]=0&order[0][dir]=asc'
            . '&columns[0][data]=user.name&columns[0][name]=user.name&columns[0][searchable]=true&columns[0][orderable]=true',
            ['X-Requested-With' => 'XMLHttpRequest']
        )->assertOk()->assertJsonPath('recordsTotal', 1);
    }
}
