<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\Programming;
use App\Models\ProgrammingChange;
use App\Models\Schedule;
use App\Models\StaffGroup;
use App\Models\User;
use App\Models\UserType;
use App\Models\Vehicle;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Yajra\DataTables\DataTables;

/**
 * Grupos de personal: plantillas (turno, zona, vehículo, días de la semana y, de forma opcional, conductor y
 * ayudantes) con las que se crean las programaciones más rápido.
 */
class StaffGroupController extends Controller
{
    use RespondsToCrud;

    public function index(Request $request)
    {
        if ($request->ajax()) {
            $groups = StaffGroup::query()->with(['schedule', 'zone', 'vehicle', 'driver', 'assistants']);

            $table = DataTables::of($groups)
                ->addColumn('schedule', fn (StaffGroup $group) => '<span class="pill pill-shift">' . e($group->schedule->name) . '</span>')
                ->addColumn('zone', fn (StaffGroup $group) => $group->zone->name)
                ->addColumn('vehicle', fn (StaffGroup $group) => '<span class="code-chip" title="' . e($group->vehicle->name) . '">' . e($group->vehicle->plate) . '</span>')
                ->addColumn('driver', fn (StaffGroup $group) => $group->driver ? e($group->driver->full_name) : '<span class="text-muted">—</span>')
                ->addColumn('assistants', fn (StaffGroup $group) => $group->assistants->isEmpty()
                    ? '<span class="text-muted">—</span>'
                    : '<div class="chip-stack">' . $group->assistants->map(fn (User $user) => '<span>' . e($user->full_name) . '</span>')->implode('<i class="sep">, </i>') . '</div>')
                ->addColumn('days', fn (StaffGroup $group) => '<div class="day-chips">'
                    . collect($group->days)->sort()->map(fn ($day) => '<span class="day-chip" title="' . e(StaffGroup::DAYS[$day] ?? '') . '">'
                        . e(StaffGroup::DAYS_SHORT[$day] ?? $day) . '</span>')->implode('<i class="sep">, </i>') . '</div>')
                ->editColumn('status', fn (StaffGroup $group) => $group->status
                    ? '<span class="status status-on">Activo</span>'
                    : '<span class="status status-bad">Inactivo</span>')
                ->filterColumn('schedule', fn (Builder $query, string $keyword) => $query->whereHas('schedule', fn ($q) => $q->where('name', 'like', "%{$keyword}%")))
                ->filterColumn('zone', fn (Builder $query, string $keyword) => $query->whereHas('zone', fn ($q) => $q->where('name', 'like', "%{$keyword}%")))
                ->filterColumn('vehicle', fn (Builder $query, string $keyword) => $query->whereHas('vehicle', fn ($q) => $q->where('plate', 'like', "%{$keyword}%")->orWhere('name', 'like', "%{$keyword}%")))
                ->filterColumn('driver', fn (Builder $query, string $keyword) => $query->whereHas('driver', fn ($q) => $q->search($keyword)))
                ->filterColumn('assistants', fn (Builder $query, string $keyword) => $query->whereHas('assistants', fn ($q) => $q->search($keyword)))
                ->orderColumn('schedule', fn (Builder $query, string $dir) => $query->orderBy(
                    Schedule::select('name')->whereColumn('schedules.id', 'staffgroups.schedule_id'), $dir))
                ->orderColumn('zone', fn (Builder $query, string $dir) => $query->orderBy(
                    Zone::select('name')->whereColumn('zones.id', 'staffgroups.zone_id'), $dir))
                ->orderColumn('vehicle', fn (Builder $query, string $dir) => $query->orderBy(
                    Vehicle::select('plate')->whereColumn('vehicles.id', 'staffgroups.vehicle_id'), $dir))
                ->orderColumn('driver', fn (Builder $query, string $dir) => $query->orderBy(
                    User::select('lastname')->whereColumn('users.id', 'staffgroups.driver_id'), $dir));

            return $this->withActionColumns(
                $table,
                'admin.staffgroups',
                ['schedule', 'vehicle', 'driver', 'assistants', 'days', 'status'],
                fn (StaffGroup $group) => '<button type="button" class="btn-icon btn-icon-detail btnDetalle" data-id="' . $group->id . '" title="Ver detalle e historial de cambios">'
                    . '<i class="bi bi-clock-history"></i></button>',
            )->make(true);
        }

        return view('admin.staffgroups.index');
    }

