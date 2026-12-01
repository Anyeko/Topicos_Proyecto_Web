<?php

namespace Database\Seeders;

use App\Models\District;
use App\Models\Zone;
use Illuminate\Database\Seeder;

/**
 * Las seis zonas de José Leonardo Ortiz (Chiclayo, Lambayeque) con las que trabaja la municipalidad: «Zona 1» a «Zona 6», con
 * el perímetro dibujado en el mapa. Se cargan tal cual están en la base de datos del equipo (nombre, descripción, residuos promedio
 * y vértices en orden) para que cualquier instalación nueva parta de las mismas zonas. Se pueden editar desde el módulo de zonas:
 * volver a correr el seeder no pisa un perímetro ni un área que alguien ya ajustó.
 */
class ZoneSeeder extends Seeder
{
    /** Código INEI de José Leonardo Ortiz (departamento 14, provincia 01, distrito 05). */
    private const DISTRICT_CODE = '140105';

    /** @return array<string, array{description: string, waste: float, points: array<int, array{0: float, 1: float}>}> */
    private static function zones(): array
    {
        return [
            'Zona 1' => [
                'description' => 'Sector centro de José Leonardo Ortiz', 'waste' => 5600,
                'points' => [
                    [-6.7486112, -79.8497804], [-6.7543859, -79.8503596], [-6.7561564, -79.8337570], [-6.7483787, -79.8329524],
                    [-6.7461519, -79.8365035], [-6.7456831, -79.8379845], [-6.7455872, -79.8396578], [-6.7457150, -79.8406338],
                    [-6.7460879, -79.8420389], [-6.7467911, -79.8433490], [-6.7485491, -79.8453231], [-6.7489753, -79.8468686],
                ],
            ],
            'Zona 2' => [
                'description' => 'Sector este de José Leonardo Ortiz', 'waste' => 3400,
                'points' => [
                    [-6.7451530, -79.8690719], [-6.7493195, -79.8653059], [-6.7522605, -79.8625575],
                    [-6.7534697, -79.8503387], [-6.7486112, -79.8497810], [-6.7449710, -79.8687172],
                ],
            ],
            'Zona 3' => [
                'description' => 'Sector norte de José Leonardo Ortiz', 'waste' => 4200,
                'points' => [
                    [-6.7600257, -79.8510361], [-6.7535539, -79.8502967], [-6.7522350, -79.8625813],
                    [-6.7542180, -79.8606827], [-6.7591734, -79.8559821],
                ],
            ],
            'Zona 4' => [
                'description' => 'Sector oeste de José Leonardo Ortiz', 'waste' => 3100,
                'points' => [
                    [-6.7543859, -79.8502954], [-6.7600417, -79.8509288], [-6.7624193, -79.8452528], [-6.7624193, -79.8433221],
                    [-6.7626537, -79.8413914], [-6.7626323, -79.8396324], [-6.7631864, -79.8347176], [-6.7561972, -79.8338810],
                ],
            ],
            'Zona 5' => [
                'description' => 'Sector sur de José Leonardo Ortiz', 'waste' => 4800,
                'points' => [
                    [-6.7631401, -79.8346611], [-6.7562361, -79.8338030], [-6.7575573, -79.8211035],
                    [-6.7625434, -79.8303278], [-6.7635236, -79.8315291],
                ],
            ],
            'Zona 6' => [
                'description' => 'Recojo', 'waste' => 150,
                'points' => [
                    [-6.7483719, -79.8329632], [-6.7562431, -79.8337361], [-6.7567625, -79.8287428], [-6.7575699, -79.8210329],
                    [-6.7571277, -79.8203998], [-6.7546666, -79.8239404], [-6.7512985, -79.8287199],
                ],
            ],
        ];
    }

    public function run(): void
    {
        $district = District::with('province.department')->where('code', self::DISTRICT_CODE)->firstOrFail();

        foreach (self::zones() as $name => $zone) {
            $record = Zone::updateOrCreate(['name' => $name], [
                'department_id' => $district->province->department_id,
                'province_id' => $district->province_id,
                'district_id' => $district->id,
                'description' => $zone['description'],
                'avg_waste' => $zone['waste'],
                'status' => true,
            ]);

            // Los puntos solo se cargan la primera vez: si alguien ajustó el perímetro, no se pisa.
            if (! $record->coords()->exists()) {
                $record->syncPoints($zone['points']);
            }

            // El área se calcula de las coordenadas solo si falta: si alguien la ajustó, no se pisa.
            if ($record->area_km2 === null) {
                $record->update(['area_km2' => Zone::calculatedAreaKm2($record->points())]);
            }
        }
    }
}
