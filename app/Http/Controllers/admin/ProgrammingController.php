<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\ChangeReason;
use App\Models\Holiday;
use App\Models\Programming;
use App\Models\ProgrammingChange;
use App\Models\Schedule;
use App\Models\StaffGroup;
use App\Models\User;
use App\Models\UserType;
use App\Models\Vehicle;
use App\Models\Zone;
use App\Support\ProgrammingPlanner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Validation\Rule;
use Yajra\DataTables\DataTables;

/**
 * Programaciones: qué zona recorre cada día qué vehículo, en qué turno y con qué personal. Se crean a partir de un
 * grupo de personal (individual o masiva); una programación de un día se puede reprogramar (cambiar el turno, el vehículo
 * o el personal, cada cambio con su motivo), eliminar o finalizar.
 *
 * Guardar siempre vuelve a validar la disponibilidad (ver {@see ProgrammingPlanner}): el botón «Validar
 * disponibilidad» solo adelanta ese resultado en pantalla.
 */
class ProgrammingController extends Controller
{
    use RespondsToCrud;

    public function index(Request $request)
    {
        if ($request->ajax()) {
            $request->validate([
                'from' => ['nullable', 'date_format:Y-m-d'],
                'to' => ['nullable', 'date_format:Y-m-d'],
                'zone' => ['nullable', 'integer'],
                'schedule' => ['nullable', 'integer'],
            ]);

            $rows = Programming::query()->with(['zone', 'schedule', 'vehicle', 'driver', 'assistants'])
                ->when($request->filled('from'), fn (Builder $q) => $q->whereDate('date', '>=', $request->input('from')))
                ->when($request->filled('to'), fn (Builder $q) => $q->whereDate('date', '<=', $request->input('to')))
                ->when($request->filled('zone'), fn (Builder $q) => $q->where('zone_id', $request->input('zone')))
                ->when($request->filled('schedule'), fn (Builder $q) => $q->where('schedule_id', $request->input('schedule')))
                ->orderBy('date')->orderBy('schedule_id')->orderBy('id');

            $holidays = $this->holidaysOf($rows);

            $table = DataTables::of($rows)
                ->addColumn('date_iso', fn (Programming $row) => $row->date->toDateString())
                // La fecha con el día de la semana debajo («lunes»); la marca de feriado va junto a la fecha.
                ->editColumn('date', fn (Programming $row) => '<span class="when"><span class="fw-semibold">' . $row->date->format('d/m/Y') . '</span>'
                    . ($holidays->has($row->date->toDateString())
                        ? ' <span class="pill pill-holiday" title="' . e($holidays[$row->date->toDateString()]->description) . '">Feriado</span>'
                        : '')
                    . '<i class="sep"> </i><small>' . e(mb_strtolower($row->date->translatedFormat('l'))) . '</small></span>')
                ->editColumn('status', fn (Programming $row) => '<span class="state-pill ' . $this->stateClass($row) . '">'
                    . e($row->status_label) . '</span>')
                ->addColumn('zone', fn (Programming $row) => $row->zone->name)
                ->addColumn('schedule', fn (Programming $row) => '<span class="pill pill-shift">' . e($row->schedule->name) . '</span>')
                ->addColumn('vehicle', fn (Programming $row) => '<div class="vehicle-chip"><b>' . e($row->vehicle->name) . '</b><i class="sep"> </i><small>' . e($row->vehicle->plate) . '</small></div>')
                ->addColumn('driver', fn (Programming $row) => $row->driver->full_name)
                ->addColumn('assistants', fn (Programming $row) => '<div class="chip-stack">'
                    . $row->assistants->map(fn (User $user) => '<span>' . e($user->full_name) . '</span>')->implode('<i class="sep">, </i>') . '</div>')
                ->addColumn('actions', fn (Programming $row) => $this->actionsCell($row))
                ->setRowClass(fn (Programming $row) => $row->isFinished() ? 'row-finished' : '');

            return $this->withDateColumns($table)
                ->rawColumns(['date', 'status', 'schedule', 'vehicle', 'assistants', 'actions', 'created_at', 'updated_at'])
                ->make(true);
        }

        return view('admin.programmings.index', [
            'zones' => Zone::orderBy('name')->pluck('name', 'id'),
            'schedules' => Schedule::orderBy('time_start')->pluck('name', 'id'),
        ]);
    }

