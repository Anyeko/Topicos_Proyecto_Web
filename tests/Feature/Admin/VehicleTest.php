<?php

namespace Tests\Feature\Admin;

use App\Models\Brand;
use App\Models\BrandModel;
use App\Models\Vehicle;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;

class VehicleTest extends AdminTestCase
{
    public function test_guests_cannot_reach_the_admin_panel(): void
    {
        Auth::logout();

        $this->get('/admin/vehicles')->assertRedirect('/login');
        $this->postJson('/admin/vehicles', [])->assertUnauthorized();
    }

    public function test_a_vehicle_can_be_created_with_a_normalized_plate_and_code(): void
    {
        $this->postJson('/admin/vehicles', $this->vehicleData(['plate' => 'abc-123', 'code' => 'comp-01']))
            ->assertOk();

        $this->assertDatabaseHas('vehicles', ['plate' => 'ABC-123', 'code' => 'COMP-01']);
    }

    #[DataProvider('validPlates')]
    public function test_accepts_the_allowed_plate_formats(string $plate): void
    {
        $this->postJson('/admin/vehicles', $this->vehicleData(['plate' => $plate]))->assertOk();
    }

    #[DataProvider('invalidPlates')]
    public function test_rejects_other_plate_formats(string $plate): void
    {
        $this->postJson('/admin/vehicles', $this->vehicleData(['plate' => $plate]))
            ->assertJsonValidationErrors('plate');
    }

    public static function validPlates(): array
    {
        return ['XXXXXX' => ['ABC123'], 'XX-XXXX' => ['AB-1234'], 'XXX-XXX' => ['ABC-123']];
    }

    public static function invalidPlates(): array
    {
        return ['too short' => ['AB12'], 'wrong dash' => ['ABCD-12'], 'symbols' => ['AB#123'], 'too long' => ['ABCDEFG']];
    }

    public function test_plate_and_code_must_be_unique(): void
    {
        $this->postJson('/admin/vehicles', $this->vehicleData())->assertOk();

        $this->postJson('/admin/vehicles', $this->vehicleData(['name' => 'Otra']))
            ->assertJsonValidationErrors(['plate', 'code']);
    }

    public function test_updating_a_vehicle_does_not_conflict_with_itself(): void
    {
        $this->postJson('/admin/vehicles', $this->vehicleData())->assertOk();
        $vehicle = Vehicle::firstOrFail();

        $this->putJson("/admin/vehicles/{$vehicle->id}", $this->vehicleData(['name' => 'Renombrado']))->assertOk();

        $this->assertSame('Renombrado', $vehicle->fresh()->name);
    }

    public function test_year_must_be_valid(): void
    {
        $this->postJson('/admin/vehicles', $this->vehicleData(['year' => 1900]))->assertJsonValidationErrors('year');
        $this->postJson('/admin/vehicles', $this->vehicleData(['year' => now()->year + 5]))->assertJsonValidationErrors('year');
    }

    public function test_the_model_must_belong_to_the_selected_brand(): void
    {
        $other = Brand::create(['name' => 'Mack']);
        $foreignModel = BrandModel::create(['brand_id' => $other->id, 'name' => 'Granite', 'code' => 'GRANITE-Mac']);

        $this->postJson('/admin/vehicles', $this->vehicleData(['model_id' => $foreignModel->id]))
            ->assertJsonValidationErrors('model_id');
    }

    private function saveImages(Vehicle $vehicle, array $payload)
    {
        return $this->postJson("/admin/vehicles/{$vehicle->id}/images", $payload);
    }

