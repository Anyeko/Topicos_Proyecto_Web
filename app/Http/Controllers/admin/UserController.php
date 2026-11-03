<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\Profile;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\DataTables;

/**
 * Usuarios del sistema: las cuentas que entran al panel (el modelo User sin tipo de personal) y sus permisos.
 * Cada usuario tiene un perfil (su «tipo de usuario») que le da permisos por defecto, y se le pueden ajustar.
 */
class UserController extends Controller
{
    use RespondsToCrud;

    public function index(Request $request)
    {
        if ($request->ajax()) {
            $total = count(Permissions::all());

            $table = DataTables::of(User::query()->accounts()->with(['profile.permissions', 'permissionOverrides']))
                ->addColumn('person', fn (User $user) => '<div class="person-cell">'
                    . '<img src="' . e($user->photo_url) . '" class="avatar-thumb" alt="">'
                    . '<span class="person-lines"><strong>' . e($user->full_name) . '</strong>'
                    . '<small>' . e($user->email) . '</small></span></div>')
                ->addColumn('profile_name', function (User $user) {
                    return match (true) {
                        $user->isAdministrator() => '<span class="pill pill-admin"><i class="bi bi-shield-check me-1"></i>' . e($user->profile->name) . '</span>',
                        $user->profile !== null => '<span class="pill">' . e($user->profile->name) . '</span>',
                        default => '<span class="pill pill-muted">Sin perfil</span>',
                    };
                })
                ->addColumn('access', function (User $user) use ($total) {
                    if ($user->isAdministrator()) {
                        return '<span class="access-full"><i class="bi bi-infinity me-1"></i>Acceso total</span>';
                    }

                    $count = count($user->permissionKeys());
                    $custom = $user->permissionOverrides->count();

                    return '<div class="access-meter" title="' . $count . ' de ' . $total . ' permisos"><span style="width:' . round($count / max($total, 1) * 100) . '%"></span></div>'
                        . '<small class="access-text">' . ($count === 0 ? 'Sin permisos' : $count . ' de ' . $total . ' permisos')
                        . ($custom ? ' · <span title="Ajustes individuales sobre el perfil">' . $custom . ' ajuste' . ($custom === 1 ? '' : 's') . '</span>' : '')
                        . '</small>';
                })
                ->editColumn('phone', fn (User $user) => $user->phone ?? '—')
                ->editColumn('dni', fn (User $user) => $user->dni ?? '—')
                ->editColumn('status', fn (User $user) => $user->status
                    ? '<span class="status status-on">Activo</span>'
                    : '<span class="status status-bad">Inactivo</span>')
                ->orderColumn('person', 'users.name $1')
                ->orderColumn('profile_name', fn ($query, $dir) => $query->orderBy(
                    Profile::select('name')->whereColumn('profiles.id', 'users.profile_id'), $dir))
                ->filterColumn('person', fn ($query, $keyword) => $query->where(fn ($q) => $q
                    ->where('name', 'like', "%{$keyword}%")->orWhere('lastname', 'like', "%{$keyword}%")
                    ->orWhere('email', 'like', "%{$keyword}%")))
                ->filterColumn('profile_name', fn ($query, $keyword) => $query->whereHas(
                    'profile', fn ($q) => $q->where('name', 'like', "%{$keyword}%")));

            $actor = $request->user();

            return $this->withActionColumns(
                $table, 'admin.users', ['person', 'profile_name', 'access', 'status'],
                fn (User $user) => $this->permissionsButton($actor, $user),
                fn (User $user) => $this->lockedReason($actor, $user, deleting: true) === null,
                canEdit: fn (User $user) => $this->lockedReason($actor, $user) === null,
                deleteLockTitle: 'No se puede eliminar: es su propia cuenta, o el único administrador activo',
            )->make(true);
        }

        $accounts = User::query()->accounts();

        return view('admin.users.index', [
            'stats' => [
                'total' => (clone $accounts)->count(),
                'active' => (clone $accounts)->active()->count(),
                'admins' => (clone $accounts)->whereHas('profile', fn ($q) => $q->where('is_admin', true))->count(),
                'without' => (clone $accounts)->whereNull('profile_id')->count(),
            ],
        ]);
    }

    /** Validación en vivo de la fecha de nacimiento (mayoría de edad). */
    public function check(Request $request, ?User $user = null): JsonResponse
    {
        $request->validate(['birthdate' => $this->rules($request, $user)['birthdate']]);

        return response()->json(['message' => 'Fecha válida']);
    }

    public function create(Request $request)
    {
        return view('admin.users.create', ['profiles' => $this->assignableProfiles($request->user())]);
    }

    public function store(Request $request)
    {
        $this->normalize($request);

        $data = $request->validate($this->rules($request), [], $this->attributes());
        $this->assertProfileAssignable($request->user(), (int) $data['profile_id']);

        if ($request->hasFile('photo')) {
            $data['profile_photo_path'] = $request->file('photo')->store('profile-photos', 'public');
        }
        unset($data['photo']);

        User::create($data);

        return $this->ok('Usuario registrado');
    }

