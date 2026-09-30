<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\VehicleType;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Yajra\DataTables\DataTables;

class VehicleTypeController extends Controller
{
    use RespondsToCrud;

    public function index(Request $request)
    {
        if ($request->ajax()) {
            $table = DataTables::of(VehicleType::query())
                ->editColumn('created_at', fn (VehicleType $type) => $type->created_at?->format('d/m/Y H:i'));

            return $this->withActionColumns($table, 'admin.vehicletypes')->make(true);
        }

        return view('admin.vehicletypes.index');
    }

    public function create()
    {
        return view('admin.vehicletypes.create');
    }

    public function store(Request $request)
    {
        VehicleType::create($request->validate($this->rules()));

        return $this->ok('Tipo registrado');
    }

    public function edit(VehicleType $vehicletype)
    {
        return view('admin.vehicletypes.edit', compact('vehicletype'));
    }

    public function update(Request $request, VehicleType $vehicletype)
    {
        $vehicletype->update($request->validate($this->rules($vehicletype)));

        return $this->ok('Tipo actualizado');
    }

    public function destroy(VehicleType $vehicletype)
    {
        return $this->destroyModel(
            $vehicletype,
            'Tipo eliminado',
            'No se puede eliminar el tipo: hay vehículos que lo usan.'
        );
    }

    private function rules(?VehicleType $type = null): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('vehicletypes', 'name')->ignore($type)],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
