<?php

namespace Tests\Feature\Admin;

use App\Models\Holiday;
use App\Models\StaffGroup;
use App\Models\Vacation;
use Illuminate\Testing\TestResponse;

/**
 * La programación individual y la masiva usan las mismas reglas: lo que no se puede programar de un grupo (por contrato,
 * vacaciones o duplicidad) debe dar el mismo resultado en las dos, solo que la masiva lo hace sobre un bloque de grupos.
 */
class ProgrammingParityTest extends ProgrammingTestCase
{
    private function individual(StaffGroup $group): TestResponse
    {
        return $this->postJson('/admin/programmings/validate', $this->planFor($group))->assertOk();
    }

    private function mass(StaffGroup ...$groups): TestResponse
    {
        return $this->postJson('/admin/programmings/mass/validate', [
            'start_date' => self::MONDAY, 'end_date' => self::SUNDAY, 'groups' => collect($groups)->pluck('id')->all(),
        ])->assertOk();
    }

    /** Lo que dijo la individual y lo que dijo la masiva de ese grupo: deben coincidir en todo. */
    private function assertSameResult(TestResponse $individual, TestResponse $mass, int $position = 0): void
    {
        $group = $mass->json("groups.{$position}");

        $this->assertSame($individual->json('ok'), $group['ok']);
        $this->assertSame($individual->json('count'), $group['count']);
        $this->assertSame($individual->json('errors'), $group['errors']);
        $this->assertSame($individual->json('suggestions'), $group['suggestions']);
        $this->assertSame($individual->json('warnings'), $group['warnings']);
        $this->assertSame($individual->json('skipped'), $group['skipped']);
    }

    public function test_a_valid_group_gives_the_same_days_in_both(): void
    {
        $group = $this->group();

        $individual = $this->individual($group);
        $this->assertTrue($individual->json('ok'));
        $this->assertSameResult($individual, $this->mass($group));
    }

    public function test_a_person_without_a_contract_is_reported_the_same_way(): void
    {
        $group = $this->group();
        $group->update(['driver_id' => $this->driver(['name' => 'SinContrato'], withContract: false)->id]);
        $group = $group->fresh();

        $individual = $this->individual($group);

        $this->assertFalse($individual->json('ok'));
        $this->assertStringContainsString('Empleado no disponible por razones de contrato', $individual->json('errors.0'));
        $this->assertSameResult($individual, $this->mass($group));
    }

    public function test_a_person_on_vacation_is_reported_the_same_way_with_the_same_suggestion(): void
    {
        $group = $this->group();
        $this->assistant(['name' => 'Reemplazo']);
        Vacation::create(['user_id' => $group->assistants->first()->id, 'start_date' => '2027-03-03', 'end_date' => '2027-03-04', 'days' => 2, 'status' => Vacation::APPROVED]);

        $individual = $this->individual($group);

        $this->assertFalse($individual->json('ok'));
        $this->assertNotEmpty($individual->json('suggestions'));
        $this->assertSameResult($individual, $this->mass($group));
    }

    public function test_a_person_already_scheduled_that_day_is_reported_the_same_way(): void
    {
        $group = $this->group();
        $other = $this->group(['zone_id' => $this->zone('Zona Sur')->id, 'vehicle_id' => $this->vehicle(3)->id, 'driver_id' => $group->driver_id]);
        $this->programming($other, '2027-03-03');

        $individual = $this->individual($group);

        $this->assertFalse($individual->json('ok'));
        $this->assertStringContainsString('Ya está programado', $individual->json('errors.0'));
        $this->assertSameResult($individual, $this->mass($group));
    }

    public function test_a_vehicle_already_in_use_that_shift_is_reported_the_same_way(): void
    {
        $group = $this->group();
        $other = $this->group(['zone_id' => $this->zone('Zona Sur')->id, 'vehicle_id' => $group->vehicle_id]);
        $this->programming($other, self::MONDAY);

        $individual = $this->individual($group);

        $this->assertFalse($individual->json('ok'));
        $this->assertStringContainsString('ya está asignado a la zona', $individual->json('errors.0'));
        $this->assertSameResult($individual, $this->mass($group));
    }

    public function test_days_the_zone_already_has_and_holidays_are_skipped_the_same_way(): void
    {
        $group = $this->group();
        $this->programming($group, '2027-03-03');
        Holiday::create(['date' => '2027-03-05', 'description' => 'Feriado de prueba', 'status' => true]);

        $individual = $this->individual($group);

        $this->assertTrue($individual->json('ok'));
        $this->assertSame(1, $individual->json('count'), 'Solo queda el lunes: el miércoles ya está programado y el viernes es feriado');
        $this->assertNotEmpty($individual->json('warnings'));
        $this->assertSameResult($individual, $this->mass($group));
    }

    public function test_in_the_mass_one_group_taking_a_person_leaves_them_busy_for_the_next_group_like_a_saved_programming(): void
    {
        $first = $this->group(['name' => 'Grupo A']);
        $second = $this->group(['name' => 'Grupo B', 'zone_id' => $this->zone('Zona Sur')->id, 'vehicle_id' => $this->vehicle(3)->id, 'driver_id' => $first->driver_id]);

        // Guardada la primera, la individual de la segunda se queja de lo mismo que la masiva al llegar a ella.
        $mass = $this->mass($first, $second);
        $this->assertTrue($mass->json('groups.0.ok'));
        $this->assertFalse($mass->json('groups.1.ok'));

        $this->postJson('/admin/programmings', $this->planFor($first))->assertOk();

        $individual = $this->individual($second);
        $this->assertSame($individual->json('errors'), $mass->json('groups.1.errors'));
    }
}