    public function edit(Request $request, User $user)
    {
        $this->account($user);

        return view('admin.users.edit', [
            'user' => $user,
            'profiles' => $this->assignableProfiles($request->user(), $user),
            'self' => $user->is($request->user()),
        ]);
    }

    public function update(Request $request, User $user)
    {
        $this->account($user);
        $actor = $request->user();

        if ($reason = $this->lockedReason($actor, $user)) {
            return $this->conflict($reason);
        }

        $this->normalize($request);

        // Sobre sí mismo no se cambia el perfil ni el estado: así nadie se quita el acceso por descuido.
        if ($user->is($actor)) {
            $request->merge(['profile_id' => $user->profile_id, 'status' => (int) $user->status]);
        }

        $data = $request->validate($this->rules($request, $user), [], $this->attributes());

        $profileChanged = (int) $data['profile_id'] !== (int) $user->profile_id;

        if ($profileChanged) {
            $this->assertProfileAssignable($actor, (int) $data['profile_id']);
        }

        $stillAdmin = Profile::whereKey($data['profile_id'])->where('is_admin', true)->exists();

        if ($user->isAdministrator() && (! $stillAdmin || ! $data['status']) && $this->isLastAdministrator($user)) {
            return $this->conflict('Debe quedar al menos un administrador activo: esta es la única cuenta que lo es.');
        }

        if ($request->hasFile('photo')) {
            $this->deletePhoto($user);
            $data['profile_photo_path'] = $request->file('photo')->store('profile-photos', 'public');
        }
        unset($data['photo']);

        // La contraseña solo se cambia si se escribe una nueva.
        if (empty($data['password'])) {
            unset($data['password']);
        }

        DB::transaction(function () use ($user, $data, $profileChanged) {
            $user->update($data);

            // Los ajustes individuales se hicieron sobre el perfil anterior: con otro perfil ya no tienen sentido.
            if ($profileChanged) {
                $user->permissionOverrides()->delete();
            }
        });

        return $this->ok('Usuario actualizado');
    }

    public function destroy(Request $request, User $user)
    {
        $this->account($user);

        if ($reason = $this->lockedReason($request->user(), $user, deleting: true)) {
            return $this->conflict($reason);
        }

        $response = $this->destroyModel(
            $user,
            'Usuario eliminado',
            'No se puede eliminar al usuario: tiene registros asociados. Puede marcarlo como inactivo.'
        );

        if ($response->isSuccessful()) {
            $this->deletePhoto($user);
        }

        return $response;
    }

    /** Pantalla de permisos del usuario: la matriz con lo que hereda de su perfil y lo que se le ajustó. */
    public function permissions(Request $request, User $user)
    {
        $this->account($user);
        $actor = $request->user();

        $profiles = $this->assignableProfiles($actor, $user);

        return view('admin.users.permissions', [
            'user' => $user,
            'profiles' => $profiles,
            'profileMap' => $profiles->mapWithKeys(fn (Profile $profile) => [
                $profile->id => ['name' => $profile->name, 'admin' => $profile->is_admin, 'keys' => $profile->permissionKeys()],
            ]),
            'checked' => $user->permissionKeys(),
            'base' => $user->profile?->permissionKeys() ?? [],
            'allowed' => $actor->isAdministrator() ? null : $actor->permissionKeys(),
            'readOnly' => $this->permissionsLock($actor, $user),
            'adminMode' => $user->isAdministrator(),
        ]);
    }