    /**
     * Detalle del grupo: sus datos y el historial de cambios de sus programaciones (cada cambio de turno, vehículo o personal
     * con su motivo, y cuántas se generaron de forma individual y masiva).
     */
    public function show(StaffGroup $staffgroup)
    {
        $staffgroup->load(['schedule', 'zone', 'vehicle', 'driver', 'assistants']);

        $programmings = fn () => Programming::query()->where('staffgroup_id', $staffgroup->id);
        $generated = fn (string $origin) => ProgrammingChange::query()->where('action', ProgrammingChange::CREATED)->where('origin', $origin)
            ->whereHas('programming', fn (Builder $q) => $q->where('staffgroup_id', $staffgroup->id))->count();

        $changes = ProgrammingChange::query()->with(['user', 'programming'])->where('action', ProgrammingChange::UPDATED)
            ->whereHas('programming', fn (Builder $q) => $q->where('staffgroup_id', $staffgroup->id))
            ->latest('created_at')->latest('id')->limit(100)->get();

        return view('admin.staffgroups.show', [
            'group' => $staffgroup,
            'stats' => [
                'total' => $programmings()->count(),
                'scheduled' => $programmings()->where('status', Programming::SCHEDULED)->count(),
                'rescheduled' => $programmings()->where('status', Programming::RESCHEDULED)->count(),
                'finished' => $programmings()->where('status', Programming::FINISHED)->count(),
                'individual' => $generated(ProgrammingChange::INDIVIDUAL),
                'mass' => $generated(ProgrammingChange::MASS),
            ],
            // Un cambio por fila (una modificación puede traer varios), del más reciente al más antiguo.
            'history' => $changes->flatMap(fn (ProgrammingChange $change) => collect($change->changes ?? [])->map(fn (array $item) => [
                'at' => $change->created_at,
                'user' => $change->user?->name,
                'date' => $change->programming->date,
                'origin' => $change->origin_label,
                'item' => $item,
            ]))->values(),
        ]);
    }

    /**
     * Validación en vivo: errores del grupo (personas o vehículo ya usados en otro grupo del mismo turno y días,
     * capacidad del vehículo, etc.) y, de cada persona elegida, si hoy tiene contrato y no está de vacaciones.
     */
    public function check(Request $request, ?StaffGroup $staffgroup = null): JsonResponse
    {
        $this->normalize($request);
        $validator = $this->validator($request, $staffgroup, strict: false);
        $validator->fails(); // ejecuta las reglas, incluidas las del grupo

        return response()->json(['errors' => $validator->errors()->messages(), 'notes' => $this->personNotes($request, $staffgroup)]);
    }

    public function create()
    {
        return view('admin.staffgroups.create', $this->formData());
    }

    public function store(Request $request)
    {
        $this->normalize($request);
        $data = $this->validator($request, null, strict: true)->validate();

        DB::transaction(function () use ($data) {
            StaffGroup::create($this->attributes($data))->syncAssistants($data['assistants'] ?? []);
        });

        return $this->ok('Grupo de personal registrado');
    }

    public function edit(StaffGroup $staffgroup)
    {
        return view('admin.staffgroups.edit', $this->formData($staffgroup));
    }

    public function update(Request $request, StaffGroup $staffgroup)
    {
        $this->normalize($request);
        $data = $this->validator($request, $staffgroup, strict: true)->validate();

        DB::transaction(function () use ($staffgroup, $data) {
            $staffgroup->update($this->attributes($data));
            $staffgroup->syncAssistants($data['assistants'] ?? []);
        });

        return $this->ok('Grupo de personal actualizado');
    }

    public function destroy(StaffGroup $staffgroup)
    {
        // Las programaciones ya creadas con este grupo se conservan (solo pierden la referencia a la plantilla).
        return $this->destroyModel($staffgroup, 'Grupo de personal eliminado', 'No se puede eliminar el grupo.');
    }

