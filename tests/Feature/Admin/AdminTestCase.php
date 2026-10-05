<?php

namespace Tests\Feature\Admin;

use App\Models\Brand;
use App\Models\BrandModel;
use App\Models\User;
use App\Models\UserType;
use App\Models\Vehicle;
use App\Models\VehicleColor;
use App\Models\VehicleType;
use Database\Seeders\UserTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class AdminTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UserTypeSeeder::class);
        $this->actingAs(User::factory()->create());
    }

    /** Crea una persona del personal operativo (por defecto, ayudante activo). */
    protected function makePerson(array $overrides = []): User
    {
        static $count = 0;
        $count++;

        return User::factory()->create(array_merge([
            'name' => 'Persona',
            'lastname' => 'Prueba ' . $count,
            'dni' => sprintf('5%07d', $count),
            'usertype_id' => UserType::where('name', UserType::ASSISTANT)->value('id'),
            'status' => true,
        ], $overrides));
    }

    /** Datos válidos de un vehículo; crea el catálogo necesario (marca, modelo, tipo y color). */
    protected function vehicleData(array $overrides = []): array
    {
        $brand = Brand::firstOrCreate(['name' => 'Volvo']);
        $model = BrandModel::firstOrCreate(['brand_id' => $brand->id, 'name' => 'FM'], ['code' => 'FM-Vol']);

        return array_merge([
            'name' => 'Compactadora 01',
            'code' => 'COMP-01',
            'plate' => 'ABC-123',
            'year' => 2021,
            'occupant_capacity' => 3,
            'load_capacity' => 10,
            'fuel_capacity' => 250,
            'compaction_capacity' => 180,
            'status' => Vehicle::STATUS_AVAILABLE,
            'brand_id' => $brand->id,
            'model_id' => $model->id,
            'type_id' => VehicleType::firstOrCreate(['name' => 'Compactadora'])->id,
            'color_id' => VehicleColor::firstOrCreate(['name' => 'Blanco'], ['code' => '#FFFFFF'])->id,
        ], $overrides);
    }
}
