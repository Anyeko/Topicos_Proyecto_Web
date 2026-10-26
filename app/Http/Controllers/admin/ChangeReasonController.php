<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\ChangeReason;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Yajra\DataTables\DataTables;

/**
 * Motivos de cambio: la lista de razones predefinidas que se ofrece al reprogramar un día (imprevistos, inasistencia, obras…).
 * Los define el usuario; las programaciones guardan el nombre del motivo tal como era al momento del cambio, así que editar o
 * eliminar un motivo no altera el historial.
 */
class ChangeReasonController extends Controller
{
    use RespondsToCrud;

    public function index(Request $request)
    {
        if ($request->ajax()) {
            $table = DataTables::of(ChangeReason::query())
                ->editColumn('description', fn (ChangeReason $reason) => $reason->description ?? '—')
                ->editColumn('status', fn (ChangeReason $reason) => $reason->status
                    ? '<span class="status status-on">Activo</span>'
                    : '<span class="status status-bad">Inactivo</span>');

            return $this->withActionColumns($table, 'admin.changereasons', ['status'])->make(true);
        }

        return view('admin.changereasons.index');
    }

    /** Validación en vivo: avisa si el nombre ya existe mientras se escribe. */
    public function check(Request $request, ?ChangeReason $changereason = null): JsonResponse
    {
        $this->validator($request, $changereason, strict: false)->validate();

        return response()->json(['message' => 'Datos válidos']);
    }

    public function create()
    {
        return view('admin.changereasons.create');
    }

    public function store(Request $request)
    {
        ChangeReason::create($this->validator($request, null, strict: true)->validate());

        return $this->ok('Motivo registrado');
    }

    public function edit(ChangeReason $changereason)
    {
        return view('admin.changereasons.edit', ['reason' => $changereason]);
    }

    public function update(Request $request, ChangeReason $changereason)
    {
        $changereason->update($this->validator($request, $changereason, strict: true)->validate());

        return $this->ok('Motivo actualizado');
    }

    public function destroy(ChangeReason $changereason)
    {
        $changereason->delete();

        return $this->ok('Motivo eliminado');
    }

    /** Validador compartido por guardar (estricto) y por la validación en vivo (solo lo ya escrito). */
    private function validator(Request $request, ?ChangeReason $reason, bool $strict): Validator
    {
        $presence = $strict ? 'required' : 'nullable';

        $request->merge(['name' => trim((string) $request->input('name'))]);

        return ValidatorFacade::make($request->all(), [
            'name' => [$presence, 'string', 'max:100', Rule::unique('changereasons', 'name')->ignore($reason)],
            'description' => ['nullable', 'string', 'max:255'],
            'status' => [$presence, 'boolean'],
        ], [
            'name.required' => 'Escriba el nombre del motivo.',
            'name.unique' => 'Ya existe un motivo con ese nombre.',
        ], ['name' => 'nombre', 'description' => 'descripción', 'status' => 'estado']);
    }
}
