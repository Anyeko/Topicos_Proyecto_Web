<?php

namespace Database\Seeders;

use App\Models\ChangeReason;
use Illuminate\Database\Seeder;

class ChangeReasonSeeder extends Seeder
{
    /** Motivos de cambio iniciales (el usuario puede editarlos, desactivarlos y agregar otros). Solo se crean los que faltan. */
    public function run(): void
    {
        foreach ([
            ['name' => 'Imprevistos', 'description' => 'Situación imprevista que obliga a cambiar la programación.'],
            ['name' => 'Inasistencia del personal', 'description' => 'La persona asignada no puede asistir ese día.'],
            ['name' => 'Permiso o licencia del personal', 'description' => 'La persona asignada tiene un permiso o una licencia.'],
            ['name' => 'Avería o mantenimiento del vehículo', 'description' => 'El vehículo no puede salir ese día.'],
            ['name' => 'Obras o cierre de vías', 'description' => 'Obras o cierres que impiden el recorrido en el horario previsto.'],
            ['name' => 'Solicitud del supervisor', 'description' => 'Cambio pedido por la supervisión del servicio.'],
        ] as $reason) {
            ChangeReason::firstOrCreate(['name' => $reason['name']], $reason + ['status' => true]);
        }
    }
}