    public function create()
    {
        return view('admin.programmings.create', $this->formData());
    }

    /** «Modificar programación»: cambiar el turno, el vehículo o el personal de un día, con el motivo de cada cambio. */
    public function edit(Programming $programming)
    {
        if ($programming->isFinished()) {
            return $this->conflict('Una programación finalizada ya no se puede modificar.');
        }

        return view('admin.programmings.edit', [
            'programming' => $programming->load(['staffGroup', 'zone', 'schedule', 'vehicle', 'driver', 'assistants']),
            'schedules' => Schedule::orderBy('time_start')->get(),
            'vehicles' => Vehicle::orderBy('name')->get(),
            'reasons' => ChangeReason::active()->orderBy('name')->get(['id', 'name', 'description']),
            'drivers' => $this->people(UserType::DRIVER),
            'assistantsList' => $this->people(UserType::ASSISTANT),
        ]);
    }

    /** Detalle de una programación: el personal asignado y el historial de cambios (se muestra en el panel lateral). */
    public function show(Programming $programming)
    {
        $programming->load(['staffGroup', 'zone', 'schedule', 'vehicle', 'driver', 'assistants', 'changes.user']);

        // Un cambio por fila (una modificación puede traer varios), del más reciente al más antiguo.
        $modifications = $programming->changes->where('action', ProgrammingChange::UPDATED)
            ->flatMap(fn (ProgrammingChange $change) => collect($change->changes ?? [])->map(fn (array $item) => ['at' => $change->created_at, 'user' => $change->user?->name, 'item' => $item]))
            ->values();

        return view('admin.programmings.show', [
            'programming' => $programming,
            'modifications' => $modifications,
            'events' => $programming->changes->where('action', '!=', ProgrammingChange::UPDATED)->values(),
        ]);
    }

    /**
     * «Validar disponibilidad»: calcula los días y revisa el personal, el vehículo y la zona sin guardar nada. Con una
     * programación ya guardada revisa cómo quedaría con los cambios que se le piden.
     */
    public function validatePlan(Request $request, ?Programming $programming = null): JsonResponse
    {
        if ($programming) {
            $modification = $this->modification($request, $programming, requireReasons: false);

            return response()->json($this->payload($modification['result']));
        }

        [, , $result] = $this->evaluate($request);

        return response()->json($this->payload($result));
    }

    public function store(Request $request)
    {
        [$input, $group, $result] = $this->evaluate($request);

        if ($result['errors'] !== []) {
            return $this->planFailed($result);
        }

        DB::transaction(fn () => $this->createRows($group, $input, $result['dates'], $this->notes($request)));

        $count = count($result['dates']);
        $message = $count === 1 ? 'Se registró 1 programación' : "Se registraron {$count} programaciones";

        if ($result['duplicates'] > 0) {
            $message .= " ({$result['duplicates']} " . ($result['duplicates'] === 1 ? 'día ya estaba programado' : 'días ya estaban programados') . ' en esa zona y turno)';
        }

        return $this->ok($message);
    }

    /**
     * Reprograma un día: aplica los cambios de turno, vehículo y personal que se registraron (cada uno con su motivo), guarda
     * en el historial el valor anterior y el nuevo, y deja la programación como «reprogramada».
     */
    public function update(Request $request, Programming $programming)
    {
        if ($programming->isFinished()) {
            return $this->conflict('Una programación finalizada ya no se puede modificar.');
        }

        $modification = $this->modification($request, $programming, requireReasons: true);

        if ($modification['result']['errors'] !== []) {
            return $this->planFailed($modification['result']);
        }

        $input = $modification['input'];

        DB::transaction(function () use ($programming, $input, $modification) {
            $programming->update([
                'schedule_id' => $input['schedule_id'],
                'vehicle_id' => $input['vehicle_id'],
                'driver_id' => $input['driver_id'],
                'status' => Programming::RESCHEDULED,
            ]);
            $programming->syncAssistants($input['assistants']);
            $programming->logChange(ProgrammingChange::UPDATED, $modification['items']);
        });

        $count = count($modification['items']);

        return $this->ok($count === 1 ? 'Programación reprogramada: se registró 1 cambio' : "Programación reprogramada: se registraron {$count} cambios");
    }

