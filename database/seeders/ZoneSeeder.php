<?php

namespace Database\Seeders;

use App\Models\District;
use App\Models\Zone;
use Illuminate\Database\Seeder;

/**
 * Zonas de referencia del distrito de José Leonardo Ortiz (Chiclayo, Lambayeque). Aparecen en el mapa al crear una
 * zona nueva para no dibujar encima de ellas. Son sectores APROXIMADOS del casco urbano (cuadrantes de cuatro puntos,
 * todos dentro del límite oficial del distrito), no el sectorizado oficial de la municipalidad: se pueden editar o
 * reemplazar desde el módulo de zonas.
 */
class ZoneSeeder extends Seeder
{
    /** Código INEI de José Leonardo Ortiz (departamento 14, provincia 01, distrito 05). */
    private const DISTRICT_CODE = '140105';

    /** @return array<string, array{description: string, waste: float, points: array<int, array{0: float, 1: float}>}> */
    private static function zones(): array
    {
        // Mallas de latitud (norte a sur) y longitud (oeste a este) sobre el casco urbano.
        [$n, $a, $b] = [-6.7500, -6.7535, -6.7575];
        [$w, $x, $y, $e] = [-79.8480, -79.8430, -79.8380, -79.8335];
        // El límite sur del distrito baja hacia el este: el borde inferior de «Sur» lo sigue sin salirse.
        [$sw, $se] = [-6.7607, -6.7621];

        return [
            'Norte' => ['description' => 'Sector norte de José Leonardo Ortiz', 'waste' => 4200, 'points' => [[$n, $w], [$n, $e], [$a, $e], [$a, $w]]],
            'Oeste' => ['description' => 'Sector oeste de José Leonardo Ortiz', 'waste' => 3100, 'points' => [[$a, $w], [$a, $x], [$b, $x], [$b, $w]]],
            'Centro' => ['description' => 'Sector centro de José Leonardo Ortiz', 'waste' => 5600, 'points' => [[$a, $x], [$a, $y], [$b, $y], [$b, $x]]],
            'Este' => ['description' => 'Sector este de José Leonardo Ortiz', 'waste' => 3400, 'points' => [[$a, $y], [$a, $e], [$b, $e], [$b, $y]]],
            'Sur' => ['description' => 'Sector sur de José Leonardo Ortiz', 'waste' => 4800, 'points' => [[$b, $w], [$b, $e], [$se, $e], [$sw, $w]]],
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
