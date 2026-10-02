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
            'Camión Recolector' => 'Vehículo para recolección de residuos',
            'Compactador' => 'Vehículo para compactar residuos',
            'Volquete' => 'Vehículo de carga volquete',
            'Cargador frontal' => 'Carga de residuos y escombros',
            'Retroexcavadora' => 'Movimiento de tierras y residuos',
            'Minicargador' => 'Carga en espacios reducidos',
            'Camioneta' => 'Supervisión y apoyo',
        ] as $name => $description) {
            VehicleType::updateOrCreate(['name' => $name], ['description' => $description]);
        }

        foreach ([
            'Gris' => ['#808080', 'Color gris metálico'],
            'Blanco' => ['#FFFFFF', 'Color blanco perlado'],
            'Negro' => ['#000000', 'Color negro sólido'],
            'Rojo' => ['#DC3545', 'Color rojo institucional'],
            'Azul' => ['#104CAD', 'Color azul municipal'],
            'Verde' => ['#198754', 'Color verde ecológico'],
            'Amarillo' => ['#FFC107', 'Color amarillo de seguridad'],
            'Naranja' => ['#FD7E14', 'Color naranja de señalización'],
        ] as $name => [$code, $description]) {
            VehicleColor::updateOrCreate(['name' => $name], ['code' => $code, 'description' => $description]);
        }

        // Marcas y modelos de ejemplo (el código del modelo es obligatorio y único).
        foreach ([
            'Mercedes Benz' => ['Marca alemana de vehículos de alta calidad', []],
            'Volvo' => ['Marca sueca especializada en vehículos pesados', [
                ['Volvo Atego', 'ATEGO-Vol', 'Modelo resistente para trabajo pesado'],
                ['Volvo FM', 'FM-Vol', 'Modelo versátil para recolección urbana'],
            ]],
            'Hyundai' => ['Marca coreana de vehículos comerciales', [
                ['Hyundai Atego', 'ATEGO-Hyu', 'Modelo resistente para trabajo pesado'],
                ['Hyundai Axor', 'AXOR-Hyu', 'Modelo avanzado con alta capacidad'],
            ]],
            'Toyota' => ['Marca japonesa reconocida mundialmente', [
                ['Toyota Atego', 'ATEGO-Toy', 'Modelo resistente para trabajo pesado'],
                ['Toyota Axor', 'AXOR-Toy', 'Modelo avanzado con alta capacidad'],
                ['Toyota Hilux', 'HILUX-Toy', 'Camioneta de supervisión y apoyo'],
            ]],
        ] as $brandName => [$description, $models]) {
            $brand = Brand::updateOrCreate(['name' => $brandName], ['description' => $description]);

            foreach ($models as [$name, $code, $modelDescription]) {
                BrandModel::updateOrCreate(
                    ['code' => $code],
                    ['brand_id' => $brand->id, 'name' => $name, 'description' => $modelDescription]
                );
            }
        }
    }
}
