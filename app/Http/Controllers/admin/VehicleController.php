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
                    . 'class="vehicle-thumb" alt="' . e($vehicle->name) . '">')
                ->editColumn('code', fn (Vehicle $vehicle) => '<code class="code-chip">' . e($vehicle->code) . '</code>')
                ->editColumn('plate', fn (Vehicle $vehicle) => '<code class="code-chip">' . e($vehicle->plate) . '</code>')
                ->editColumn('load_capacity', fn (Vehicle $vehicle) => rtrim(rtrim(number_format($vehicle->load_capacity, 2, '.', ''), '0'), '.'))
                ->addColumn('color_badge', fn (Vehicle $vehicle) => '<span class="color-swatch" '
                    . 'style="background:' . e($vehicle->color->code) . '" title="' . e($vehicle->color->name) . '"></span>')
                ->addColumn('status_badge', fn (Vehicle $vehicle) => '<span class="status status-' . $this->statusColor($vehicle->status) . '">'
                    . e($vehicle->status_label) . '</span>')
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

            return $this->withActionColumns(
                $table,
                'admin.vehicles',
                ['image', 'code', 'plate', 'color_badge', 'status_badge'],
                fn (Vehicle $vehicle) => $this->mayOpen('admin.vehicles.images.index')
                    ? '<button type="button" class="btn-icon btn-icon-images btnImagenes" data-id="' . $vehicle->id . '" '
                        . 'title="Imágenes (' . $vehicle->images->count() . ')"><i class="bi bi-images"></i></button>'
                    : ''
            )->make(true);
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
            // Capacidad de carga y de compactación en toneladas (Tn); combustible en litros (L).
            'load_capacity' => ['required', 'numeric', 'min:0', 'max:999999'],
            'fuel_capacity' => ['required', 'numeric', 'min:0', 'max:999999'],
            'compaction_capacity' => ['required', 'numeric', 'min:0', 'max:999999'],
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
            // Solo marcas con modelos: el modelo es obligatorio, así que una marca sin modelos no permitiría guardar.
            'brands' => Brand::has('models')->orderBy('name')->pluck('name', 'id'),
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
            Vehicle::STATUS_AVAILABLE => 'on',
            Vehicle::STATUS_MAINTENANCE => 'warn',
            default => 'bad',
        };
    }
}
