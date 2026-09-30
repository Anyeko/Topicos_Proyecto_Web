<?php

namespace Database\Seeders;

use App\Models\Attendance;
use App\Models\BrandModel;
use App\Models\Contract;
use App\Models\User;
use App\Models\UserType;
use App\Models\Vacation;
use App\Models\Vehicle;
use App\Models\VehicleColor;
use App\Models\VehicleType;
use Illuminate\Database\Seeder;

/** Datos de ejemplo para el entorno local (nombres, DNI y placas ficticios). */
class DemoDataSeeder extends Seeder
{
    /** Contratos, una vacación y asistencias de hoy para el personal de ejemplo. */
    private function seedContractsAndAttendance(): void
    {
        $today = now()->startOfDay();
        $people = User::personnel()->pluck('id', 'dni');

        foreach ([
            ['40000001', Contract::APPOINTED, '2015-03-01', null],
            ['40000002', Contract::PERMANENT, '2024-01-02', null],
            // Eventuales de hasta 75 días (el primero justo en el límite).
            ['40000003', Contract::TEMPORARY, $today->copy()->subDays(30), $today->copy()->addDays(44)],
            ['40000004', Contract::TEMPORARY, $today->copy()->subDays(10), $today->copy()->addDays(50)],
        ] as [$dni, $type, $start, $end]) {
            if (isset($people[$dni])) {
                Contract::updateOrCreate(['user_id' => $people[$dni], 'type' => $type], ['start_date' => $start, 'end_date' => $end]);
            }
        }

        if (isset($people['40000001'])) {
            $start = $today->copy()->addDays(45);
            Vacation::updateOrCreate(
                ['user_id' => $people['40000001'], 'start_date' => $start],
                ['year' => $start->year, 'end_date' => $start->copy()->addDays(9), 'days' => 10]
            );
        }

        foreach (['40000001' => '04:05:00', '40000002' => '04:10:00'] as $dni => $checkIn) {
            if (isset($people[$dni])) {
                Attendance::updateOrCreate(
                    ['user_id' => $people[$dni], 'date' => $today],
                    ['check_in' => $checkIn, 'source' => Attendance::SOURCE_WEB]
                );
            }
        }
    }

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

        $this->seedContractsAndAttendance();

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
