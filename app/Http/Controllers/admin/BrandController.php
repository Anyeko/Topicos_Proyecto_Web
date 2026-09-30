<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Yajra\DataTables\DataTables;

class BrandController extends Controller
{
    use RespondsToCrud;

    public function index(Request $request)
    {
        if ($request->ajax()) {
            $table = DataTables::of(Brand::query())
                ->addColumn('logo', fn (Brand $brand) => '<img src="' . e($brand->logo_url) . '" style="width:60px; height:50px; object-fit:contain">')
                ->editColumn('created_at', fn (Brand $brand) => $brand->created_at?->format('d/m/Y H:i'))
                ->editColumn('updated_at', fn (Brand $brand) => $brand->updated_at?->format('d/m/Y H:i'));

            return $this->withActionColumns($table, 'admin.brands', ['logo'])->make(true);
        }

        return view('admin.brands.index');
    }

    public function create()
    {
        return view('admin.brands.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());

        if ($request->hasFile('logo')) {
            $data['logo'] = $request->file('logo')->store('brand_logo', 'public');
        }

        Brand::create($data);

        return $this->ok('Marca registrada');
    }

    public function edit(Brand $brand)
    {
        return view('admin.brands.edit', compact('brand'));
    }

    public function update(Request $request, Brand $brand)
    {
        $data = $request->validate($this->rules($brand));

        if ($request->hasFile('logo')) {
            $this->deleteLogo($brand);
            $data['logo'] = $request->file('logo')->store('brand_logo', 'public');
        } else {
            unset($data['logo']);
        }

        $brand->update($data);

        return $this->ok('Marca actualizada');
    }

    public function destroy(Brand $brand)
    {
        $response = $this->destroyModel(
            $brand,
            'Marca eliminada',
            'No se puede eliminar la marca: tiene modelos o vehículos asociados.'
        );

        if ($response->isSuccessful()) {
            $this->deleteLogo($brand);
        }

        return $response;
    }

    /** Modelos de una marca (para el select dependiente del formulario de vehículos). */
    public function models(Brand $brand)
    {
        return response()->json($brand->models()->orderBy('name')->get(['id', 'name']));
    }

    private function rules(?Brand $brand = null): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('brands', 'name')->ignore($brand)],
            'description' => ['nullable', 'string', 'max:1000'],
            'logo' => ['nullable', 'image', 'max:2048'],
        ];
    }

    private function deleteLogo(Brand $brand): void
    {
        if ($brand->logo) {
            Storage::disk('public')->delete($brand->logo);
        }
    }
}
