<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserType;
use App\Support\ProgrammingPlanner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Yajra\DataTables\DataTables;

/**
 * Personal operativo (conductores, ayudantes, ...). Es el modelo User con un tipo de
 * personal asignado; los usuarios sin tipo son cuentas de sistema.
 */
class PersonnelController extends Controller
{
    use RespondsToCrud;

    public function index(Request $request)
    {
        if ($request->ajax()) {
            $personnel = User::query()->with('usertype')->personnel();

            $table = DataTables::of($personnel)
                ->addColumn('photo', fn (User $user) => '<img src="' . e($user->photo_url) . '" '
                    . 'class="avatar-thumb" alt="' . e($user->full_name) . '">')
                ->editColumn('license', fn (User $user) => $user->license ?? '—')
                ->editColumn('status', fn (User $user) => $user->status
                    ? '<span class="status status-on">Activo</span>'
                    : '<span class="status status-bad">Inactivo</span>')
                // Subconsulta en lugar de JOIN: el JOIN pisaría la columna "name" del usuario con la del tipo de personal.
                ->orderColumn('usertype.name', fn ($query, $dir) => $query->orderBy(
                    UserType::select('name')->whereColumn('usertypes.id', 'users.usertype_id'), $dir));

            return $this->withActionColumns($table, 'admin.personnel', ['photo', 'status'])->make(true);
        }

        return view('admin.personnel.index');
    }

    /**
     * Busca personal activo por DNI, nombres o apellidos (selectores de contratos, asistencias, grupos y programaciones). Con
     * type=driver o type=assistant solo trae conductores o ayudantes. Con un rango de fechas (from, to) y los días de la semana en que se
     * trabaja (days[]) solo trae a quien está LIBRE en todas esas fechas (contrato vigente, sin vacaciones y sin otra programación): así en
     * la programación masiva solo se ofrece a quien sí se puede colocar. exclude[] deja fuera a quienes ya están elegidos en ese grupo.
     */
    public function search(Request $request): JsonResponse
    {
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'days' => ['nullable', 'array'],
            'days.*' => ['integer', 'between:1,7'],
            'include_holidays' => ['nullable', 'array'],
            'include_holidays.*' => ['date_format:Y-m-d'],
            'exclude' => ['nullable', 'array'],
            'exclude.*' => ['integer'],
        ]);

        $role = match ($request->input('type')) {
            'driver' => UserType::DRIVER,
            'assistant' => UserType::ASSISTANT,
            default => null,
        };

        $dates = $request->filled('from') && $request->filled('to')
            ? ProgrammingPlanner::dates(
                $request->input('from'), $request->input('to'),
                array_map('intval', (array) $request->input('days')), array_map('strval', (array) $request->input('include_holidays')),
            )[0]
            : [];

        $people = User::query()->with('usertype')->personnel()->active()
            ->when($role, fn ($query) => $query->whereHas('usertype', fn ($type) => $type->where('name', $role)))
            ->when($request->filled('exclude'), fn ($query) => $query->whereNotIn('id', array_map('intval', (array) $request->input('exclude'))))
            ->search((string) $request->input('q'))
            ->orderBy('lastname')->orderBy('name')
            ->limit($dates === [] ? 15 : 200)->get();

        if ($dates !== []) {
            $free = (new ProgrammingPlanner)->freeIds($people->pluck('id')->all(), $dates);
            $people = $people->whereIn('id', $free)->take(15)->values();
        }

        return response()->json($people->map(fn (User $user) => [
            'id' => $user->id,
            'name' => $user->full_name,
            'dni' => $user->dni,
            'type' => $user->usertype?->name,
            'photo' => $user->photo_url,
        ]));
    }

    /** Validación en vivo de la fecha de nacimiento (mayoría de edad) mientras se escribe. */
    public function check(Request $request, ?User $personnel = null): JsonResponse
    {
        $request->validate(['birthdate' => $this->rules($request, $personnel)['birthdate']]);

        return response()->json(['message' => 'Fecha válida']);
    }

    public function create()
    {
        return view('admin.personnel.create', ['usertypes' => $this->usertypes()]);
    }

    public function store(Request $request)
    {
        $this->normalize($request);

        $data = $request->validate($this->rules($request), [], $this->attributes());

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

        $data = $request->validate($this->rules($request, $personnel), [], $this->attributes());

        if ($request->hasFile('photo')) {
            $this->deletePhoto($personnel);
            $data['profile_photo_path'] = $request->file('photo')->store('profile-photos', 'public');
        }
        unset($data['photo']);

        // La contraseña solo se cambia si se escribe una nueva.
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
            'No se puede eliminar al personal: tiene contratos, asistencias o programaciones asociadas. '
                . 'Puede marcarlo como inactivo.'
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
            'name' => trim((string) $request->input('name')),
            'lastname' => trim((string) $request->input('lastname')),
            'license' => strtoupper(trim((string) $request->input('license'))) ?: null,
            'email' => strtolower(trim((string) $request->input('email'))),
            'phone' => trim((string) $request->input('phone')) ?: null,
        ]);
    }

    private function attributes(): array
    {
        return ['name' => 'nombres'];
    }

    private function rules(Request $request, ?User $personnel = null): array
    {
        $isDriver = UserType::whereKey($request->input('usertype_id'))->value('name') === UserType::DRIVER;

        return [
            'name' => ['required', 'string', 'max:255'],
            'lastname' => ['required', 'string', 'max:255'],
            'dni' => ['required', 'digits:8', Rule::unique('users', 'dni')->ignore($personnel)],
            'birthdate' => ['required', 'date', 'before_or_equal:' . now()->subYears(18)->toDateString()],
            // Licencia de conducir peruana: una letra y 8 dígitos (p. ej. Q12345678). Obligatoria para conductores.
            'license' => [
                Rule::requiredIf($isDriver), 'nullable', 'regex:/^[A-Z][0-9]{8}$/',
                Rule::unique('users', 'license')->ignore($personnel),
            ],
            'phone' => ['nullable', 'digits_between:7,9'],
            'address' => ['required', 'string', 'min:10', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($personnel)],
            'password' => [$personnel ? 'nullable' : 'required', 'string', 'min:6'],
            'usertype_id' => ['required', 'exists:usertypes,id'],
            'status' => ['required', 'boolean'],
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
