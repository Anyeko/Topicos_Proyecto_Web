<?php

namespace Tests\Feature\Admin;

use App\Models\Brand;
use App\Models\Attendance;
use App\Models\ChangeReason;
use App\Models\BrandModel;
use App\Models\Contract;
use App\Models\District;
use App\Models\Holiday;
use App\Models\Schedule;
use App\Models\User;
use App\Models\UserType;
use App\Models\Vacation;
use App\Models\Vehicle;
use App\Models\VehicleColor;
use App\Models\VehicleType;
use App\Models\Zone;
use Database\Seeders\UbigeoSeeder;
use PHPUnit\Framework\Attributes\DataProvider;

/** Todos los listados muestran cuándo se registró y cuándo se modificó cada registro. */
class ListColumnsTest extends ProgrammingTestCase
{
    public static function modules(): array
    {
        $modules = ['brands', 'brandmodels', 'vehicletypes', 'vehiclecolors', 'vehicles', 'usertypes', 'personnel', 'schedules', 'contracts', 'attendances', 'vacations', 'zones', 'holidays', 'staffgroups', 'programmings', 'changereasons'];

        return array_combine($modules, array_map(fn (string $module) => [$module], $modules));
    }

    private function createRecord(string $module): void
    {
        match ($module) {
            'brands' => Brand::create(['name' => 'Volvo']),
            'brandmodels' => BrandModel::create(['brand_id' => Brand::create(['name' => 'Volvo'])->id, 'name' => 'FM', 'code' => 'FM-Vol']),
            'vehicletypes' => VehicleType::create(['name' => 'Volquete']),
            'vehiclecolors' => VehicleColor::create(['name' => 'Blanco', 'code' => '#FFFFFF']),
            'vehicles' => Vehicle::create($this->vehicleData()),
            'personnel' => User::factory()->create([
                'dni' => '40000001',
                'usertype_id' => UserType::where('name', UserType::ASSISTANT)->value('id'),
            ]),
            'schedules' => Schedule::create(['name' => 'Mañana', 'time_start' => '04:00', 'time_end' => '12:00']),
            'contracts' => Contract::create([
                'user_id' => $this->makePerson()->id, 'type' => Contract::PERMANENT,
                'start_date' => '2026-01-01', 'salary' => 1500,
            ]),
            'attendances' => Attendance::create([
                'user_id' => $this->makePerson()->id, 'marked_at' => now()->subHour(),
                'type' => Attendance::IN, 'status' => Attendance::PRESENT,
            ]),
            'vacations' => $this->createVacation(),
            'zones' => $this->createZone(),
            'holidays' => Holiday::create(['date' => '2027-05-01', 'description' => 'Día del Trabajo', 'status' => true]),
            'staffgroups' => $this->group(),
            'programmings' => $this->programming($this->group()),
            'changereasons' => ChangeReason::create(['name' => 'Imprevistos', 'status' => true]),
            default => null, // "usertypes": los tipos predefinidos ya existen
        };
    }

    private function createVacation(): Vacation
    {
        $person = $this->makePerson();
        Contract::create(['user_id' => $person->id, 'type' => Contract::PERMANENT, 'start_date' => '2025-01-01', 'salary' => 1500]);

        return Vacation::create(['user_id' => $person->id, 'start_date' => '2026-04-13', 'end_date' => '2026-04-27', 'days' => 15]);
    }

    private function createZone(): Zone
    {
        $this->seed(UbigeoSeeder::class);
        $district = District::with('province')->where('code', '140105')->firstOrFail();

        $zone = Zone::create([
            'name' => 'Centro', 'department_id' => $district->province->department_id,
            'province_id' => $district->province_id, 'district_id' => $district->id,
        ]);
        $zone->syncPoints([[-6.7600, -79.8450], [-6.7560, -79.8450], [-6.7560, -79.8400], [-6.7600, -79.8400]]);

        return $zone;
    }

    #[DataProvider('modules')]
    public function test_the_list_page_has_registration_and_modification_headers(string $module): void
    {
        $this->get("/admin/{$module}")
            ->assertOk()
            ->assertSee('<th>Registro</th>', false)
            ->assertSee('<th>Modificación</th>', false);
    }

    #[DataProvider('modules')]
    public function test_the_list_data_includes_both_dates(string $module): void
    {
        $this->createRecord($module);

        $row = $this->getJson(
            "/admin/{$module}?draw=1&start=0&length=10&columns[0][data]=created_at&columns[0][searchable]=true&columns[0][orderable]=true",
            ['X-Requested-With' => 'XMLHttpRequest']
        )->assertOk()->json('data.0');

        $this->assertNotNull($row, "El listado de {$module} no devolvió filas.");

        foreach (['created_at', 'updated_at'] as $column) {
            $this->assertArrayHasKey($column, $row);
            // Fecha legible y la hora debajo, p. ej. «01 oct 2026» y «21:39».
            $this->assertMatchesRegularExpression('/\d{2} [[:alpha:]]+\.? \d{4}<small>\d{2}:\d{2}<\/small>/u', $row[$column]);
        }
    }
}
