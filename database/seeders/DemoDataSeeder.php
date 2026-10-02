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

        $compactor = VehicleType::where('name', 'Compactadora')->value('id');
        $white = VehicleColor::where('name', 'Blanco')->value('id');

        foreach ([
            ['COMP-01', 'ABC-123', 'Volvo', 'FM', 2021],
            ['COMP-02', 'BCD-234', 'Mack', 'Granite', 2020],
            ['COMP-03', 'CDE-345', 'Hino', '500 Series', 2022],
        ] as [$code, $plate, $brandName, $modelName, $year]) {
            $model = BrandModel::where('name', $modelName)->whereHas('brand', fn ($q) => $q->where('name', $brandName))->first();

            Vehicle::updateOrCreate(['code' => $code], [
                'name' => 'Compactadora ' . substr($code, -2),
                'plate' => $plate,
                'year' => $year,
                'occupant_capacity' => 3,
                'load_capacity' => 10,
                'status' => Vehicle::STATUS_AVAILABLE,
                'brand_id' => $model->brand_id,
                'model_id' => $model->id,
                'type_id' => $compactor,
                'color_id' => $white,
            ]);
        }
    }
}
