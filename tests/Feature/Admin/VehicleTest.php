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
        $foreignModel = BrandModel::create(['brand_id' => $other->id, 'name' => 'Granite']);

        $this->postJson('/admin/vehicles', $this->vehicleData(['model_id' => $foreignModel->id]))
            ->assertJsonValidationErrors('model_id');
    }

    public function test_the_first_uploaded_image_becomes_the_profile_and_can_be_changed(): void
    {
        Storage::fake('public');
        $vehicle = Vehicle::create($this->vehicleData());

        $this->postJson("/admin/vehicles/{$vehicle->id}/images", [
            'images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ])->assertOk();

        [$first, $second] = $vehicle->images()->orderBy('id')->get()->all();
        $this->assertTrue($first->profile);
        $this->assertFalse($second->profile);
        Storage::disk('public')->assertExists([$first->image, $second->image]);

        $this->putJson("/admin/vehicles/{$vehicle->id}/images/{$second->id}/profile")->assertOk();

        $this->assertFalse($first->fresh()->profile);
        $this->assertTrue($second->fresh()->profile);
    }

    public function test_deleting_the_profile_image_promotes_another_one_and_removes_the_file(): void
    {
        Storage::fake('public');
        $vehicle = Vehicle::create($this->vehicleData());
        $this->postJson("/admin/vehicles/{$vehicle->id}/images", [
            'images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ])->assertOk();
        [$profile, $other] = $vehicle->images()->orderBy('id')->get()->all();

        $this->deleteJson("/admin/vehicles/{$vehicle->id}/images/{$profile->id}")->assertOk();

        Storage::disk('public')->assertMissing($profile->image);
        $this->assertTrue($other->fresh()->profile);
    }

    public function test_an_image_of_another_vehicle_cannot_be_touched(): void
    {
        Storage::fake('public');
        $vehicle = Vehicle::create($this->vehicleData());
        $intruder = Vehicle::create($this->vehicleData(['code' => 'COMP-02', 'plate' => 'BCD-234']));
        $image = $intruder->images()->create(['image' => 'vehicle_images/x.jpg', 'profile' => true]);

        $this->deleteJson("/admin/vehicles/{$vehicle->id}/images/{$image->id}")->assertNotFound();
        $this->putJson("/admin/vehicles/{$vehicle->id}/images/{$image->id}/profile")->assertNotFound();
    }

    public function test_only_images_are_accepted_in_the_gallery(): void
    {
        Storage::fake('public');
        $vehicle = Vehicle::create($this->vehicleData());

        $this->postJson("/admin/vehicles/{$vehicle->id}/images", [
            'images' => [UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')],
        ])->assertJsonValidationErrors('images.0');
    }

    public function test_deleting_a_vehicle_removes_its_image_files(): void
    {
        Storage::fake('public');
        $vehicle = Vehicle::create($this->vehicleData());
        $this->postJson("/admin/vehicles/{$vehicle->id}/images", ['images' => [UploadedFile::fake()->image('a.jpg')]])->assertOk();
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

    public function test_color_code_must_be_a_hex_rgb_value(): void
    {
        $this->postJson('/admin/vehiclecolors', ['name' => 'Rojo', 'code' => 'red'])->assertJsonValidationErrors('code');
        $this->postJson('/admin/vehiclecolors', ['name' => 'Rojo', 'code' => '#dc3545'])->assertOk();

        $this->assertDatabaseHas('vehiclecolors', ['name' => 'Rojo', 'code' => '#DC3545']);
    }
}
