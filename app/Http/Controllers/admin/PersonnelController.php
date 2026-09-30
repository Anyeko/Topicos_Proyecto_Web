<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Yajra\DataTables\DataTables;

/**
 * Personal operativo (conductores, ayudantes, ...). Es el modelo User con una
 * función asignada; los usuarios sin función son cuentas de sistema.
 */
class PersonnelController extends Controller
{
    use RespondsToCrud;

    public function index(Request $request)
    {
        if ($request->ajax()) {
            $personnel = User::query()->with('usertype')->whereNotNull('usertype_id');

            $table = DataTables::of($personnel)
                ->addColumn('photo', fn (User $user) => '<img src="' . e($user->photo_url) . '" '
                    . 'style="width:48px; height:48px; object-fit:cover; border-radius:50%">')
                ->editColumn('birthdate', fn (User $user) => $user->birthdate?->format('d/m/Y'))
                ->editColumn('license', fn (User $user) => $user->license ?? '—')
                // Subconsulta en lugar de JOIN: el JOIN pisaría la columna "name" del usuario con la de la función.
                ->orderColumn('usertype.name', fn ($query, $dir) => $query->orderBy(
                    UserType::select('name')->whereColumn('usertypes.id', 'users.usertype_id'), $dir));

            return $this->withActionColumns($table, 'admin.personnel', ['photo'])->make(true);
        }

        return view('admin.personnel.index');
    }

    public function create()
    {
        return view('admin.personnel.create', ['usertypes' => $this->usertypes()]);
    }

    public function store(Request $request)
    {
        $this->normalize($request);

        $data = $request->validate($this->rules($request));

        if ($request->hasFile('photo')) {
            $data['profile_photo_path'] = $request->file('photo')->store('profile-photos', 'public');
        }
        unset($data['photo']);

        User::create($data);

        return $this->ok('Personal registrado');
    }

    public function edit(User $personnel)
    {
        return view('admin.personnel.edit', ['personnel' => $personnel, 'usertypes' => $this->usertypes()]);
    }

    public function update(Request $request, User $personnel)
    {
        $this->normalize($request);

        $data = $request->validate($this->rules($request, $personnel));

        if ($request->hasFile('photo')) {
            $this->deletePhoto($personnel);
            $data['profile_photo_path'] = $request->file('photo')->store('profile-photos', 'public');
        }
        unset($data['photo']);

        // La clave solo se cambia si se escribe una nueva.
        if (empty($data['password'])) {
            unset($data['password']);
        }

        $personnel->update($data);

        return $this->ok('Personal actualizado');
    }

    public function destroy(User $personnel)
    {
        if ($personnel->is(auth()->user())) {
            return $this->conflict('No puede eliminar su propio usuario.');
        }

        $response = $this->destroyModel(
            $personnel,
            'Personal eliminado',
            'No se puede eliminar al personal: tiene contratos, asistencias o programaciones asociadas.'
        );

        if ($response->isSuccessful()) {
            $this->deletePhoto($personnel);
        }

        return $response;
    }

    private function usertypes()
    {
        return UserType::orderBy('name')->pluck('name', 'id');
    }

    private function normalize(Request $request): void
    {
        $request->merge([
            'license' => strtoupper(trim((string) $request->input('license'))) ?: null,
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);
    }

    private function rules(Request $request, ?User $personnel = null): array
    {
        $isDriver = UserType::whereKey($request->input('usertype_id'))->value('name') === UserType::DRIVER;

        return [
            'name' => ['required', 'string', 'max:255'],
            'dni' => ['required', 'digits:8', Rule::unique('users', 'dni')->ignore($personnel)],
            'birthdate' => ['required', 'date', 'before_or_equal:' . now()->subYears(18)->toDateString()],
            // Licencia de conducir peruana: una letra y 8 dígitos (p. ej. Q12345678). Obligatoria para conductores.
            'license' => [
                Rule::requiredIf($isDriver), 'nullable', 'regex:/^[A-Z][0-9]{8}$/',
                Rule::unique('users', 'license')->ignore($personnel),
            ],
            'address' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($personnel)],
            'password' => [$personnel ? 'nullable' : 'required', 'string', 'min:6'],
            'usertype_id' => ['required', 'exists:usertypes,id'],
            'photo' => ['nullable', 'image', 'max:2048'],
        ];
    }

    private function deletePhoto(User $user): void
    {
        if ($user->profile_photo_path) {
            Storage::disk('public')->delete($user->profile_photo_path);
        }
    }
}
