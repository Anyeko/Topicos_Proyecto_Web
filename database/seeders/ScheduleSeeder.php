<?php

namespace Database\Seeders;

use App\Models\Schedule;
use Illuminate\Database\Seeder;

class ScheduleSeeder extends Seeder
{
    /** Turnos iniciales (editables): mañana desde las 4:00 según la operación actual. */
    public function run(): void
    {
        foreach ([
            ['name' => 'Mañana', 'time_start' => '04:00', 'time_end' => '12:00', 'description' => 'Servicio de recolección de la mañana.'],
            ['name' => 'Tarde', 'time_start' => '12:00', 'time_end' => '20:00', 'description' => 'Casos especiales: mercados, colegios y reemplazos.'],
            ['name' => 'Noche', 'time_start' => '20:00', 'time_end' => '04:00', 'description' => 'Servicio nocturno del casco urbano.'],
        ] as $schedule) {
            Schedule::updateOrCreate(['name' => $schedule['name']], $schedule);
        }
    }
}
