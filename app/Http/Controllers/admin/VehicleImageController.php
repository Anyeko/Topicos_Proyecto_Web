<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Galería de imágenes de un vehículo. Los cambios (agregar, eliminar y elegir la
 * imagen principal) se arman en la pantalla y se aplican juntos al guardar.
 */
class VehicleImageController extends Controller
{
    use RespondsToCrud;

    public const MAX_FILES = 10;
    public const MAX_KB = 2048;

    public function index(Vehicle $vehicle)
    {
        $vehicle->load('images');

        return view('admin.vehicles.images', [
            'vehicle' => $vehicle,
            'images' => $vehicle->images->sortBy('id')->values()->map(fn ($image) => [
                'id' => $image->id,
                'url' => $image->url,
                'profile' => $image->profile,
            ]),
            'maxFiles' => self::MAX_FILES,
            'maxKb' => self::MAX_KB,
        ]);
    }

    /**
     * Aplica de una vez los cambios de la galería.
     *
     * - images[]: archivos nuevos (JPEG, PNG, JPG o GIF, máx. 2 MB cada uno).
     * - delete[]: ids de imágenes existentes a eliminar.
     * - profile: "existing:ID" o "new:POSICIÓN" (posición dentro de images[]); si falta o no es
     *   válida, se conserva la principal actual o, si ya no existe, la primera imagen.
     */
    public function sync(Request $request, Vehicle $vehicle)
    {
        $data = $request->validate([
            'images' => ['nullable', 'array', 'max:' . self::MAX_FILES],
            'images.*' => ['image', 'mimes:jpeg,png,jpg,gif', 'max:' . self::MAX_KB],
            'delete' => ['nullable', 'array'],
            'delete.*' => ['integer'],
            'profile' => ['nullable', 'regex:/^(existing|new):\d+$/'],
        ]);

        $removedPaths = [];

        DB::transaction(function () use ($request, $vehicle, $data, &$removedPaths) {
            // Solo se eliminan imágenes de este vehículo.
            $vehicle->images()->whereIn('id', $data['delete'] ?? [])->get()->each(function ($image) use (&$removedPaths) {
                $removedPaths[] = $image->image;
                $image->delete();
            });

            $created = [];
            foreach ($request->file('images', []) as $position => $file) {
                $created[$position] = $vehicle->images()->create([
                    'image' => $file->store('vehicle_images', 'public'),
                    'profile' => false,
                ]);
            }

            $profile = null;
            if (! empty($data['profile'])) {
                [$kind, $reference] = explode(':', $data['profile']);
                $profile = $kind === 'new'
                    ? ($created[(int) $reference] ?? null)
                    : $vehicle->images()->find((int) $reference);
            }

            $profile ??= $vehicle->images()->where('profile', true)->first()
                ?? $vehicle->images()->orderBy('id')->first();

            $vehicle->images()->update(['profile' => false]);
            $profile?->update(['profile' => true]);
        });

        Storage::disk('public')->delete($removedPaths);

        return $this->ok('Fotos del vehículo actualizadas');
    }
}
