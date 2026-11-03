<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\Profile;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Yajra\DataTables\DataTables;

/**
 * Perfiles de acceso («tipos de usuario»): conjuntos de permisos que se asignan de una vez. El de administrador lo
 * puede todo y no se modifica ni se elimina; los demás se editan con la misma matriz de permisos que los usuarios.
 */
class ProfileController extends Controller
{
    use RespondsToCrud;

    public function index(Request $request)
    {
        if ($request->ajax()) {
            $total = count(Permissions::all());

            $table = DataTables::of(Profile::query()->withCount(['users', 'permissions']))
                ->editColumn('name', fn (Profile $profile) => '<strong>' . e($profile->name) . '</strong>'
                    . ($profile->is_admin ? ' <span class="pill pill-admin ms-1">Acceso total</span>' : ''))
                ->editColumn('description', fn (Profile $profile) => e($profile->description ?? '—'))
                ->addColumn('permissions_total', fn (Profile $profile) => $profile->is_admin
                    ? '<span class="access-full"><i class="bi bi-infinity me-1"></i>Todos</span>'
                    : '<div class="access-meter"><span style="width:' . round($profile->permissions_count / max($total, 1) * 100) . '%"></span></div>'
                        . '<small class="access-text">' . $profile->permissions_count . ' de ' . $total . ' permisos</small>')
                ->orderColumn('permissions_total', 'permissions_count $1');

            return $this->withActionColumns(
                $table, 'admin.profiles', ['name', 'permissions_total'], null,
                fn (Profile $profile) => ! $profile->is_admin,
                canEdit: fn (Profile $profile) => ! $profile->is_admin,
                deleteLockTitle: 'El perfil de administrador no se puede eliminar',
            )->make(true);
        }

        return view('admin.profiles.index');
    }

    public function create(Request $request)
    {
        return view('admin.profiles.form', $this->formData($request, new Profile(), []));
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());

        $profile = Profile::create(['name' => trim($data['name']), 'description' => $data['description'] ?? null]);
        $profile->syncPermissions($this->grantable($request, $data['permissions'] ?? [], []));

        return $this->saved('Perfil «' . $profile->name . '» creado');
    }

    public function edit(Request $request, Profile $profile)
    {
        return view('admin.profiles.form', $this->formData($request, $profile, $profile->permissionKeys()));
    }

    public function update(Request $request, Profile $profile)
    {
        if ($profile->is_admin) {
            return $this->conflict('El perfil de administrador tiene acceso total y no se modifica.');
        }

        $data = $request->validate($this->rules($profile));

        $profile->update(['name' => trim($data['name']), 'description' => $data['description'] ?? null]);
        $profile->syncPermissions($this->grantable($request, $data['permissions'] ?? [], $profile->permissionKeys()));

        return $this->saved('Perfil «' . $profile->name . '» actualizado');
    }

    public function destroy(Profile $profile)
    {
        if ($profile->is_admin) {
            return $this->conflict('El perfil de administrador no se puede eliminar.');
        }

        $users = $profile->users()->count();

        if ($users > 0) {
            return $this->conflict('No se puede eliminar el perfil «' . $profile->name . '»: lo tienen ' . $users
                . ($users === 1 ? ' usuario' : ' usuarios') . '. Cámbieles el perfil primero.');
        }

        return $this->destroyModel($profile, 'Perfil eliminado', 'No se puede eliminar el perfil: está en uso.');
    }

    private function formData(Request $request, Profile $profile, array $checked): array
    {
        $actor = $request->user();

        return [
            'profile' => $profile,
            'checked' => $checked,
            'allowed' => $actor->isAdministrator() ? null : $actor->permissionKeys(),
            'readOnly' => $profile->is_admin,
        ];
    }

    /**
     * Quien no es administrador solo concede lo que tiene; lo que el perfil ya incluía fuera de su alcance se conserva.
     *
     * @param  array<int, string>  $requested
     * @param  array<int, string>  $current
     * @return array<int, string>
     */
    private function grantable(Request $request, array $requested, array $current): array
    {
        $requested = Permissions::known($requested);
        $actor = $request->user();

        if ($actor->isAdministrator()) {
            return $requested;
        }

        $reach = $actor->permissionKeys();

        return array_values(array_unique(array_merge(array_intersect($requested, $reach), array_diff($current, $reach))));
    }

    private function saved(string $message)
    {
        session()->flash('status', $message);

        return response()->json(['message' => $message, 'redirect' => route('admin.profiles.index')]);
    }

    private function rules(?Profile $profile = null): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('profiles', 'name')->ignore($profile)],
            'description' => ['nullable', 'string', 'max:1000'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string'],
        ];
    }
}