    /** Lo que necesita el formulario: turnos, zonas activas y vehículos disponibles (más los ya elegidos al editar). */
    private function formData(?StaffGroup $group = null): array
    {
        return [
            'group' => $group,
            'schedules' => Schedule::orderBy('time_start')->get(),
            'zones' => Zone::query()->where(fn ($q) => $q->where('status', true)->orWhere('id', $group?->zone_id))->orderBy('name')->pluck('name', 'id'),
            'vehicles' => Vehicle::query()
                ->where(fn ($q) => $q->where('status', Vehicle::STATUS_AVAILABLE)->orWhere('id', $group?->vehicle_id))
                ->orderBy('name')->get(),
            'driver' => $group?->driver,
            'assistants' => $group?->assistants ?? collect(),
        ];
    }

    /** Días como números ordenados y sin repetir; los ayudantes en blanco se descartan (se conservan sus posiciones). */
    private function normalize(Request $request): void
    {
        $days = collect((array) $request->input('days'))->map(fn ($day) => (int) $day)->unique()->sort()->values()->all();

        $request->merge([
            'name' => trim((string) $request->input('name')),
            'days' => $days,
            'assistants' => array_filter((array) $request->input('assistants'), fn ($id) => filled($id)),
        ]);
    }

    private function attributes(array $data): array
    {
        return [
            'name' => $data['name'],
            'schedule_id' => $data['schedule_id'],
            'zone_id' => $data['zone_id'],
            'vehicle_id' => $data['vehicle_id'],
            'days' => $data['days'],
            'driver_id' => $data['driver_id'] ?? null,
            'status' => (bool) $data['status'],
        ];
    }

    /** Validador compartido por guardar (estricto) y por la validación en vivo (solo lo ya escrito). */
    private function validator(Request $request, ?StaffGroup $group, bool $strict): Validator
    {
        $presence = $strict ? 'required' : 'nullable';
        $person = fn (string $role) => Rule::exists('users', 'id')->where(fn ($q) => $q->where('status', true)
            ->whereIn('usertype_id', UserType::where('name', $role)->select('id')));

        $rules = [
            'name' => [$presence, 'string', 'max:100', Rule::unique('staffgroups', 'name')->ignore($group)],
            'schedule_id' => [$presence, 'exists:schedules,id'],
            // La zona o el vehículo que el grupo ya tiene se aceptan aunque hayan dejado de estar activos o disponibles.
            'zone_id' => [$presence, Rule::exists('zones', 'id')->where(fn ($q) => $q->where(fn ($q) => $q->where('status', true)->orWhere('id', $group?->zone_id)))],
            'vehicle_id' => [$presence, Rule::exists('vehicles', 'id')->where(fn ($q) => $q->where(fn ($q) => $q
                ->where('status', Vehicle::STATUS_AVAILABLE)->orWhere('id', $group?->vehicle_id)))],
            'days' => [$presence, 'array', 'min:1'],
            'days.*' => ['integer', 'between:1,7'],
            'driver_id' => ['nullable', $person(UserType::DRIVER)],
            'assistants' => ['nullable', 'array'],
            'assistants.*' => ['integer', $person(UserType::ASSISTANT)],
            'status' => [$presence, 'boolean'],
        ];

        $messages = [
            'days.required' => 'Marque al menos un día de trabajo.',
            'days.min' => 'Marque al menos un día de trabajo.',
            'zone_id.exists' => 'Elija una zona activa.',
            'vehicle_id.exists' => 'Elija un vehículo disponible.',
            'driver_id.exists' => 'Elija un conductor activo del personal.',
            'assistants.*.exists' => 'Elija un ayudante activo del personal.',
        ];

        $attributes = ['schedule_id' => 'turno', 'zone_id' => 'zona', 'vehicle_id' => 'vehículo', 'driver_id' => 'conductor', 'status' => 'estado'];

        return ValidatorFacade::make($request->all(), $rules, $messages, $attributes)
            ->after(fn (Validator $validator) => $this->checkGroup($validator, $request, $group));
    }

