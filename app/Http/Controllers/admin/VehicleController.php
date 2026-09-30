<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\BrandModel;
use App\Models\Vehicle;
use App\Models\VehicleColor;
use App\Models\VehicleType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Yajra\DataTables\DataTables;

class VehicleController extends Controller
{
    use RespondsToCrud;

    /** Placa: XXXXXX, XX-XXXX o XXX-XXX. */
    private const PLATE_REGEX = '/^([A-Z0-9]{6}|[A-Z0-9]{2}-[A-Z0-9]{4}|[A-Z0-9]{3}-[A-Z0-9]{3})$/';

    public function index(Request $request)
    {
        if ($request->ajax()) {
            $vehicles = Vehicle::query()->with(['brand', 'model', 'type', 'color', 'profileImage', 'images']);

            $table = DataTables::of($vehicles)
                ->addColumn('image', fn (Vehicle $vehicle) => '<img src="' . e($vehicle->profile_image_url) . '" '
                    . 'style="width:70px; height:50px; object-fit:cover; border-radius:4px">')
                ->addColumn('color_badge', fn (Vehicle $vehicle) => '<span class="d-inline-block align-middle border rounded me-1" '
                    . 'style="width:16px; height:16px; background:' . e($vehicle->color->code) . '"></span>' . e($vehicle->color->name))
                ->addColumn('status_badge', fn (Vehicle $vehicle) => '<span class="badge text-bg-' . $this->statusColor($vehicle->status) . '">'
                    . e($vehicle->status_label) . '</span>')
                ->addColumn('gallery', fn (Vehicle $vehicle) => '<button type="button" class="btn btn-sm btn-info btnImagenes" data-id="' . $vehicle->id . '" '
                    . 'title="Imágenes"><i class="bi bi-images"></i> ' . $vehicle->images->count() . '</button>')
                ->filterColumn('status_badge', function ($query, $keyword) {
                    $ids = collect(Vehicle::STATUSES)
                        ->filter(fn ($label) => stripos($label, $keyword) !== false)->keys();
                    $query->whereIn('status', $ids);
                })
                ->orderColumn('status_badge', 'status $1')
                // Ordenar por subconsulta: un JOIN pisaría la columna "name" del vehículo con la de la relación.
                ->orderColumn('brand.name', fn ($query, $dir) => $query->orderBy(
                    Brand::select('name')->whereColumn('brands.id', 'vehicles.brand_id'), $dir))
                ->orderColumn('model.name', fn ($query, $dir) => $query->orderBy(
                    BrandModel::select('name')->whereColumn('brandmodels.id', 'vehicles.model_id'), $dir))
                ->orderColumn('type.name', fn ($query, $dir) => $query->orderBy(
                    VehicleType::select('name')->whereColumn('vehicletypes.id', 'vehicles.type_id'), $dir))
                ->orderColumn('color_badge', fn ($query, $dir) => $query->orderBy(
                    VehicleColor::select('name')->whereColumn('vehiclecolors.id', 'vehicles.color_id'), $dir));

            return $this->withActionColumns($table, 'admin.vehicles', ['image', 'color_badge', 'status_badge', 'gallery'])->make(true);
        }

        return view('admin.vehicles.index');
    }

    public function create()
    {
        return view('admin.vehicles.create', $this->formData());
    }

    public function store(Request $request)
    {
        $this->normalize($request);

        Vehicle::create($request->validate($this->rules($request)));

        return $this->ok('Vehículo registrado');
    }

    public function edit(Vehicle $vehicle)
    {
        return view('admin.vehicles.edit', ['vehicle' => $vehicle] + $this->formData($vehicle));
    }

    public function update(Request $request, Vehicle $vehicle)
    {
        $this->normalize($request);

        $vehicle->update($request->validate($this->rules($request, $vehicle)));

        return $this->ok('Vehículo actualizado');
    }

    public function destroy(Vehicle $vehicle)
    {
        $paths = $vehicle->images()->pluck('image');

        $response = $this->destroyModel(
            $vehicle,
            'Vehículo eliminado',
            'No se puede eliminar el vehículo: tiene programaciones asociadas.'
        );

        if ($response->isSuccessful()) {
            Storage::disk('public')->delete($paths->all());
        }

        return $response;
    }

    private function normalize(Request $request): void
    {
        $request->merge([
            'plate' => strtoupper(trim((string) $request->input('plate'))),
            'code' => strtoupper(trim((string) $request->input('code'))),
        ]);
    }

    private function rules(Request $request, ?Vehicle $vehicle = null): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:30', Rule::unique('vehicles', 'code')->ignore($vehicle)],
            'plate' => ['required', 'regex:' . self::PLATE_REGEX, Rule::unique('vehicles', 'plate')->ignore($vehicle)],
            'year' => ['required', 'integer', 'min:1950', 'max:' . (now()->year + 1)],
            'occupant_capacity' => ['required', 'integer', 'min:1', 'max:100'],
            'load_capacity' => ['required', 'numeric', 'min:0', 'max:9999'],
            'description' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', Rule::in(array_keys(Vehicle::STATUSES))],
            'brand_id' => ['required', 'exists:brands,id'],
            // El modelo debe pertenecer a la marca elegida.
            'model_id' => ['required', Rule::exists('brandmodels', 'id')->where('brand_id', $request->input('brand_id'))],
            'type_id' => ['required', 'exists:vehicletypes,id'],
            'color_id' => ['required', 'exists:vehiclecolors,id'],
        ];
    }

    private function formData(?Vehicle $vehicle = null): array
    {
        return [
            'brands' => Brand::orderBy('name')->pluck('name', 'id'),
            'models' => $vehicle
                ? BrandModel::where('brand_id', $vehicle->brand_id)->orderBy('name')->pluck('name', 'id')
                : collect(),
            'types' => VehicleType::orderBy('name')->pluck('name', 'id'),
            'colors' => VehicleColor::orderBy('name')->pluck('name', 'id'),
            'statuses' => Vehicle::STATUSES,
        ];
    }

    private function statusColor(int $status): string
    {
        return match ($status) {
            Vehicle::STATUS_AVAILABLE => 'success',
            Vehicle::STATUS_MAINTENANCE => 'warning',
            default => 'secondary',
        };
    }
}
