<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\VehicleColor;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Yajra\DataTables\DataTables;

class VehicleColorController extends Controller
{
    use RespondsToCrud;

    public function index(Request $request)
    {
        if ($request->ajax()) {
            $table = DataTables::of(VehicleColor::query())
                ->addColumn('swatch', fn (VehicleColor $color) => '<span class="color-swatch" '
                    . 'style="background:' . e($color->code) . '" title="' . e($color->code) . '"></span>')
                ->editColumn('code', fn (VehicleColor $color) => '<code class="code-chip">' . e($color->code) . '</code>');

            return $this->withActionColumns($table, 'admin.vehiclecolors', ['swatch', 'code'])->make(true);
        }

        return view('admin.vehiclecolors.index');
    }

    public function create()
    {
        return view('admin.vehiclecolors.create');
    }

    public function store(Request $request)
    {
        VehicleColor::create($this->validated($request));

        return $this->ok('Color registrado');
    }

    public function edit(VehicleColor $vehiclecolor)
    {
        return view('admin.vehiclecolors.edit', compact('vehiclecolor'));
    }

    public function update(Request $request, VehicleColor $vehiclecolor)
    {
        $vehiclecolor->update($this->validated($request, $vehiclecolor));

        return $this->ok('Color actualizado');
    }

    public function destroy(VehicleColor $vehiclecolor)
    {
        return $this->destroyModel(
            $vehiclecolor,
            'Color eliminado',
            'No se puede eliminar el color: hay vehículos que lo usan.'
        );
    }

    private function validated(Request $request, ?VehicleColor $color = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('vehiclecolors', 'name')->ignore($color)],
            'code' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $data['code'] = strtoupper($data['code']);

        return $data;
    }
}
