<?php

namespace Tests\Feature\Api;

use App\Models\Attendance;
use App\Models\Programming;

class DriverProgrammingsTest extends ApiTestCase
{
    private const TODAY = '/api/v1/programmings/today';

    // ---- Hoy ---------------------------------------------------------------------------------------------------------

    public function test_today_is_null_when_the_driver_has_no_programming(): void
    {
        $this->asDriver($this->driver())->getJson(self::TODAY)->assertOk()->assertExactJson(['data' => null]);
    }

    public function test_today_returns_the_programming_with_its_crew_and_who_is_present(): void
    {
        [$programming, $driver] = $this->scheduledFor();
        $assistant = $programming->assistants->first();
        $this->mark($programming, $driver, '05:48');
        $this->mark($programming, $assistant, '05:52');

        $this->asDriver($driver)->getJson(self::TODAY)
            ->assertOk()
            ->assertJsonPath('data.id', $programming->id)
            ->assertJsonPath('data.date', '2027-03-01')
            ->assertJsonPath('data.status', 'programado')
            ->assertJsonPath('data.zone.name', $programming->zone->name)
            ->assertJsonPath('data.zone.place', 'José Leonardo Ortiz · Chiclayo')
            ->assertJsonPath('data.vehicle.name', $programming->vehicle->name)
            ->assertJsonPath('data.vehicle.plate', $programming->vehicle->plate)
            ->assertJsonPath('data.schedule.name', 'Mañana')
            ->assertJsonPath('data.schedule.start', '04:00')
            ->assertJsonPath('data.schedule.end', '12:00')
            ->assertJsonCount(2, 'data.crew')
            // El conductor va primero y es «you».
            ->assertJsonPath('data.crew.0.id', $driver->id)
            ->assertJsonPath('data.crew.0.role', 'driver')
            ->assertJsonPath('data.crew.0.you', true)
            ->assertJsonPath('data.crew.0.presence', ['state' => 'in', 'time' => '05:48'])
            ->assertJsonPath('data.crew.1.id', $assistant->id)
            ->assertJsonPath('data.crew.1.role', 'assistant')
            ->assertJsonPath('data.crew.1.you', false)
            ->assertJsonPath('data.crew.1.presence', ['state' => 'in', 'time' => '05:52'])
            ->assertJsonPath('data.all_present', true)
            ->assertJsonPath('data.can_start', true)
            ->assertJsonPath('data.blocked_reason', null)
            ->assertJsonPath('data.tour', null);
    }

    public function test_today_includes_the_zone_outline_but_the_list_does_not(): void
    {
        [$programming, $driver] = $this->scheduledFor();
        $programming->zone->coords()->delete(); // la fábrica ya dibuja un perímetro; aquí se usa uno conocido
        $programming->zone->coords()->createMany([
            ['latitude' => -6.7800, 'longitude' => -79.8500, 'position' => 2],
            ['latitude' => -6.7800, 'longitude' => -79.8400, 'position' => 1],
            ['latitude' => -6.7900, 'longitude' => -79.8450, 'position' => 3],
        ]);

        // Hoy trae el perímetro (en el orden de su dibujo) para marcar la zona en el mapa del recorrido.
        $this->asDriver($driver)->getJson(self::TODAY)
            ->assertOk()
            ->assertJsonPath('data.zone.polygon', [[-6.78, -79.84], [-6.78, -79.85], [-6.79, -79.845]]);

        // El listado de próximas programaciones no lo necesita y no lo carga.
        $this->asDriver($driver)->getJson('/api/v1/programmings')
            ->assertOk()
            ->assertJsonMissingPath('data.0.zone.polygon');
    }

    public function test_a_zone_without_drawn_outline_has_an_empty_polygon(): void
    {
        [$programming, $driver] = $this->scheduledFor();
        $programming->zone->coords()->delete();

        $this->asDriver($driver)->getJson(self::TODAY)->assertOk()->assertJsonPath('data.zone.polygon', []);
    }

    public function test_it_cannot_start_while_someone_has_not_marked_attendance(): void
    {
        [$programming, $driver] = $this->scheduledFor();
        $assistant = $programming->assistants->first();
        $this->attend($programming, $driver);

        $this->asDriver($driver)->getJson(self::TODAY)
            ->assertOk()
            ->assertJsonPath('data.crew.1.presence', ['state' => 'none', 'time' => null])
            ->assertJsonPath('data.all_present', false)
            ->assertJsonPath('data.can_start', false)
            ->assertJsonPath('data.blocked_reason', "Falta marcar asistencia: {$assistant->full_name}.");
    }

    public function test_someone_who_already_marked_their_exit_no_longer_counts_as_present(): void
    {
        [$programming, $driver] = $this->scheduledFor();
        $assistant = $programming->assistants->first();
        $this->attend($programming);
        $this->mark($programming, $assistant, '05:30', Attendance::OUT);

        $this->asDriver($driver)->getJson(self::TODAY)
            ->assertJsonPath('data.crew.1.presence', ['state' => 'out', 'time' => '05:30'])
            ->assertJsonPath('data.all_present', false)
            ->assertJsonPath('data.can_start', false);
    }

