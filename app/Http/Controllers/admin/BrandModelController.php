<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\BrandModel;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Yajra\DataTables\DataTables;

class BrandModelController extends Controller
{
    use RespondsToCrud;

    public function index(Request $request)
    {
        if ($request->ajax()) {
            $table = DataTables::of(BrandModel::query()->with('brand'))
                ->editColumn('created_at', fn (BrandModel $model) => $model->created_at?->format('d/m/Y H:i'))
                // Subconsulta en lugar de JOIN: el JOIN pisaría la columna "name" del modelo con la de la marca.
                ->orderColumn('brand.name', fn ($query, $dir) => $query->orderBy(
                    Brand::select('name')->whereColumn('brands.id', 'brandmodels.brand_id'), $dir));

            return $this->withActionColumns($table, 'admin.brandmodels')->make(true);
        }

        return view('admin.brandmodels.index');
    }

    public function create()
    {
        return view('admin.brandmodels.create', ['brands' => $this->brands()]);
    }

    public function store(Request $request)
    {
        BrandModel::create($request->validate($this->rules($request)));

        return $this->ok('Modelo registrado');
    }

    public function edit(BrandModel $brandmodel)
    {
        return view('admin.brandmodels.edit', ['brandmodel' => $brandmodel, 'brands' => $this->brands()]);
    }

    public function update(Request $request, BrandModel $brandmodel)
    {
        $brandmodel->update($request->validate($this->rules($request, $brandmodel)));

        return $this->ok('Modelo actualizado');
    }

    public function destroy(BrandModel $brandmodel)
    {
        return $this->destroyModel(
            $brandmodel,
            'Modelo eliminado',
            'No se puede eliminar el modelo: hay vehículos que lo usan.'
        );
    }

    private function brands()
    {
        return Brand::orderBy('name')->pluck('name', 'id');
    }

    private function rules(Request $request, ?BrandModel $brandmodel = null): array
    {
        return [
            'brand_id' => ['required', 'exists:brands,id'],
            // El nombre solo debe ser único dentro de la misma marca.
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('brandmodels', 'name')->where('brand_id', $request->input('brand_id'))->ignore($brandmodel),
            ],
            'code' => ['nullable', 'string', 'max:30'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