    /**
     * Reglas del grupo, que solo se revisan cuando lo básico está bien:
     *  - nadie ocupa dos puestos del grupo;
     *  - los ayudantes caben en el vehículo (1 conductor + los demás);
     *  - no hay otro grupo activo para la misma zona con el mismo turno y algún día en común (al programar se cruzarían).
     */
    private function checkGroup(Validator $validator, Request $request, ?StaffGroup $group): void
    {
        $errors = $validator->errors();
        $driverId = (int) $request->input('driver_id') ?: null;
        $assistants = array_map('intval', (array) $request->input('assistants'));

        // 1) Personas repetidas: el error se muestra en el segundo puesto.
        $seen = $driverId ? [$driverId => 'conductor'] : [];

        foreach ($assistants as $slot => $id) {
            if (isset($seen[$id]) && ! $errors->has("assistants.{$slot}")) {
                $errors->add("assistants.{$slot}", 'Esta persona ya está en el grupo como ' . $seen[$id] . '.');
            }

            $seen[$id] ??= 'ayudante';
        }

        // 2) Capacidad del vehículo.
        $vehicle = $errors->has('vehicle_id') ? null : Vehicle::find($request->input('vehicle_id'));

        if ($vehicle) {
            $slots = max(0, $vehicle->occupant_capacity - 1);

            if (count($assistants) > $slots) {
                $errors->add('assistants', "El vehículo {$vehicle->name} admite {$vehicle->occupant_capacity} personas (1 conductor + {$slots} "
                    . ($slots === 1 ? 'ayudante' : 'ayudantes') . '): quite ayudantes o elija otro vehículo.');
            }
        }

        // 3) Otro grupo activo de la misma zona, en el mismo turno y con algún día en común (solo si este también lo estará).
        $zoneId = (int) $request->input('zone_id');

        if ($errors->has('zone_id') || ! $zoneId) {
            return;
        }

        foreach ($this->competingGroups($request, $group) as $other) {
            if ((int) $other->zone_id === $zoneId) {
                $errors->add('zone_id', "Ya existe el grupo «{$other->name}» para esta zona en el turno {$other->schedule->name} con días en común ("
                    . $other->days_label . '): dos grupos de una misma zona no pueden cruzarse en turno y días.');

                return;
            }
        }
    }

    /**
     * Otros grupos activos del mismo turno que comparten algún día con el que se está escribiendo (vacío si este grupo
     * no estará activo o todavía faltan el turno o los días).
     *
     * @return Collection<int, StaffGroup>
     */
    private function competingGroups(Request $request, ?StaffGroup $group): Collection
    {
        $days = $request->input('days');

        if (! $request->filled('schedule_id') || ! is_array($days) || $days === [] || ! $request->boolean('status', true)) {
            return collect();
        }

        return StaffGroup::competing($days, (int) $request->input('schedule_id'), $group?->id);
    }

    /**
     * Aviso (sin bloquear) de cada persona elegida: sin contrato vigente hoy, de vacaciones o ya en otro grupo del
     * mismo turno y días. El detalle por fecha se valida al programar; aquí solo se orienta.
     *
     * @return array<string, array{state: string, text: string}>
     */
    private function personNotes(Request $request, ?StaffGroup $group): array
    {
        $competing = $this->competingGroups($request, $group);

        $slots = ['driver_id' => (int) $request->input('driver_id')];

        foreach ((array) $request->input('assistants') as $slot => $id) {
            $slots["assistants.{$slot}"] = (int) $id;
        }

        $notes = [];

        foreach (array_filter($slots) as $field => $id) {
            $person = User::find($id);

            if (! $person) {
                continue;
            }

            $other = $competing->first(fn (StaffGroup $g) => (int) $g->driver_id === $id || $g->assistants->contains('id', $id));

            $notes[$field] = match (true) {
                $person->contractOn() === null => ['state' => 'warn', 'text' => 'Sin contrato vigente hoy: no podrá programarse hasta que tenga uno.'],
                $person->isOnVacationOn() => ['state' => 'warn', 'text' => 'Tiene vacaciones aprobadas hoy.'],
                $other !== null => ['state' => 'warn', 'text' => "También está en el grupo «{$other->name}» (turno {$other->schedule->name}, {$other->days_label}): si ambos se programan el mismo día habrá choque."],
                default => ['state' => 'ok', 'text' => 'Disponible para los días seleccionados'],
            };
        }

        return $notes;
    }
}
