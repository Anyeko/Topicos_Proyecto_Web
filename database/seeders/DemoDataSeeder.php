<?php

namespace Database\Seeders;

use App\Models\BrandModel;
use App\Models\Contract;
use App\Models\User;
use App\Models\UserType;
use App\Models\Vacation;
use App\Models\Vehicle;
use App\Models\VehicleColor;
use App\Models\VehicleType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/** Datos de ejemplo para el entorno local (nombres, DNI y placas ficticios). */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $driver = UserType::where('name', UserType::DRIVER)->value('id');
        $assistant = UserType::where('name', UserType::ASSISTANT)->value('id');

        $people = [];

        // nombres, apellidos, DNI, licencia, tipo de personal, nacimiento, teléfono
        foreach ([
            ['Alejandro', 'Pérez Marrufo', '40000001', 'Q40000001', $driver, '1980-03-12', '987000001'],
            ['Carlos', 'Núñez Sandoval', '40000002', 'Q40000002', $driver, '1985-07-30', '987000002'],
            ['Jorge', 'Torres Díaz', '40000003', null, $assistant, '1990-11-05', '987000003'],
            ['Luis', 'Rojas Vega', '40000004', null, $assistant, '1992-01-20', null],
        ] as [$name, $lastname, $dni, $license, $usertype, $birthdate, $phone]) {
            $people[$dni] = User::updateOrCreate(['dni' => $dni], [
                'name' => $name,
                'lastname' => $lastname,
                'email' => "personal{$dni}@rsu.test",
                'password' => 'clave123',
                'license' => $license,
                'birthdate' => $birthdate,
                'phone' => $phone,
                'address' => 'Av. Grau 123, José Leonardo Ortiz',
                'usertype_id' => $usertype,
                'status' => true,
                'email_verified_at' => now(),
            ]);
        }

        // Un contrato de cada tipo y una persona sin contrato (no podrá ser asignada en la programación).
        foreach ([
            ['40000001', Contract::PERMANENT, '2024-03-01', null, 1850],
            ['40000002', Contract::APPOINTED, '2022-01-10', null, 2400],
            ['40000003', Contract::TEMPORARY, now()->subDays(20)->toDateString(), now()->addDays(40)->toDateString(), 1300],
        ] as [$dni, $type, $start, $end, $salary]) {
            Contract::updateOrCreate(['user_id' => $people[$dni]->id], [
                'type' => $type, 'start_date' => $start, 'end_date' => $end, 'salary' => $salary, 'is_active' => true,
            ]);
        }

        // Solicitudes de vacaciones de ejemplo (solo el personal nombrado o permanente puede solicitarlas):
        // una aprobada, una rechazada y dos pendientes, todas dentro del año en curso.
        $year = now()->year;

        foreach ([
            ['40000001', "{$year}-02-02", 10, Vacation::APPROVED, 'Descanso programado de verano'],
            ['40000001', "{$year}-11-09", 15, Vacation::PENDING, 'Viaje familiar'],
            ['40000002', "{$year}-03-02", 5, Vacation::REJECTED, 'Coincidía con el rol de domingos'],
            ['40000002', "{$year}-12-01", 10, Vacation::PENDING, null],
        ] as [$dni, $start, $days, $status, $notes]) {
            Vacation::updateOrCreate(['user_id' => $people[$dni]->id, 'start_date' => $start], [
                'end_date' => Vacation::endDateFor(Carbon::parse($start), $days)->toDateString(),
                'days' => $days, 'status' => $status, 'notes' => $notes,
            ]);
        }

        $white = VehicleColor::where('name', 'Blanco')->value('id');
        $grey = VehicleColor::where('name', 'Gris')->value('id');

        // código, placa, nombre, año, modelo (código), tipo, color, carga (Tn), combustible (L), compactación (Tn), personas
        foreach ([
            ['VEH-001', 'CLO-008', 'Vehículo 01', 2020, 'ATEGO-Toy', 'Volquete', $white, 11860, 250, 0, 3],
            ['VEH-002', 'CLO-002', 'Vehículo 02', 2020, 'AXOR-Toy', 'Volquete', $white, 8727, 220, 0, 3],
            ['VEH-003', 'CLO-004', 'Vehículo 03', 2022, 'ATEGO-Toy', 'Camión Recolector', $grey, 8037, 240, 180, 4],
            ['VEH-004', 'CLO-007', 'Vehículo 04', 2019, 'ATEGO-Hyu', 'Camión Recolector', $white, 14213, 260, 200, 4],
        ] as [$code, $plate, $name, $year, $modelCode, $type, $color, $load, $fuel, $compaction, $people]) {
            $model = BrandModel::where('code', $modelCode)->firstOrFail();

            Vehicle::updateOrCreate(['code' => $code], [
                'name' => $name,
                'plate' => $plate,
                'year' => $year,
                'occupant_capacity' => $people,
                'load_capacity' => $load,
                'fuel_capacity' => $fuel,
                'compaction_capacity' => $compaction,
                'status' => Vehicle::STATUS_AVAILABLE,
                'brand_id' => $model->brand_id,
                'model_id' => $model->id,
                'type_id' => VehicleType::where('name', $type)->value('id'),
                'color_id' => $color,
            ]);
        }
    }
}
