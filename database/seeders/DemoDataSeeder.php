<?php

namespace Database\Seeders;

use App\Models\BrandModel;
use App\Models\User;
use App\Models\UserType;
use App\Models\Vehicle;
use App\Models\VehicleColor;
use App\Models\VehicleType;
use Illuminate\Database\Seeder;

/** Datos de ejemplo para el entorno local (nombres, DNI y placas ficticios). */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $driver = UserType::where('name', UserType::DRIVER)->value('id');
        $assistant = UserType::where('name', UserType::ASSISTANT)->value('id');

        foreach ([
            ['Pérez Marrufo, Alejandro', '40000001', 'Q40000001', $driver, '1980-03-12'],
            ['Núñez Sandoval, Carlos', '40000002', 'Q40000002', $driver, '1985-07-30'],
            ['Torres Díaz, Jorge', '40000003', null, $assistant, '1990-11-05'],
            ['Rojas Vega, Luis', '40000004', null, $assistant, '1992-01-20'],
        ] as [$name, $dni, $license, $usertype, $birthdate]) {
            User::updateOrCreate(['dni' => $dni], [
                'name' => $name,
                'email' => "personal{$dni}@rsu.test",
                'password' => 'clave123',
                'license' => $license,
                'birthdate' => $birthdate,
                'usertype_id' => $usertype,
                'email_verified_at' => now(),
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