    public function destroy(Programming $programming)
    {
        if ($programming->isFinished()) {
            return $this->conflict('Una programación finalizada no se puede eliminar.');
        }

        $programming->delete();

        return $this->ok('Programación eliminada');
    }

    /**
     * Finaliza la programación: el recorrido ya se hizo. Solo desde el día programado y con todo el personal que salió
     * con asistencia registrada ese día (de eso depende que el vehículo pueda iniciar el recorrido).
     */
    public function finish(Programming $programming)
    {
        if ($programming->isFinished()) {
            return $this->conflict('La programación ya está finalizada.');
        }

        $date = $programming->date->format('d/m/Y');

        if ($programming->date->gt(now()->startOfDay())) {
            return $this->conflict("Todavía no se puede finalizar: la programación es del {$date}.");
        }

        $programming->load(['driver', 'assistants']);
        $missing = $programming->crew()->reject(fn (User $user) => $user->hasAttendedOn($programming->date));

        if ($missing->isNotEmpty()) {
            return $this->conflict('No se puede finalizar: ' . $missing->map(fn (User $user) => $user->full_name)->implode(', ')
                . ' no ' . ($missing->count() === 1 ? 'registra' : 'registran') . " asistencia el {$date}. "
                . 'Regístrela en Asistencias o reemplace al personal con «Modificar».');
        }

        $programming->update(['status' => Programming::FINISHED, 'finished_at' => now()]);
        $programming->logChange(ProgrammingChange::FINISHED);

        return $this->ok('Programación finalizada');
    }

    // ---- Programación masiva ------------------------------------------------------------------------------------

    /** Todos los grupos activos, con su personal editable (solo el personal: los días, el turno y el vehículo son los del grupo). */
    public function massCreate()
    {
        return view('admin.programmings.mass', [
            'groups' => StaffGroup::active()->with(['schedule', 'zone', 'vehicle', 'driver', 'assistants'])->orderBy('name')->get(),
            'schedules' => Schedule::orderBy('time_start')->get(),
            'drivers' => $this->people(UserType::DRIVER),
            'assistantsList' => $this->people(UserType::ASSISTANT),
        ]);
    }

    /** Feriados activos del rango de fechas: la pantalla los lista para elegir cuáles NO se programan. */
    public function massHolidays(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        return response()->json([
            'holidays' => Holiday::activeBetween($data['from'], $data['to'])
                ->map(fn (Holiday $holiday, string $date) => [
                    'date' => $date,
                    'label' => $holiday->date->format('d/m/Y'),
                    'weekday' => $holiday->weekday,
                    'description' => $holiday->description,
                ])->values(),
        ]);
    }

    public function massValidate(Request $request): JsonResponse
    {
        return response()->json($this->massPayload($this->evaluateMass($request)));
    }

    /**
     * Guarda la programación de los grupos. Si algún grupo tiene errores no se guarda nada, salvo con «only_valid»: entonces
     * se guardan los grupos sin errores y se informa cuáles no se pudieron.
     */
    public function massStore(Request $request)
    {
        $plan = $this->evaluateMass($request);
        $onlyValid = $request->boolean('only_valid');

        $rows = collect($plan['rows']);
        $saved = $onlyValid ? $rows->filter(fn (array $row) => $row['result']['errors'] === [])->values() : $rows;

        if ((! $plan['ok'] && ! $onlyValid) || $saved->isEmpty() || $plan['errors'] !== []) {
            return response()->json([
                'message' => $onlyValid && $plan['errors'] === [] ? 'No hay grupos sin errores que guardar' : 'Hay errores que corregir',
                'plan' => $this->massPayload($plan),
            ], 422);
        }

        DB::transaction(function () use ($saved) {
            foreach ($saved as ['group' => $group, 'input' => $input, 'result' => $result]) {
                $this->createRows($group, $input, $result['dates'], null, ProgrammingChange::MASS);
            }
        });

        $total = $saved->sum(fn (array $row) => count($row['result']['dates']));
        $groups = $saved->count();
        $skipped = $rows->reject(fn (array $row) => $row['result']['errors'] === [])->values();

        $message = "Se registraron {$total} " . ($total === 1 ? 'programación' : 'programaciones') . " de {$groups} " . ($groups === 1 ? 'grupo' : 'grupos');

        if ($skipped->isNotEmpty()) {
            $message .= ". No se programaron {$skipped->count()} " . ($skipped->count() === 1 ? 'grupo' : 'grupos') . ' con errores';
        }

        return response()->json([
            'message' => $message,
            'skipped' => $skipped->map(fn (array $row) => ['name' => $row['group']->name, 'errors' => $row['result']['errors']])->all(),
        ]);
    }

