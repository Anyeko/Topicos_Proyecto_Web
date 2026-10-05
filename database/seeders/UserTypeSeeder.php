<?php

namespace Database\Seeders;

use App\Models\UserType;
use Illuminate\Database\Seeder;

class UserTypeSeeder extends Seeder
{
    /** Tipos de personal predefinidos: no se pueden eliminar ni renombrar. */
    public function run(): void
    {
        foreach ([
            UserType::DRIVER => 'Conduce el vehículo asignado al recorrido.',
            UserType::ASSISTANT => 'Acompaña al conductor en la recolección.',
        ] as $name => $description) {
            UserType::updateOrCreate(['name' => $name], ['description' => $description, 'protected' => true]);
        }
    }
}
