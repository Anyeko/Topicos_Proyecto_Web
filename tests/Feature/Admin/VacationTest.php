<?php

namespace Tests\Feature\Admin;

use App\Models\Contract;
use App\Models\User;
use App\Models\Vacation;

class VacationTest extends AdminTestCase
{
    private function vacationData(User $person, array $overrides = []): array
    {
        return array_merge([
            'user_id' => $person->id,
            'start_date' => '2026-03-02',
            'end_date' => '2026-03-16', // 15 días
        ], $overrides);
    }

    public function test_appointed_and_permanent_personnel_can_have_vacations(): void
    {
        $this->postJson('/admin/vacations', $this->vacationData($this->makeContractedPerson(Contract::APPOINTED)))->assertOk();
        $this->postJson('/admin/vacations', $this->vacationData($this->makeContractedPerson(Contract::PERMANENT)))->assertOk();

        $this->assertSame(2, Vacation::count());
    }

    public function test_the_year_and_days_are_calculated_from_the_dates(): void
    {
        $person = $this->makeContractedPerson();

        $this->postJson('/admin/vacations', $this->vacationData($person))->assertOk();

        $vacation = Vacation::firstOrFail();
        $this->assertSame(2026, $vacation->year);
        $this->assertSame(15, $vacation->days);
    }

    public function test_temporary_personnel_cannot_have_vacations(): void
    {
        $person = $this->makeContractedPerson(Contract::TEMPORARY, '2026-01-01', '2026-03-16');

        $this->postJson('/admin/vacations', $this->vacationData($person))->assertJsonValidationErrors('user_id');
    }

    public function test_personnel_without_a_contract_cannot_have_vacations(): void
    {
        $this->postJson('/admin/vacations', $this->vacationData($this->makePerson()))->assertJsonValidationErrors('user_id');
    }

    public function test_the_contract_must_be_active_when_the_vacation_starts(): void
    {
        $expired = $this->makeContractedPerson(Contract::PERMANENT, '2018-01-01', '2025-12-31');
        $future = $this->makeContractedPerson(Contract::PERMANENT, '2026-06-01');

        $this->postJson('/admin/vacations', $this->vacationData($expired))->assertJsonValidationErrors('user_id');
        $this->postJson('/admin/vacations', $this->vacationData($future))->assertJsonValidationErrors('user_id');
    }

    public function test_a_year_allows_at_most_30_days(): void
    {
        $person = $this->makeContractedPerson();

        $this->postJson('/admin/vacations', $this->vacationData($person, ['start_date' => '2026-01-01', 'end_date' => '2026-01-31']))
            ->assertJsonValidationErrors('end_date'); // 31 días

        $this->postJson('/admin/vacations', $this->vacationData($person, ['start_date' => '2026-01-01', 'end_date' => '2026-01-30']))
            ->assertOk(); // 30 días
    }

    public function test_the_days_of_all_periods_in_a_year_add_up(): void
    {
        $person = $this->makeContractedPerson();
        $this->postJson('/admin/vacations', $this->vacationData($person, ['start_date' => '2026-02-01', 'end_date' => '2026-02-20']))->assertOk(); // 20

        $this->postJson('/admin/vacations', $this->vacationData($person, ['start_date' => '2026-06-01', 'end_date' => '2026-06-11']))
            ->assertJsonValidationErrors('end_date'); // 20 + 11 = 31
        $this->postJson('/admin/vacations', $this->vacationData($person, ['start_date' => '2026-06-01', 'end_date' => '2026-06-10']))
            ->assertOk(); // 20 + 10 = 30

        $this->assertSame(30, Vacation::scheduledDays($person->id, 2026));
    }

    public function test_each_year_has_its_own_30_days(): void
    {
        $person = $this->makeContractedPerson();
        $this->postJson('/admin/vacations', $this->vacationData($person, ['start_date' => '2026-01-01', 'end_date' => '2026-01-30']))->assertOk();

        $this->postJson('/admin/vacations', $this->vacationData($person, ['start_date' => '2027-01-01', 'end_date' => '2027-01-30']))->assertOk();
    }

    public function test_updating_a_vacation_does_not_count_its_own_days_twice(): void
    {
        $person = $this->makeContractedPerson();
        $this->postJson('/admin/vacations', $this->vacationData($person, ['start_date' => '2026-01-01', 'end_date' => '2026-01-30']))->assertOk();
        $vacation = Vacation::firstOrFail();

        $this->putJson("/admin/vacations/{$vacation->id}", $this->vacationData($person, ['start_date' => '2026-02-01', 'end_date' => '2026-03-02']))
            ->assertOk(); // sigue siendo 30 días

        $this->assertSame(30, $vacation->fresh()->days);
    }

    public function test_vacations_of_the_same_person_cannot_overlap(): void
    {
        $person = $this->makeContractedPerson();
        $this->postJson('/admin/vacations', $this->vacationData($person))->assertOk();

        $this->postJson('/admin/vacations', $this->vacationData($person, ['start_date' => '2026-03-16', 'end_date' => '2026-03-20']))
            ->assertJsonValidationErrors('start_date');
    }

    public function test_the_end_date_cannot_precede_the_start_date(): void
    {
        $this->postJson('/admin/vacations', $this->vacationData($this->makeContractedPerson(), ['end_date' => '2026-03-01']))
            ->assertJsonValidationErrors('end_date');
    }

    public function test_the_balance_shows_scheduled_and_pending_days(): void
    {
        $person = $this->makeContractedPerson();
        $this->postJson('/admin/vacations', $this->vacationData($person))->assertOk(); // 15 días

        $this->getJson("/admin/vacations/balance?user_id={$person->id}&year=2026")
            ->assertOk()
            ->assertJson(['scheduled' => 15, 'pending' => 15, 'max' => 30]);

        $this->getJson("/admin/vacations/balance?user_id={$person->id}&year=2027")->assertJson(['scheduled' => 0, 'pending' => 30]);
    }

    public function test_people_on_vacation_are_detected_for_scheduling(): void
    {
        $person = $this->makeContractedPerson();
        $this->postJson('/admin/vacations', $this->vacationData($person))->assertOk();

        $this->assertFalse($person->isOnVacationOn('2026-03-01'));
        $this->assertTrue($person->isOnVacationOn('2026-03-02'));
        $this->assertTrue($person->isOnVacationOn('2026-03-16'));
        $this->assertFalse($person->isOnVacationOn('2026-03-17'));
    }
}
