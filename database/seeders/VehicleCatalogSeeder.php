<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\BrandModel;
use App\Models\VehicleColor;
use App\Models\VehicleType;
use Illuminate\Database\Seeder;

class VehicleCatalogSeeder extends Seeder
{
    public function run(): void
    {
        // Tipos de la flota de residuos sólidos.
        foreach ([
            'Compactadora' => 'Recolección domiciliaria con compactación.',
            'Volquete' => 'Limpieza de puntos críticos.',
            'Cargador frontal' => 'Carga de residuos y escombros.',
            'Retroexcavadora' => 'Movimiento de tierras y residuos.',
            'Minicargador' => 'Carga en espacios reducidos.',
            'Camioneta' => 'Supervisión y apoyo.',
        ] as $name => $description) {
            VehicleType::updateOrCreate(['name' => $name], ['description' => $description]);
        }

        foreach ([
            'Blanco' => '#FFFFFF',
            'Negro' => '#000000',
            'Gris' => '#808080',
            'Rojo' => '#DC3545',
            'Azul' => '#0D6EFD',
            'Verde' => '#198754',
            'Amarillo' => '#FFC107',
            'Naranja' => '#FD7E14',
        ] as $name => $code) {
            VehicleColor::updateOrCreate(['name' => $name], ['code' => $code]);
        }

        foreach ([
            'Volvo' => ['FM', 'FMX'],
            'Mack' => ['Granite'],
            'Hino' => ['500 Series'],
            'Isuzu' => ['FVR', 'NPR'],
            'Freightliner' => ['M2 106'],
            'Toyota' => ['Hilux'],
        ] as $brandName => $models) {
            $brand = Brand::updateOrCreate(['name' => $brandName]);

            foreach ($models as $modelName) {
                BrandModel::updateOrCreate(['brand_id' => $brand->id, 'name' => $modelName]);
            }
        }
    }
}