    // ---- Piezas internas ------------------------------------------------------------------------------------------

    /** Lo que necesita el formulario de alta: grupos activos con sus datos, turnos y vehículos. */
    private function formData(?Programming $programming = null): array
    {
        return [
            'programming' => $programming,
            'groups' => StaffGroup::active()->with(['schedule', 'zone', 'vehicle', 'driver', 'assistants'])->orderBy('name')->get(),
            'schedules' => Schedule::orderBy('time_start')->get(),
            'vehicles' => Vehicle::orderBy('name')->get(),
        ];
    }

    /** El personal activo de un tipo (conductores o ayudantes), por apellido. */
    private function people(string $role): Collection
    {
        return User::query()->personnel()->active()
            ->whereHas('usertype', fn ($q) => $q->where('name', $role))
            ->orderBy('lastname')->orderBy('name')->get();
    }

    private function stateClass(Programming $row): string
    {
        return match (true) {
            $row->isFinished() => 'state-done',
            $row->isRescheduled() => 'state-rescheduled',
            default => 'state-planned',
        };
    }

    /**
     * Qué feriados se programan, según lo que envía la pantalla: la casilla de la programación individual (verdadero = todos)
     * o la lista de fechas que la masiva deja sin marcar. Sin nada, ninguno: los feriados activos se omiten.
     *
     * @return bool|array<int, string>
     */
    private function holidayChoice(Request $request): bool|array
    {
        $value = $request->input('include_holidays');

        if (is_array($value)) {
            return array_values(array_filter(array_map('strval', $value), fn (string $date) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1));
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Normaliza lo enviado y lo evalúa. Devuelve [entrada para el planificador, grupo de origen, resultado].
     * Si faltan datos básicos, el resultado trae esos avisos y no se consulta la disponibilidad.
     *
     * @return array{0: array<string, mixed>, 1: StaffGroup|null, 2: array<string, mixed>}
     */
    private function evaluate(Request $request): array
    {
        $group = StaffGroup::active()->find($request->input('staffgroup_id'));
        $assistants = array_values(array_filter((array) $request->input('assistants'), fn ($id) => filled($id)));

        $input = [
            'start_date' => $request->input('start_date'),
            'end_date' => $request->input('end_date'),
            'days' => array_map('intval', (array) $request->input('days')),
            'zone_id' => $group?->zone_id,
            'schedule_id' => $request->input('schedule_id'),
            'vehicle_id' => $request->input('vehicle_id'),
            'driver_id' => $request->input('driver_id'),
            'assistants' => $assistants,
            // Los feriados activos no se programan, salvo que se marque «programar también los feriados».
            'include_holidays' => $this->holidayChoice($request),
        ];

        $errors = $this->basicErrors($request, $input, $group);

        if ($errors !== []) {
            return [$input, $group, $this->failure($errors)];
        }

        return [$input, $group, (new ProgrammingPlanner)->evaluate($input)];
    }

    /** Un resultado con solo errores (nada que programar). */
    private function failure(array $errors): array
    {
        return ['dates' => [], 'skipped' => [], 'errors' => array_values($errors), 'suggestions' => [], 'warnings' => [], 'duplicates' => 0, 'people' => []];
    }

    /**
     * Datos básicos (que existan y tengan el formato correcto), antes de revisar la disponibilidad.
     *
     * @param  array<string, mixed>  $input
     * @return array<int, string>
     */
    private function basicErrors(Request $request, array $input, ?StaffGroup $group): array
    {
        $rules = [
            'schedule_id' => ['required', 'exists:schedules,id'],
            'vehicle_id' => ['required', 'exists:vehicles,id'],
            'driver_id' => ['nullable', 'integer'],
            'assistants.*' => ['nullable', 'integer'], // los puestos de ayudante que se dejan en blanco llegan vacíos
            'notes' => ['nullable', 'string', 'max:500'],
            'staffgroup_id' => ['required', Rule::exists('staffgroups', 'id')->where('status', true)],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'days' => ['required', 'array', 'min:1'],
            'days.*' => ['integer', 'between:1,7'],
        ];

        $messages = [
            'schedule_id.required' => 'Elija el turno.',
            'vehicle_id.required' => 'Elija el vehículo.',
            'start_date.required' => 'Indique la fecha de inicio.',
            'end_date.required' => 'Indique la fecha de fin.',
            'end_date.after_or_equal' => 'La fecha de fin no puede ser anterior a la de inicio.',
            'days.required' => 'Marque al menos un día de trabajo.',
            'days.min' => 'Marque al menos un día de trabajo.',
            'staffgroup_id.required' => 'Elija un grupo de personal.',
            'staffgroup_id.exists' => 'Elija un grupo de personal activo.',
        ];

        $validator = ValidatorFacade::make($request->all(), $rules, $messages, [
            'schedule_id' => 'turno', 'vehicle_id' => 'vehículo', 'notes' => 'observaciones',
        ])->after(function ($validator) use ($input) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if (Carbon::parse($input['start_date'])->diffInDays(Carbon::parse($input['end_date'])) >= ProgrammingPlanner::MAX_RANGE_DAYS) {
                $validator->errors()->add('end_date', 'El rango no puede pasar de ' . ProgrammingPlanner::MAX_RANGE_DAYS . ' días.');
            }
        });

        return collect($validator->errors()->all())->unique()->values()->all();
    }

    /**
     * Arma cómo quedaría una programación con los cambios pedidos y la evalúa (el mismo planificador de siempre, ignorando la
     * propia fila). Cada cambio es {type: schedule|vehicle|staff, new_id, old_id (la persona que se reemplaza), reason_id,
     * description}; al guardar (requireReasons) cada uno debe traer su motivo, ya sea uno predefinido o un texto.
     *
     * @return array{input: array<string, mixed>, items: array<int, array<string, mixed>>, result: array<string, mixed>}
     */
    private function modification(Request $request, Programming $programming, bool $requireReasons): array
    {
        $programming->loadMissing(['schedule', 'vehicle', 'driver', 'assistants']);
        $changes = $request->input('changes');

        if (! is_array($changes) || $changes === []) {
            return ['input' => [], 'items' => [], 'result' => $this->failure(['Agregue al menos un cambio.'])];
        }

        $scheduleId = $programming->schedule_id;
        $vehicleId = $programming->vehicle_id;
        $driverId = (int) $programming->driver_id;
        $assistantIds = $programming->assistants->pluck('id')->map(fn ($id) => (int) $id)->all();

        $items = [];
        $errors = [];
        $seen = [];

        foreach (array_values($changes) as $position => $change) {
            $n = $position + 1;
            $change = is_array($change) ? $change : [];
            $type = $change['type'] ?? null;
            $newId = (int) ($change['new_id'] ?? 0);
            $reasonId = (int) ($change['reason_id'] ?? 0) ?: null;
            $description = trim((string) ($change['description'] ?? ''));
            $reason = $reasonId ? ChangeReason::find($reasonId) : null;
            $key = $type === 'staff' ? 'staff:' . (int) ($change['old_id'] ?? 0) : $type;

            if (isset($seen[$key])) {
                $errors[] = "Cambio {$n}: ya hay otro cambio igual en la lista (quite uno).";

                continue;
            }
            $seen[$key] = true;

            if ($reasonId && ! $reason) {
                $errors[] = "Cambio {$n}: el motivo elegido no existe.";
            } elseif ($requireReasons && ! $reason && $description === '') {
                $errors[] = "Cambio {$n}: indique el motivo del cambio (elija uno predefinido o escríbalo).";
            }

            if (mb_strlen($description) > 500) {
                $errors[] = "Cambio {$n}: el motivo no puede pasar de 500 caracteres.";
            }

            $item = fn (string $kind, string $from, string $to) => [
                'type' => $kind,
                'label' => ProgrammingChange::TYPES[$kind],
                'from' => $from,
                'to' => $to,
                'reason_id' => $reason?->id,
                'reason' => $reason?->name,
                'description' => $description === '' ? null : $description,
            ];

            switch ($type) {
                case 'schedule':
                    $new = Schedule::find($newId);

                    if (! $new) {
                        $errors[] = "Cambio {$n}: elija el nuevo turno.";
                    } elseif ($new->id === $programming->schedule_id) {
                        $errors[] = "Cambio {$n}: el nuevo turno es el mismo que el actual.";
                    } else {
                        $items[] = $item(ProgrammingChange::TYPE_SCHEDULE, $programming->schedule->label, $new->label);
                        $scheduleId = $new->id;
                    }
                    break;

                case 'vehicle':
                    $new = Vehicle::find($newId);

                    if (! $new) {
                        $errors[] = "Cambio {$n}: elija el nuevo vehículo.";
                    } elseif ($new->id === $programming->vehicle_id) {
                        $errors[] = "Cambio {$n}: el nuevo vehículo es el mismo que el actual.";
                    } else {
                        $items[] = $item(ProgrammingChange::TYPE_VEHICLE, "{$programming->vehicle->name} ({$programming->vehicle->plate})", "{$new->name} ({$new->plate})");
                        $vehicleId = $new->id;
                    }
                    break;

                case 'staff':
                    $oldId = (int) ($change['old_id'] ?? 0);
                    $old = $programming->crew()->firstWhere('id', $oldId);
                    $new = User::find($newId);

                    if (! $old) {
                        $errors[] = "Cambio {$n}: la persona que se reemplaza no está en esta programación.";
                    } elseif (! $new) {
                        $errors[] = "Cambio {$n}: elija a la persona nueva.";
                    } elseif ($new->id === $old->id) {
                        $errors[] = "Cambio {$n}: la persona nueva es la misma que la actual.";
                    } elseif ($oldId === (int) $programming->driver_id) {
                        $items[] = $item(ProgrammingChange::TYPE_DRIVER, $old->full_name, $new->full_name);
                        $driverId = $new->id;
                    } else {
                        $items[] = $item(ProgrammingChange::TYPE_ASSISTANT, $old->full_name, $new->full_name);
                        $assistantIds[array_search($oldId, $assistantIds, true)] = $new->id;
                    }
                    break;

                default:
                    $errors[] = "Cambio {$n}: tipo de cambio desconocido.";
            }
        }

        if ($errors !== []) {
            return ['input' => [], 'items' => [], 'result' => $this->failure($errors)];
        }

        // El día no cambia: solo el turno, el vehículo o el personal.
        $date = $programming->date->toDateString();
        $input = [
            'start_date' => $date,
            'end_date' => $date,
            'days' => [$programming->date->dayOfWeekIso],
            'zone_id' => $programming->zone_id,
            'schedule_id' => $scheduleId,
            'vehicle_id' => $vehicleId,
            'driver_id' => $driverId,
            'assistants' => $assistantIds,
            'include_holidays' => true,
        ];

        return [
            'input' => $input,
            'items' => $items,
            'result' => (new ProgrammingPlanner)->evaluate($input, $programming->id, skipTakenZoneDays: false),
        ];
    }

    /** @param  array<string, mixed>  $input @param  array<int, string>  $dates */
    private function createRows(StaffGroup $group, array $input, array $dates, ?string $notes, string $origin = ProgrammingChange::INDIVIDUAL): void
    {
        $zone = Zone::find($input['zone_id']);
        $schedule = Schedule::find($input['schedule_id']);
        $vehicle = Vehicle::find($input['vehicle_id']);
        $driver = User::find($input['driver_id']);
        $assistants = User::whereIn('id', $input['assistants'])->get()->sortBy(fn (User $user) => array_search($user->id, $input['assistants']));

        $summary = [
            ['label' => 'Grupo', 'from' => null, 'to' => $group->name],
            ['label' => 'Zona', 'from' => null, 'to' => $zone->name],
            ['label' => 'Turno', 'from' => null, 'to' => $schedule->label],
            ['label' => 'Vehículo', 'from' => null, 'to' => "{$vehicle->name} ({$vehicle->plate})"],
            ['label' => 'Conductor', 'from' => null, 'to' => $driver->full_name],
            ['label' => 'Ayudantes', 'from' => null, 'to' => $assistants->map(fn (User $user) => $user->full_name)->implode(', ') ?: '—'],
        ];

        foreach ($dates as $date) {
            $programming = Programming::create([
                'date' => $date,
                'staffgroup_id' => $group->id,
                'zone_id' => $zone->id,
                'schedule_id' => $schedule->id,
                'vehicle_id' => $vehicle->id,
                'driver_id' => $driver->id,
                'status' => Programming::SCHEDULED,
                'notes' => $notes,
            ]);
            $programming->syncAssistants($input['assistants']);
            $programming->logChange(ProgrammingChange::CREATED, $summary, $origin);
        }
    }

    private function notes(Request $request): ?string
    {
        return filled($request->input('notes')) ? trim((string) $request->input('notes')) : null;
    }

    /** Feriados activos que caen en las fechas del listado (para marcarlos). */
    private function holidaysOf(Builder $rows): Collection
    {
        $range = (clone $rows)->toBase()->reorder()->selectRaw('min(date) as min_date, max(date) as max_date')->first();

        return $range?->min_date
            ? Holiday::activeBetween(Carbon::parse($range->min_date), Carbon::parse($range->max_date))
            : collect();
    }

    private function actionsCell(Programming $row): string
    {
        $detail = '<button type="button" class="btn-icon btn-icon-detail btnDetalle" data-id="' . $row->id . '" title="Ver detalle e historial de cambios">'
            . '<i class="bi bi-people"></i></button>';

        if ($row->isFinished()) {
            return '<div class="actions">' . $detail . '</div>';
        }

        return '<div class="actions">'
            . '<button type="button" class="btn-icon btn-icon-edit btnEditar" data-id="' . $row->id . '" title="Modificar la programación">'
            . '<i class="bi bi-pencil"></i></button>'
            . $this->deleteForm(route('admin.programmings.destroy', $row->id))
            . $detail
            . '<form action="' . route('admin.programmings.finish', $row->id) . '" method="POST" class="frmFinish d-inline">' . csrf_field()
            . '<button type="submit" class="btn-icon btn-icon-finish" title="Finalizar la programación"><i class="bi bi-check-lg"></i></button></form>'
            . '</div>';
    }

    /**
     * Lo que muestra la pantalla tras validar: si está todo bien, cuántos días se programan, los feriados que se
     * omiten, las advertencias (días que la zona ya tenía programados) y, si hay errores, la lista y las sugerencias.
     *
     * @param  array{dates: array<int, string>, skipped: array<string, string>, errors: array<int, string>, suggestions: array<int, string>, warnings: array<int, string>}  $result
     */
    private function payload(array $result): array
    {
        return [
            'ok' => $result['errors'] === [],
            'count' => count($result['dates']),
            'skipped' => collect($result['skipped'])
                ->map(fn (string $description, string $date) => ['date' => Carbon::parse($date)->format('d/m/Y'), 'description' => $description])
                ->values(),
            'errors' => $result['errors'],
            'suggestions' => $result['suggestions'],
            'warnings' => $result['warnings'],
        ];
    }

    private function planFailed(array $result): JsonResponse
    {
        return response()->json(['message' => 'Hay errores que corregir', 'plan' => $this->payload($result)], 422);
    }

    /**
     * Evalúa cada grupo elegido, en orden; los días de un grupo sin errores quedan reservados para los siguientes
     * (así dos grupos no pueden usar a la misma persona o el mismo vehículo el mismo día). El personal de cada grupo es el
     * del grupo o el que se haya cambiado en pantalla (`crew[id][driver_id]` y `crew[id][assistants][]`).
     *
     * @return array{ok: bool, total: int, errors: array<int, string>, range: array<int, string>, rows: array<int, array{group: StaffGroup, input: array<string, mixed>, result: array<string, mixed>}>}
     */
    private function evaluateMass(Request $request): array
    {
        $validator = ValidatorFacade::make($request->all(), [
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'groups' => ['required', 'array', 'min:1'],
            'groups.*' => ['integer'],
        ], [
            'start_date.required' => 'Indique la fecha de inicio.',
            'end_date.required' => 'Indique la fecha de fin.',
            'end_date.after_or_equal' => 'La fecha de fin no puede ser anterior a la de inicio.',
            'groups.required' => 'Elija al menos un grupo de personal.',
            'groups.min' => 'Elija al menos un grupo de personal.',
        ]);

        $errors = $validator->errors()->all();

        if ($errors === [] && Carbon::parse($request->input('start_date'))->diffInDays(Carbon::parse($request->input('end_date'))) >= ProgrammingPlanner::MAX_RANGE_DAYS) {
            $errors[] = 'El rango no puede pasar de ' . ProgrammingPlanner::MAX_RANGE_DAYS . ' días.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'total' => 0, 'errors' => $errors, 'range' => [], 'rows' => []];
        }

        $planner = new ProgrammingPlanner;
        $holidays = $this->holidayChoice($request);
        $rows = [];
        $total = 0;
        $ok = true;

        $groups = StaffGroup::active()->with(['assistants'])->whereIn('id', $request->input('groups'))->orderBy('name')->get();

        foreach ($groups as $group) {
            $crew = (array) $request->input("crew.{$group->id}", []);

            $input = [
                'start_date' => $request->input('start_date'),
                'end_date' => $request->input('end_date'),
                'days' => $group->days,
                'zone_id' => $group->zone_id,
                'schedule_id' => $group->schedule_id,
                'vehicle_id' => $group->vehicle_id,
                'driver_id' => array_key_exists('driver_id', $crew) ? ((int) $crew['driver_id'] ?: null) : $group->driver_id,
                'assistants' => array_key_exists('assistants', $crew)
                    ? array_values(array_filter(array_map('intval', (array) $crew['assistants'])))
                    : $group->assistants->pluck('id')->all(),
                'include_holidays' => $holidays,
            ];

            $result = $planner->evaluate($input);

            if ($result['errors'] === []) {
                $planner->reserve($input, $result['dates']);
                $total += count($result['dates']);
            } else {
                $ok = false;
            }

            $rows[] = ['group' => $group, 'input' => $input, 'result' => $result];
        }

        return [
            'ok' => $ok && $rows !== [],
            'total' => $total,
            'errors' => $rows === [] ? ['Elija al menos un grupo de personal activo.'] : [],
            'range' => [$request->input('start_date'), $request->input('end_date')],
            'rows' => $rows,
        ];
    }

    /**
     * Lo que muestra la pantalla de la masiva: por cada grupo su resultado, el estado de cada persona (para el aviso bajo
     * cada selector) y los días del rango en que el grupo no trabaja.
     *
     * @param  array{ok: bool, total: int, errors: array<int, string>, range: array<int, string>, rows: array<int, array<string, mixed>>}  $plan
     */
    private function massPayload(array $plan): array
    {
        return [
            'ok' => $plan['ok'],
            'total' => $plan['total'],
            'errors' => $plan['errors'],
            'groups' => collect($plan['rows'])->map(function (array $row) use ($plan) {
                /** @var StaffGroup $group */
                $group = $row['group'];
                $input = $row['input'];
                $people = $row['result']['people'];

                return [
                    'id' => $group->id,
                    'name' => $group->name,
                    'zone' => $group->zone->name,
                    'schedule' => $group->schedule->name,
                    'uncovered' => [
                        'count' => ProgrammingPlanner::uncoveredDays($plan['range'][0], $plan['range'][1], $group->days),
                        'works' => $group->days_full_label,
                    ],
                    'crew' => [
                        'driver' => $input['driver_id'] ? ['id' => $input['driver_id'], 'errors' => $people[$input['driver_id']] ?? []] : null,
                        'assistants' => array_map(fn (int $id) => ['id' => $id, 'errors' => $people[$id] ?? []], $input['assistants']),
                    ],
                ] + $this->payload($row['result']);
            })->values(),
        ];
    }
}
