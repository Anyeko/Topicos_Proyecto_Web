<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Models\Programming;
use App\Models\ProgrammingChange;
use App\Models\Schedule;
use App\Models\StaffGroup;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Zone;
use App\Support\ProgrammingPlanner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Validation\Rule;
use Yajra\DataTables\DataTables;

/**
 * Programaciones: qué zona recorre cada día qué vehículo, en qué turno y con qué personal. Se crean a partir de un
 * grupo de personal (individual o masiva) y se pueden modificar, eliminar o finalizar mientras estén programadas.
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
                ->editColumn('date', fn (Programming $row) => '<span class="fw-semibold">' . $row->date->format('d/m/Y') . '</span>'
                    . ($holidays->has($row->date->toDateString())
                        ? ' <span class="pill pill-holiday" title="' . e($holidays[$row->date->toDateString()]->description) . '">Feriado</span>'
                        : ''))
                ->editColumn('status', fn (Programming $row) => '<span class="state-pill ' . ($row->isFinished() ? 'state-done' : 'state-planned') . '">'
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

    public function edit(Programming $programming)
    {
        if ($programming->isFinished()) {
            return $this->conflict('Una programación finalizada ya no se puede modificar.');
        }

        return view('admin.programmings.edit', $this->formData($programming->load(['staffGroup', 'zone', 'driver', 'assistants'])));
    }

    /** Detalle de una programación y su historial de cambios (se muestra en el panel lateral). */
    public function show(Programming $programming)
    {
        $programming->load(['staffGroup', 'zone', 'schedule', 'vehicle', 'driver', 'assistants', 'changes.user']);

        return view('admin.programmings.show', ['programming' => $programming]);
    }

    /** «Validar disponibilidad»: calcula los días y revisa el personal, el vehículo y la zona sin guardar nada. */
    public function validatePlan(Request $request, ?Programming $programming = null): JsonResponse
    {
        [, , $result] = $this->evaluate($request, $programming);

        return response()->json($this->payload($result));
    }

    public function store(Request $request)
    {
        [$input, $group, $result] = $this->evaluate($request, null);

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

    public function update(Request $request, Programming $programming)
    {
        if ($programming->isFinished()) {
            return $this->conflict('Una programación finalizada ya no se puede modificar.');
        }

        [$input, , $result] = $this->evaluate($request, $programming);

        if ($result['errors'] !== []) {
            return $this->planFailed($result);
        }

        $programming->load(['schedule', 'vehicle', 'driver', 'assistants']);
        $before = $this->snapshot($programming);

        DB::transaction(function () use ($programming, $input, $request) {
            $programming->update([
                'date' => $input['start_date'],
                'schedule_id' => $input['schedule_id'],
                'vehicle_id' => $input['vehicle_id'],
                'driver_id' => $input['driver_id'],
                'notes' => $this->notes($request),
            ]);
            $programming->syncAssistants($input['assistants']);
        });

        $programming->refresh()->load(['schedule', 'vehicle', 'driver', 'assistants']);
        $changes = $this->diff($before, $this->snapshot($programming));

        if ($changes === []) {
            return $this->ok('No hubo cambios que guardar');
        }

        $programming->logChange(ProgrammingChange::UPDATED, $changes);

        return $this->ok('Programación actualizada');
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

    public function massCreate()
    {
        return view('admin.programmings.mass', [
            'groups' => StaffGroup::active()->with(['schedule', 'zone', 'vehicle', 'driver', 'assistants'])->orderBy('name')->get(),
        ]);
    }

    public function massValidate(Request $request): JsonResponse
    {
        return response()->json($this->massPayload($this->evaluateMass($request)));
    }

    public function massStore(Request $request)
    {
        $plan = $this->evaluateMass($request);

        if (! $plan['ok']) {
            return response()->json(['message' => 'Hay errores que corregir', 'plan' => $this->massPayload($plan)], 422);
        }

        DB::transaction(function () use ($plan) {
            foreach ($plan['rows'] as ['group' => $group, 'input' => $input, 'result' => $result]) {
                $this->createRows($group, $input, $result['dates'], null);
            }
        });

        $total = $plan['total'];
        $groups = count($plan['rows']);

        return $this->ok("Se registraron {$total} " . ($total === 1 ? 'programación' : 'programaciones') . " de {$groups} " . ($groups === 1 ? 'grupo' : 'grupos'));
    }

    // ---- Piezas internas ------------------------------------------------------------------------------------------

    /** Lo que necesitan los formularios: grupos activos con sus datos, turnos y vehículos. */
    private function formData(?Programming $programming = null): array
    {
        return [
            'programming' => $programming,
            'groups' => StaffGroup::active()->with(['schedule', 'zone', 'vehicle', 'driver', 'assistants'])->orderBy('name')->get(),
            'schedules' => Schedule::orderBy('time_start')->get(),
            'vehicles' => Vehicle::orderBy('name')->get(),
        ];
    }

    /**
     * Normaliza lo enviado y lo evalúa. Devuelve [entrada para el planificador, grupo de origen, resultado].
     * Si faltan datos básicos, el resultado trae esos avisos y no se consulta la disponibilidad.
     *
     * @return array{0: array<string, mixed>, 1: StaffGroup|null, 2: array<string, mixed>}
     */
    private function evaluate(Request $request, ?Programming $programming): array
    {
        $group = $programming ? $programming->staffGroup : StaffGroup::active()->find($request->input('staffgroup_id'));
        $assistants = array_values(array_filter((array) $request->input('assistants'), fn ($id) => filled($id)));
        $date = $programming ? $request->input('date') : null;

        $input = [
            'start_date' => $programming ? $date : $request->input('start_date'),
            'end_date' => $programming ? $date : $request->input('end_date'),
            'days' => $programming ? [] : array_map('intval', (array) $request->input('days')),
            'zone_id' => $programming?->zone_id ?? $group?->zone_id,
            'schedule_id' => $request->input('schedule_id'),
            'vehicle_id' => $request->input('vehicle_id'),
            'driver_id' => $request->input('driver_id'),
            'assistants' => $assistants,
            // Los feriados activos no se programan, salvo que se marque «programar también los feriados». Al modificar un
            // día se elige esa fecha a propósito, así que no se descarta.
            'include_holidays' => $programming ? true : $request->boolean('include_holidays'),
        ];

        $errors = $this->basicErrors($request, $input, $programming, $group);

        if ($errors !== []) {
            return [$input, $group, ['dates' => [], 'skipped' => [], 'errors' => $errors, 'suggestions' => [], 'warnings' => [], 'duplicates' => 0]];
        }

        // Una modificación es de un solo día: el día de la semana es el de esa fecha.
        if ($programming) {
            $input['days'] = [Carbon::parse($date)->dayOfWeekIso];
        }

        $planner = new ProgrammingPlanner;

        // Al programar un rango, los días que la zona ya tiene en ese turno se omiten (no se duplican); al modificar un
        // día, en cambio, chocar con otra programación de la zona es un error.
        return [$input, $group, $planner->evaluate($input, $programming?->id, skipTakenZoneDays: $programming === null)];
    }

    /**
     * Datos básicos (que existan y tengan el formato correcto), antes de revisar la disponibilidad.
     *
     * @param  array<string, mixed>  $input
     * @return array<int, string>
     */
    private function basicErrors(Request $request, array $input, ?Programming $programming, ?StaffGroup $group): array
    {
        $rules = [
            'schedule_id' => ['required', 'exists:schedules,id'],
            'vehicle_id' => ['required', 'exists:vehicles,id'],
            'driver_id' => ['nullable', 'integer'],
            'assistants.*' => ['nullable', 'integer'], // los puestos de ayudante que se dejan en blanco llegan vacíos
            'notes' => ['nullable', 'string', 'max:500'],
        ];

        $messages = [
            'schedule_id.required' => 'Elija el turno.',
            'vehicle_id.required' => 'Elija el vehículo.',
            'start_date.required' => 'Indique la fecha de inicio.',
            'end_date.required' => 'Indique la fecha de fin.',
            'end_date.after_or_equal' => 'La fecha de fin no puede ser anterior a la de inicio.',
            'date.required' => 'Indique la fecha de la programación.',
            'days.required' => 'Marque al menos un día de trabajo.',
            'days.min' => 'Marque al menos un día de trabajo.',
        ];

        if ($programming) {
            $rules['date'] = ['required', 'date_format:Y-m-d'];
        } else {
            $rules += [
                'staffgroup_id' => ['required', Rule::exists('staffgroups', 'id')->where('status', true)],
                'start_date' => ['required', 'date_format:Y-m-d'],
                'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
                'days' => ['required', 'array', 'min:1'],
                'days.*' => ['integer', 'between:1,7'],
            ];
            $messages['staffgroup_id.required'] = 'Elija un grupo de personal.';
            $messages['staffgroup_id.exists'] = 'Elija un grupo de personal activo.';
        }

        $validator = ValidatorFacade::make($request->all(), $rules, $messages, [
            'schedule_id' => 'turno', 'vehicle_id' => 'vehículo', 'notes' => 'observaciones', 'date' => 'fecha',
        ])->after(function ($validator) use ($input, $programming) {
            if ($validator->errors()->isNotEmpty() || $programming) {
                return;
            }

            if (Carbon::parse($input['start_date'])->diffInDays(Carbon::parse($input['end_date'])) >= ProgrammingPlanner::MAX_RANGE_DAYS) {
                $validator->errors()->add('end_date', 'El rango no puede pasar de ' . ProgrammingPlanner::MAX_RANGE_DAYS . ' días.');
            }
        });

        return collect($validator->errors()->all())->unique()->values()->all();
    }

    /** @param  array<string, mixed>  $input @param  array<int, string>  $dates */
    private function createRows(StaffGroup $group, array $input, array $dates, ?string $notes): void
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
            $programming->logChange(ProgrammingChange::CREATED, $summary);
        }
    }

    private function notes(Request $request): ?string
    {
        return filled($request->input('notes')) ? trim((string) $request->input('notes')) : null;
    }

    /** Los datos que se comparan para el historial de cambios. */
    private function snapshot(Programming $programming): array
    {
        return [
            'Fecha' => $programming->date->format('d/m/Y'),
            'Turno' => $programming->schedule->label,
            'Vehículo' => "{$programming->vehicle->name} ({$programming->vehicle->plate})",
            'Conductor' => $programming->driver->full_name,
            'Ayudantes' => $programming->assistants->map(fn (User $user) => $user->full_name)->implode(', ') ?: '—',
            'Observaciones' => $programming->notes ?: '—',
        ];
    }

    /** @return array<int, array{label: string, from: string, to: string}> */
    private function diff(array $before, array $after): array
    {
        $changes = [];

        foreach ($after as $label => $value) {
            if ($before[$label] !== $value) {
                $changes[] = ['label' => $label, 'from' => $before[$label], 'to' => $value];
            }
        }

        return $changes;
    }

    /** Feriados activos que caen en las fechas del listado (para marcarlos). */
    private function holidaysOf(Builder $rows): \Illuminate\Support\Collection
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
            . '<i class="bi bi-arrow-repeat"></i></button>'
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
     * (así dos grupos no pueden usar a la misma persona o el mismo vehículo el mismo día).
     *
     * @return array{ok: bool, total: int, errors: array<int, string>, rows: array<int, array{group: StaffGroup, input: array<string, mixed>, result: array<string, mixed>}>}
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
            return ['ok' => false, 'total' => 0, 'errors' => $errors, 'rows' => []];
        }

        $planner = new ProgrammingPlanner;
        $rows = [];
        $total = 0;
        $ok = true;

        $groups = StaffGroup::active()->with(['assistants'])->whereIn('id', $request->input('groups'))->orderBy('name')->get();

        foreach ($groups as $group) {
            $input = [
                'start_date' => $request->input('start_date'),
                'end_date' => $request->input('end_date'),
                'days' => $group->days,
                'zone_id' => $group->zone_id,
                'schedule_id' => $group->schedule_id,
                'vehicle_id' => $group->vehicle_id,
                'driver_id' => $group->driver_id,
                'assistants' => $group->assistants->pluck('id')->all(),
                'include_holidays' => $request->boolean('include_holidays'),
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

        return ['ok' => $ok && $rows !== [], 'total' => $total, 'errors' => $rows === [] ? ['Elija al menos un grupo de personal activo.'] : [], 'rows' => $rows];
    }

    /** @param  array{ok: bool, total: int, errors: array<int, string>, rows: array<int, array<string, mixed>>}  $plan */
    private function massPayload(array $plan): array
    {
        return [
            'ok' => $plan['ok'],
            'total' => $plan['total'],
            'errors' => $plan['errors'],
            'groups' => collect($plan['rows'])->map(fn (array $row) => ['id' => $row['group']->id, 'name' => $row['group']->name] + $this->payload($row['result']))->values(),
        ];
    }
}
