<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\UserType;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Yajra\DataTables\DataTables;

/** Tipos de personal. "Conductor" y "Ayudante" son predefinidas y no se eliminan. */
class UserTypeController extends Controller
{
    use RespondsToCrud;

    public function index(Request $request)
    {
        if ($request->ajax()) {
            $table = DataTables::of(UserType::query()->withCount('users'));

            // Conductor y Ayudante son predefinidos (lo pide la guía del proyecto) y no se pueden eliminar:
            // en lugar del botón de eliminar se muestra un candado.
            return $this->withActionColumns(
                $table, 'admin.usertypes', [], null, fn (UserType $type) => ! $type->protected
            )->make(true);
        }

        return view('admin.usertypes.index');
    }

    public function create()
    {
        return view('admin.usertypes.create');
    }

    public function store(Request $request)
    {
        UserType::create($request->validate($this->rules()));

        return $this->ok('Tipo de personal registrado');
    }

    public function edit(UserType $usertype)
    {
        return view('admin.usertypes.edit', compact('usertype'));
    }

    public function update(Request $request, UserType $usertype)
    {
        $data = $request->validate($this->rules($usertype));

        // El sistema identifica a los tipos predefinidos por su nombre: no se renombran.
        if ($usertype->protected) {
            unset($data['name']);
        }

        $usertype->update($data);

        return $this->ok('Tipo de personal actualizado');
    }

    public function destroy(UserType $usertype)
    {
        if ($usertype->protected) {
            return $this->conflict('El tipo "' . $usertype->name . '" es predefinido y no se puede eliminar.');
        }

        return $this->destroyModel(
            $usertype,
            'Tipo de personal eliminado',
            'No se puede eliminar el tipo de personal: hay personal asignado a él.'
        );
    }

    private function rules(?UserType $type = null): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('usertypes', 'name')->ignore($type)],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