    public function test_the_first_uploaded_image_becomes_the_profile(): void
    {
        Storage::fake('public');
        $vehicle = Vehicle::create($this->vehicleData());

        $this->saveImages($vehicle, ['images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.png')]])
            ->assertOk();

        [$first, $second] = $vehicle->images()->orderBy('id')->get()->all();
        $this->assertTrue($first->profile);
        $this->assertFalse($second->profile);
        Storage::disk('public')->assertExists([$first->image, $second->image]);
    }

    public function test_a_new_image_can_be_chosen_as_the_profile_when_saving(): void
    {
        Storage::fake('public');
        $vehicle = Vehicle::create($this->vehicleData());

        $this->saveImages($vehicle, [
            'images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
            'profile' => 'new:1', // la segunda imagen enviada
        ])->assertOk();

        [$first, $second] = $vehicle->images()->orderBy('id')->get()->all();
        $this->assertFalse($first->profile);
        $this->assertTrue($second->profile);
    }

    public function test_an_existing_image_can_be_set_as_the_profile(): void
    {
        Storage::fake('public');
        $vehicle = Vehicle::create($this->vehicleData());
        $this->saveImages($vehicle, ['images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]])->assertOk();
        [$first, $second] = $vehicle->images()->orderBy('id')->get()->all();

        $this->saveImages($vehicle, ['profile' => "existing:{$second->id}"])->assertOk();

        $this->assertFalse($first->fresh()->profile);
        $this->assertTrue($second->fresh()->profile);
        $this->assertSame(1, $vehicle->images()->where('profile', true)->count());
    }

    public function test_deleting_the_profile_image_promotes_another_one_and_removes_the_file(): void
    {
        Storage::fake('public');
        $vehicle = Vehicle::create($this->vehicleData());
        $this->saveImages($vehicle, ['images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]])->assertOk();
        [$profile, $other] = $vehicle->images()->orderBy('id')->get()->all();

        $this->saveImages($vehicle, ['delete' => [$profile->id]])->assertOk();

        Storage::disk('public')->assertMissing($profile->image);
        Storage::disk('public')->assertExists($other->image);
        $this->assertDatabaseMissing('vehicleimages', ['id' => $profile->id]);
        $this->assertTrue($other->fresh()->profile);
    }

    public function test_adding_deleting_and_choosing_the_profile_can_happen_in_one_save(): void
    {
        Storage::fake('public');
        $vehicle = Vehicle::create($this->vehicleData());
        $this->saveImages($vehicle, ['images' => [UploadedFile::fake()->image('old.jpg')]])->assertOk();
        $old = $vehicle->images()->firstOrFail();

        $this->saveImages($vehicle, [
            'images' => [UploadedFile::fake()->image('new.jpg')],
            'delete' => [$old->id],
            'profile' => 'new:0',
        ])->assertOk();

        $this->assertDatabaseMissing('vehicleimages', ['id' => $old->id]);
        $this->assertSame(1, $vehicle->images()->count());
        $this->assertTrue($vehicle->images()->firstOrFail()->profile);
    }

    public function test_removing_every_image_leaves_the_vehicle_without_images(): void
    {
        Storage::fake('public');
        $vehicle = Vehicle::create($this->vehicleData());
        $this->saveImages($vehicle, ['images' => [UploadedFile::fake()->image('a.jpg')]])->assertOk();

        $this->saveImages($vehicle, ['delete' => [$vehicle->images()->value('id')]])->assertOk();

        $this->assertSame(0, $vehicle->images()->count());
    }

    public function test_images_of_another_vehicle_cannot_be_deleted_or_chosen(): void
    {
        Storage::fake('public');
        $vehicle = Vehicle::create($this->vehicleData());
        $intruder = Vehicle::create($this->vehicleData(['code' => 'VEH-002', 'plate' => 'BCD-234']));
        $foreign = $intruder->images()->create(['image' => 'vehicle_images/x.jpg', 'profile' => true]);

        $this->saveImages($vehicle, ['delete' => [$foreign->id], 'profile' => "existing:{$foreign->id}"])->assertOk();

        $this->assertDatabaseHas('vehicleimages', ['id' => $foreign->id, 'vehicle_id' => $intruder->id, 'profile' => true]);
    }

    public function test_only_jpeg_png_jpg_and_gif_images_up_to_2mb_are_accepted(): void
    {
        Storage::fake('public');
        $vehicle = Vehicle::create($this->vehicleData());

        $this->saveImages($vehicle, ['images' => [UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')]])
            ->assertJsonValidationErrors('images.0');
        $this->saveImages($vehicle, ['images' => [UploadedFile::fake()->image('big.jpg')->size(2049)]])
            ->assertJsonValidationErrors('images.0');
        $this->saveImages($vehicle, ['images' => [UploadedFile::fake()->image('anim.webp')]])
            ->assertJsonValidationErrors('images.0');

        $this->saveImages($vehicle, ['images' => [UploadedFile::fake()->image('ok.gif')->size(2048)]])->assertOk();
        $this->assertSame(1, $vehicle->images()->count());
    }

    public function test_at_most_ten_images_can_be_saved_at_once(): void
    {
        Storage::fake('public');
        $vehicle = Vehicle::create($this->vehicleData());

        $images = fn (int $count) => array_map(fn ($i) => UploadedFile::fake()->image("img{$i}.jpg"), range(1, $count));

        $this->saveImages($vehicle, ['images' => $images(11)])->assertJsonValidationErrors('images');
        $this->saveImages($vehicle, ['images' => $images(10)])->assertOk();
    }

    public function test_the_gallery_screen_lists_the_vehicle_and_its_upload_area(): void
    {
        Storage::fake('public');
        $vehicle = Vehicle::create($this->vehicleData());
        $this->saveImages($vehicle, ['images' => [UploadedFile::fake()->image('a.jpg')]])->assertOk();

        $this->get("/admin/vehicles/{$vehicle->id}/images")
            ->assertOk()
            ->assertSee($vehicle->name)
            ->assertSee($vehicle->plate)
            ->assertSee('Suelte las fotos para agregarlas')
            ->assertSee('hasta 2 MB cada una');
    }

    public function test_deleting_a_vehicle_removes_its_image_files(): void
    {
        Storage::fake('public');
        $vehicle = Vehicle::create($this->vehicleData());
        $this->saveImages($vehicle, ['images' => [UploadedFile::fake()->image('a.jpg')]])->assertOk();
        $path = $vehicle->images()->value('image');

        $this->deleteJson("/admin/vehicles/{$vehicle->id}")->assertOk();

        $this->assertDatabaseMissing('vehicles', ['id' => $vehicle->id]);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_a_brand_with_models_cannot_be_deleted(): void
    {
        $vehicle = Vehicle::create($this->vehicleData());

        $this->deleteJson("/admin/brands/{$vehicle->brand_id}")->assertStatus(409);
        $this->deleteJson("/admin/brandmodels/{$vehicle->model_id}")->assertStatus(409);
        $this->deleteJson("/admin/vehicletypes/{$vehicle->type_id}")->assertStatus(409);
        $this->deleteJson("/admin/vehiclecolors/{$vehicle->color_id}")->assertStatus(409);
    }

    public function test_the_capacities_are_required_and_cannot_be_negative(): void
    {
        foreach (['load_capacity', 'fuel_capacity', 'compaction_capacity', 'occupant_capacity'] as $field) {
            $this->postJson('/admin/vehicles', $this->vehicleData([$field => null]))->assertJsonValidationErrors($field);
        }

        $this->postJson('/admin/vehicles', $this->vehicleData(['fuel_capacity' => -1]))->assertJsonValidationErrors('fuel_capacity');
        $this->postJson('/admin/vehicles', $this->vehicleData(['load_capacity' => 14213, 'fuel_capacity' => 60, 'compaction_capacity' => 180.5]))
            ->assertOk();

        $this->assertDatabaseHas('vehicles', ['fuel_capacity' => 60, 'compaction_capacity' => 180.5]);
    }

    public function test_the_model_code_is_required_and_unique(): void
    {
        $brand = Brand::create(['name' => 'Toyota']);

        $this->postJson('/admin/brandmodels', ['brand_id' => $brand->id, 'name' => 'Hilux', 'code' => ''])
            ->assertJsonValidationErrors('code');

        $this->postJson('/admin/brandmodels', ['brand_id' => $brand->id, 'name' => 'Hilux', 'code' => 'HILUX-Toy'])->assertOk();
        $other = Brand::create(['name' => 'Hyundai']);
        $this->postJson('/admin/brandmodels', ['brand_id' => $other->id, 'name' => 'Hilux', 'code' => 'HILUX-Toy'])
            ->assertJsonValidationErrors('code');
    }

    public function test_a_model_can_be_updated_without_changing_its_code(): void
    {
        $brand = Brand::create(['name' => 'Toyota']);
        $model = BrandModel::create(['brand_id' => $brand->id, 'name' => 'Hilux', 'code' => 'HILUX-Toy']);

        $this->putJson("/admin/brandmodels/{$model->id}", ['brand_id' => $brand->id, 'name' => 'Hilux SR', 'code' => 'HILUX-Toy'])->assertOk();

        $this->assertSame('Hilux SR', $model->fresh()->name);
    }

    public function test_the_vehicle_form_only_lists_brands_that_have_models(): void
    {
        $withModels = Brand::create(['name' => 'Volvo']);
        BrandModel::create(['brand_id' => $withModels->id, 'name' => 'FM', 'code' => 'FM-Vol']);
        Brand::create(['name' => 'MarcaSinModelos']);

        $this->get('/admin/vehicles/create')
            ->assertOk()
            ->assertSee('Volvo')
            ->assertDontSee('MarcaSinModelos');
    }

    public function test_the_vehicle_form_warns_when_no_brand_has_models(): void
    {
        Brand::create(['name' => 'MarcaSinModelos']);

        $this->get('/admin/vehicles/create')
            ->assertOk()
            ->assertSee('Aún no hay marcas con modelos')
            ->assertDontSee('MarcaSinModelos');
    }

    public function test_editing_a_vehicle_still_lists_its_brand_and_hides_brands_without_models(): void
    {
        $vehicle = Vehicle::create($this->vehicleData());
        Brand::create(['name' => 'MarcaSinModelos']);

        $this->get("/admin/vehicles/{$vehicle->id}/edit")
            ->assertOk()
            ->assertSee('Volvo')
            ->assertDontSee('MarcaSinModelos');
    }

    public function test_color_code_must_be_a_hex_rgb_value(): void
    {
        $this->postJson('/admin/vehiclecolors', ['name' => 'Rojo', 'code' => 'red'])->assertJsonValidationErrors('code');
        $this->postJson('/admin/vehiclecolors', ['name' => 'Rojo', 'code' => '#dc3545'])->assertOk();

        $this->assertDatabaseHas('vehiclecolors', ['name' => 'Rojo', 'code' => '#DC3545']);
    }
}
