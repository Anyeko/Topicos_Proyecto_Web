<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use App\Models\VehicleImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Galería de imágenes de un vehículo: subir, marcar como perfil y eliminar. */
class VehicleImageController extends Controller
{
    use RespondsToCrud;

    public function index(Vehicle $vehicle)
    {
        return view('admin.vehicles.images', [
            'vehicle' => $vehicle,
            'images' => $vehicle->images()->orderByDesc('profile')->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request, Vehicle $vehicle)
    {
        $request->validate([
            'images' => ['required', 'array', 'max:10'],
            'images.*' => ['image', 'max:4096'],
        ]);

        DB::transaction(function () use ($request, $vehicle) {
            $hasProfile = $vehicle->images()->where('profile', true)->exists();

            foreach ($request->file('images') as $file) {
                $vehicle->images()->create([
                    'image' => $file->store('vehicle_images', 'public'),
                    // La primera imagen del vehículo queda como perfil.
                    'profile' => ! $hasProfile,
                ]);
                $hasProfile = true;
            }
        });

        return $this->ok('Imágenes cargadas');
    }

    public function setProfile(Vehicle $vehicle, VehicleImage $image)
    {
        DB::transaction(function () use ($vehicle, $image) {
            $vehicle->images()->update(['profile' => false]);
            $image->update(['profile' => true]);
        });

        return $this->ok('Imagen de perfil actualizada');
    }

    public function destroy(Vehicle $vehicle, VehicleImage $image)
    {
        DB::transaction(function () use ($vehicle, $image) {
            $wasProfile = $image->profile;
            $image->delete();

            // Si se elimina la imagen de perfil, la siguiente pasa a serlo.
            if ($wasProfile) {
                $vehicle->images()->orderBy('id')->first()?->update(['profile' => true]);
            }
        });

        Storage::disk('public')->delete($image->image);

        return $this->ok('Imagen eliminada');
    }
}
