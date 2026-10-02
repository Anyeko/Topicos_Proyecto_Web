<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\UserType;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Yajra\DataTables\DataTables;

/** Funciones del personal. "Conductor" y "Ayudante" son predefinidas y no se eliminan. */
class UserTypeController extends Controller
{
    use RespondsToCrud;

    public function index(Request $request)
    {
        if ($request->ajax()) {
            $table = DataTables::of(UserType::query()->withCount('users'))
                ->addColumn('kind', fn (UserType $type) => $type->protected
                    ? '<span class="pill pill-muted"><i class="bi bi-lock me-1"></i>Predefinida</span>'
                    : '<span class="pill">Personalizada</span>')
                ->orderColumn('kind', 'protected $1');

            // Las funciones predefinidas no se pueden eliminar: se muestra el botón bloqueado.
            return $this->withActionColumns(
                $table, 'admin.usertypes', ['kind'], null, fn (UserType $type) => ! $type->protected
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

        return $this->ok('Función registrada');
    }

    public function edit(UserType $usertype)
    {
        return view('admin.usertypes.edit', compact('usertype'));
    }

    public function update(Request $request, UserType $usertype)
    {
        $data = $request->validate($this->rules($usertype));

        // El sistema identifica a las funciones predefinidas por su nombre: no se renombran.
        if ($usertype->protected) {
            unset($data['name']);
        }

        $usertype->update($data);

        return $this->ok('Función actualizada');
    }

    public function destroy(UserType $usertype)
    {
        if ($usertype->protected) {
            return $this->conflict('La función "' . $usertype->name . '" es predefinida y no se puede eliminar.');
        }

        return $this->destroyModel(
            $usertype,
            'Función eliminada',
            'No se puede eliminar la función: hay personal asignado a ella.'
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