    public function test_absent_marks_do_not_count_as_present(): void
    {
        [$programming, $driver] = $this->scheduledFor();
        $this->attend($programming);
        Attendance::where('user_id', $programming->assistants->first()->id)->update(['status' => Attendance::ABSENT]);

        $this->asDriver($driver)->getJson(self::TODAY)->assertJsonPath('data.can_start', false);
    }

    public function test_a_started_tour_blocks_a_second_start(): void
    {
        [$programming, $driver] = $this->scheduledFor();
        $this->attend($programming);
        $tour = $this->tourOf($programming);

        $this->asDriver($driver)->getJson(self::TODAY)
            ->assertJsonPath('data.can_start', false)
            ->assertJsonPath('data.blocked_reason', 'El recorrido ya fue iniciado.')
            ->assertJsonPath('data.tour.id', $tour->id)
            ->assertJsonPath('data.tour.finished_at', null);
    }

    public function test_a_finished_programming_shows_as_finished_with_its_tour(): void
    {
        [$programming, $driver] = $this->scheduledFor();
        $this->attend($programming);
        $tour = $this->finishedTourOf($programming);

        $this->asDriver($driver)->getJson(self::TODAY)
            ->assertJsonPath('data.status', 'finalizado')
            ->assertJsonPath('data.can_start', false)
            ->assertJsonPath('data.blocked_reason', 'Esta programación ya fue finalizada.')
            ->assertJsonPath('data.tour.id', $tour->id)
            ->assertJsonPath('data.tour.observation', 'Sin incidencias.')
            ->assertJsonPath('data.tour.distance_m', 1200);
    }

    public function test_a_tour_still_in_progress_keeps_its_programming_after_midnight(): void
    {
        // Turno de noche: la programación es de ayer, el recorrido sigue en curso y hoy tiene otra programación.
        $night = $this->schedule('Noche', '20:00', '04:00');
        [$yesterday, $driver] = $this->scheduledFor('2027-02-28', ['schedule_id' => $night->id]);
        $this->attend($yesterday, null, '19:30');
        $this->tourOf($yesterday, ['started_at' => '2027-02-28 20:05:00']);
        $todays = $this->programming($this->group(['driver_id' => $driver->id]), self::MONDAY);

        $this->asDriver($driver)->getJson(self::TODAY)
            ->assertJsonPath('data.id', $yesterday->id)
            ->assertJsonPath('data.date', '2027-02-28')
            ->assertJsonPath('data.tour.finished_at', null);

        $this->assertNotSame($todays->id, $yesterday->id);
    }

    public function test_a_driver_only_sees_his_own_programming(): void
    {
        [$mine, $driver] = $this->scheduledFor();
        [$other] = $this->scheduledFor(self::MONDAY, ['driver_id' => $this->driver()->id]);

        $this->asDriver($driver)->getJson(self::TODAY)->assertJsonPath('data.id', $mine->id);
        $this->asDriver($other->driver)->getJson(self::TODAY)->assertJsonPath('data.id', $other->id);
    }

    // ---- Próximas -----------------------------------------------------------------------------------------------------

    public function test_the_list_has_the_pending_programmings_from_today_on_in_date_order(): void
    {
        $group = $this->group();
        $driver = $group->driver;
        $friday = $this->programming($group, '2027-03-05');
        $today = $this->programming($group, self::MONDAY);
        $wednesday = $this->programming($group, '2027-03-03', ['status' => Programming::RESCHEDULED]);
        // No aparecen: una pasada, una finalizada y la de otro conductor.
        $this->programming($group, '2027-02-26');
        $this->programming($group, '2027-03-08', ['status' => Programming::FINISHED]);
        $this->programming($this->group(['driver_id' => $this->driver()->id]), '2027-03-04');

        $this->asDriver($driver)->getJson('/api/v1/programmings')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.id', $today->id)
            ->assertJsonPath('data.1.id', $wednesday->id)
            ->assertJsonPath('data.1.status', 'reprogramado')
            ->assertJsonPath('data.2.id', $friday->id);
    }

    public function test_only_todays_programming_carries_attendance_and_the_others_cannot_start_yet(): void
    {
        $group = $this->group();
        $today = $this->programming($group, self::MONDAY);
        $this->programming($group, '2027-03-03');
        $this->attend($today);

        $response = $this->asDriver($group->driver)->getJson('/api/v1/programmings')->assertOk();

        $response->assertJsonPath('data.0.can_start', true)
            ->assertJsonPath('data.0.crew.0.presence.state', 'in')
            ->assertJsonPath('data.1.can_start', false)
            ->assertJsonPath('data.1.all_present', false)
            ->assertJsonPath('data.1.blocked_reason', 'Todavía no se puede iniciar: la programación es del 03/03/2027.')
            ->assertJsonPath('data.1.crew.0.presence.state', 'none');
    }

    public function test_the_list_is_empty_without_programmings(): void
    {
        $this->asDriver($this->driver())->getJson('/api/v1/programmings')->assertOk()->assertExactJson(['data' => []]);
    }
}