    public function updatePermissions(Request $request, User $user)
    {
        $this->account($user);
        $actor = $request->user();

        if ($reason = $this->permissionsLock($actor, $user)) {
            return $this->conflict($reason);
        }

        $data = $request->validate([
            'profile_id' => ['nullable', 'exists:profiles,id'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string'],
        ]);

        $profileId = $data['profile_id'] ?? null;
        $profileChanged = (int) $profileId !== (int) $user->profile_id;

        if ($profileChanged && $profileId !== null) {
            $this->assertProfileAssignable($actor, (int) $profileId, 'profile_id');
        }

        $newProfile = $profileId ? Profile::find($profileId) : null;

        if ($user->isAdministrator() && ! $newProfile?->is_admin && $this->isLastAdministrator($user)) {
            return $this->conflict('Debe quedar al menos un administrador activo: esta es la única cuenta que lo es.');
        }

        $requested = Permissions::known($data['permissions'] ?? []);

        // Quien no es administrador solo concede lo que él mismo tiene; lo que el usuario ya tenía fuera de su
        // alcance se conserva tal cual.
        if (! $actor->isAdministrator()) {
            $reach = $actor->permissionKeys();
            $before = $profileChanged ? ($newProfile?->permissionKeys() ?? []) : $user->permissionKeys();
            $requested = array_values(array_unique(array_merge(
                array_intersect($requested, $reach), array_diff($before, $reach)
            )));
        }

        DB::transaction(function () use ($user, $profileId, $profileChanged, $newProfile, $requested) {
            if ($profileChanged) {
                $user->update(['profile_id' => $profileId]);
                $user->permissionOverrides()->delete();
                $user->flushPermissions();
            }

            // Un administrador no guarda ajustes: lo puede todo.
            if (! $newProfile?->is_admin) {
                $user->load('profile');
                $user->setPermissions($requested);
            }
        });

        session()->flash('status', 'Permisos de ' . $user->full_name . ' actualizados');

        return response()->json([
            'message' => 'Permisos actualizados',
            'redirect' => route('admin.users.index'),
        ]);
    }

    /** Botón de la llave en la fila del listado (solo para quien puede gestionar permisos). */
    private function permissionsButton(User $actor, User $user): string
    {
        if (! Permissions::allows($actor, 'admin.users.permissions')) {
            return '';
        }

        return '<a href="' . route('admin.users.permissions', $user) . '" class="btn-icon btn-icon-perm" title="Permisos">'
            . '<i class="bi bi-key"></i></a>';
    }

    /**
     * Por qué el actor no puede modificar (o eliminar) a ese usuario, o nulo si puede: solo un administrador toca
     * una cuenta de administrador; nadie se elimina a sí mismo; y no se elimina al último administrador activo.
     */
    private function lockedReason(User $actor, User $user, bool $deleting = false): ?string
    {
        if ($user->isAdministrator() && ! $actor->isAdministrator()) {
            return 'Solo un administrador puede modificar una cuenta de administrador.';
        }

        if ($deleting && $user->is($actor)) {
            return 'No puede eliminar su propio usuario.';
        }

        if ($deleting && $user->isAdministrator() && $this->isLastAdministrator($user)) {
            return 'No se puede eliminar al único administrador activo.';
        }

        return null;
    }

    /** Por qué no se pueden cambiar los permisos de ese usuario desde la matriz (nulo si se puede). */
    private function permissionsLock(User $actor, User $user): ?string
    {
        return match (true) {
            $user->is($actor) => 'No puede modificar sus propios permisos: pídaselo a otro administrador.',
            $user->isAdministrator() && ! $actor->isAdministrator() => 'Solo un administrador puede modificar los permisos de un administrador.',
            default => null,
        };
    }

    /** ¿Es el único administrador activo? Sin él nadie podría volver a gestionar usuarios. */
    private function isLastAdministrator(User $user): bool
    {
        return ! User::query()->accounts()->active()
            ->whereKeyNot($user->getKey())
            ->whereHas('profile', fn ($q) => $q->where('is_admin', true))
            ->exists();
    }

    /**
     * Perfiles que el actor puede asignar. Un administrador, todos; los demás solo perfiles cuyos permisos ya tienen
     * (nadie concede más de lo que posee), y nunca el de administrador.
     */
    private function assignableProfiles(User $actor, ?User $target = null)
    {
        $profiles = Profile::query()->with('permissions')->orderByDesc('is_admin')->orderBy('name')->get();

        if ($actor->isAdministrator()) {
            return $profiles;
        }

        $reach = $actor->permissionKeys();

        return $profiles->filter(fn (Profile $profile) => ! $profile->is_admin
            && array_diff($profile->permissionKeys(), $reach) === []
            || $profile->id === $target?->profile_id)->values();
    }

    private function assertProfileAssignable(User $actor, ?int $profileId, string $field = 'profile_id'): void
    {
        if ($profileId === null || $this->assignableProfiles($actor)->contains('id', $profileId)) {
            return;
        }

        throw ValidationException::withMessages([
            $field => 'No puede asignar ese perfil: incluye permisos que usted no tiene.',
        ]);
    }

    /** El usuario de la ruta debe ser una cuenta de sistema: el personal operativo tiene su propio módulo. */
    private function account(User $user): void
    {
        abort_if($user->isPersonnel(), 404);
    }

    private function normalize(Request $request): void
    {
        $request->merge([
            'name' => trim((string) $request->input('name')),
            'lastname' => trim((string) $request->input('lastname')),
            'email' => strtolower(trim((string) $request->input('email'))),
            'phone' => trim((string) $request->input('phone')) ?: null,
        ]);
    }

    private function attributes(): array
    {
        return ['name' => 'nombres', 'profile_id' => 'tipo de usuario'];
    }

    private function rules(Request $request, ?User $user = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'lastname' => ['required', 'string', 'max:255'],
            'dni' => ['required', 'digits:8', Rule::unique('users', 'dni')->ignore($user)],
            'birthdate' => ['required', 'date', 'before_or_equal:' . now()->subYears(18)->toDateString()],
            'address' => ['required', 'string', 'min:10', 'max:255'],
            'phone' => ['nullable', 'digits_between:7,9'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            'password' => [$user ? 'nullable' : 'required', 'string', Password::min(8)],
            'profile_id' => ['required', 'exists:profiles,id'],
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
