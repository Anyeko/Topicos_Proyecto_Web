<?php

namespace Tests\Feature\Admin;

use App\Models\Attendance;
use App\Models\Contract;
use App\Models\District;
use App\Models\Programming;
use App\Models\Schedule;
use App\Models\StaffGroup;
use App\Models\User;
use App\Models\UserType;
use App\Models\Vehicle;
use App\Models\Zone;
use Database\Seeders\UbigeoSeeder;

/**
 * Datos de ejemplo para grupos de personal y programaciones: turno, zona, vehículo, personal con contrato y un grupo.
 * Las fechas de las pruebas son de marzo de 2027 (lunes 1 de marzo) para no depender del día en que se corren.
 */
abstract class ProgrammingTestCase extends AdminTestCase
{
    /** Lunes 1 de marzo de 2027: la semana siguiente no tiene feriados. */
    protected const MONDAY = '2027-03-01';
    protected const SUNDAY = '2027-03-07';

    private int $counter = 0;

    protected function schedule(string $name = 'Mañana', string $start = '04:00', string $end = '12:00'): Schedule
    {
        return Schedule::firstOrCreate(['name' => $name], ['time_start' => $start, 'time_end' => $end]);
    }

    protected function zone(string $name = 'Zona Norte', bool $active = true): Zone
    {
        $this->seed(UbigeoSeeder::class);
        $district = District::with('province')->where('code', '140105')->firstOrFail();

        $zone = Zone::create([
            'name' => $name, 'department_id' => $district->province->department_id,
            'province_id' => $district->province_id, 'district_id' => $district->id, 'status' => $active,
        ]);
        $zone->syncPoints([[-6.7600, -79.8450], [-6.7560, -79.8450], [-6.7560, -79.8400]]);

        return $zone;
    }

    protected function vehicle(int $capacity = 3, array $overrides = []): Vehicle
    {
        $n = ++$this->counter;

        return Vehicle::create($this->vehicleData(array_merge([
            'name' => "Vehículo {$n}", 'code' => "VEH-{$n}", 'plate' => "TST-00{$n}", 'occupant_capacity' => $capacity,
        ], $overrides)));
    }

    /** Persona con contrato permanente vigente (por defecto, desde 2025). */
    protected function crew(string $role, array $overrides = [], bool $withContract = true): User
    {
        $person = $this->makePerson(array_merge(['usertype_id' => UserType::where('name', $role)->value('id')], $overrides));

        if ($withContract) {
            Contract::create(['user_id' => $person->id, 'type' => Contract::PERMANENT, 'start_date' => '2025-01-01', 'salary' => 1500]);
        }

        return $person;
    }

    protected function driver(array $overrides = [], bool $withContract = true): User
    {
        return $this->crew(UserType::DRIVER, $overrides, $withContract);
    }

    protected function assistant(array $overrides = [], bool $withContract = true): User
    {
        return $this->crew(UserType::ASSISTANT, $overrides, $withContract);
    }

    /**
     * Grupo con todo lo necesario (lunes, miércoles y viernes; conductor y un ayudante). Con $bare no trae personal.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function group(array $overrides = [], bool $bare = false): StaffGroup
    {
        $n = ++$this->counter;

        $group = StaffGroup::create(array_merge([
            'name' => "Grupo {$n}",
            'schedule_id' => $this->schedule()->id,
            'zone_id' => Zone::query()->first()?->id ?? $this->zone("Zona {$n}")->id,
            'vehicle_id' => Vehicle::query()->first()?->id ?? $this->vehicle()->id,
            'days' => [1, 3, 5],
            'driver_id' => $bare ? null : $this->driver()->id,
            'status' => true,
        ], $overrides));

        if (! $bare && ! array_key_exists('driver_id', $overrides)) {
            $group->syncAssistants([$this->assistant()->id]);
        }

        return $group;
    }

    /** Cuerpo de «Nueva programación» a partir de un grupo (lo que el formulario envía al elegirlo). */
    protected function planFor(StaffGroup $group, array $overrides = []): array
    {
        return array_merge([
            'staffgroup_id' => $group->id,
            'start_date' => self::MONDAY,
            'end_date' => self::SUNDAY,
            'days' => $group->days,
            'schedule_id' => $group->schedule_id,
            'vehicle_id' => $group->vehicle_id,
            'driver_id' => $group->driver_id,
            'assistants' => $group->assistants->pluck('id')->all(),
        ], $overrides);
    }

    /** Una programación ya guardada (un solo día). */
    protected function programming(StaffGroup $group, string $date = self::MONDAY, array $overrides = []): Programming
    {
        $programming = Programming::create(array_merge([
            'date' => $date,
            'staffgroup_id' => $group->id,
            'zone_id' => $group->zone_id,
            'schedule_id' => $group->schedule_id,
            'vehicle_id' => $group->vehicle_id,
            'driver_id' => $group->driver_id,
            'status' => Programming::SCHEDULED,
        ], $overrides));
        $programming->syncAssistants($group->assistants->pluck('id')->all());

        return $programming;
    }

    /** Marca asistencia (presente) el día de la programación: de la persona indicada o de todo su personal. */
    protected function attend(Programming $programming, ?User $user = null, string $time = '05:00'): void
    {
        foreach ($user ? [$user] : $programming->load('driver', 'assistants')->crew() as $person) {
            Attendance::create([
                'user_id' => $person->id, 'marked_at' => $programming->date->copy()->setTimeFromTimeString($time),
                'type' => Attendance::IN, 'status' => Attendance::PRESENT,
            ]);
        }
    }

    /** Una marcación presente de la persona el día de la programación, con su tipo (entrada o salida) y su hora. */
    protected function mark(Programming $programming, User $user, string $time, string $type = Attendance::IN, string $status = Attendance::PRESENT): void
    {
        Attendance::create([
            'user_id' => $user->id, 'marked_at' => $programming->date->copy()->setTimeFromTimeString($time),
            'type' => $status === Attendance::PRESENT ? $type : null, 'status' => $status,
        ]);
    }

    /** Pide al servidor (como lo hace el listado de la pantalla) y devuelve las filas. */
    protected function rows(string $url): array
    {
        return $this->getJson($url . (str_contains($url, '?') ? '&' : '?') . 'draw=1&start=0&length=100', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->json('data');
    }
}
