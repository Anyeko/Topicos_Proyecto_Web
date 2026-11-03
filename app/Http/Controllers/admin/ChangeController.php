<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\ChangeBatch;
use App\Models\ChangeReason;
use App\Models\Programming;
use App\Models\ProgrammingChange;
use App\Models\Schedule;
use App\Models\User;
use App\Models\UserType;
use App\Models\Vehicle;
use App\Models\Zone;
use App\Support\ProgrammingChanger;
use App\Support\ProgrammingPlanner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Yajra\DataTables\DataTables;

/**
 * Gestión de cambios: el historial de los cambios de turno, vehículo, conductor y ayudante hechos a las programaciones, y el
 * cambio masivo (el mismo cambio en todas las programaciones de un rango de fechas y, si se elige, de ciertas zonas).
 *
 * Cada cambio es un registro propio de una programación. Eliminarlo revierte la programación a su valor anterior (ver
 * {@see ProgrammingChanger::revert()}); el cambio masivo deja un lote para poder revertirlo de una vez.
 */
class ChangeController extends Controller
{
    use RespondsToCrud;

    /** Tope de programaciones por cambio masivo: cada una se valida con las reglas completas de la programación. */
    public const MAX_AFFECTED = 1000;

    /** Cuántas programaciones se listan en el resumen antes de confirmar. */
    private const PREVIEW_ROWS = 60;

    public function index(Request $request)
    {
        if ($request->ajax()) {
            $request->validate([
                'from' => ['nullable', 'date_format:Y-m-d'],
                'to' => ['nullable', 'date_format:Y-m-d'],
                'type' => ['nullable', Rule::in(array_keys(ProgrammingChange::TYPES))],
            ]);

            $rows = ProgrammingChange::query()->with(['user', 'programming.zone', 'batch'])
                ->where('action', ProgrammingChange::UPDATED)
                ->when($request->filled('from'), fn (Builder $q) => $q->whereDate('created_at', '>=', $request->input('from')))
                ->when($request->filled('to'), fn (Builder $q) => $q->whereDate('created_at', '<=', $request->input('to')));

            if ($request->filled('type')) {
                $rows->where('type', $request->input('type'));
            }

            return DataTables::of($rows)
                ->editColumn('id', fn (ProgrammingChange $change) => '<span class="code-chip">#' . $change->id . '</span>')
                ->editColumn('type', fn (ProgrammingChange $change) => $this->typeBadge($change))
                ->editColumn('created_at', fn (ProgrammingChange $change) => $this->dateCell($change->created_at))
                ->addColumn('programming', fn (ProgrammingChange $change) => $change->programming
                    ? '<span class="when"><b>' . $change->programming->date->format('d/m/Y') . '</b><small>'
                        . e(mb_strtolower($change->programming->date->translatedFormat('l')) . ' · ' . $change->programming->zone->name) . '</small></span>'
                    : '—')
                ->addColumn('before', fn (ProgrammingChange $change) => '<span class="ch-from">' . e($change->item['from'] ?? '—') . '</span>')
                ->addColumn('after', fn (ProgrammingChange $change) => '<b class="ch-to">' . e($change->item['to'] ?? '—') . '</b>')
                ->addColumn('by', fn (ProgrammingChange $change) => '<span class="when"><b>' . e($change->user?->name ?? '—') . '</b><small>'
                    . ($change->batch ? 'Masivo · lote #' . $change->batch->id : 'Individual') . '</small></span>')
                ->addColumn('actions', fn (ProgrammingChange $change) => '<div class="actions">'
                    . '<button type="button" class="btn-icon btn-icon-detail btnDetalle" data-id="' . $change->id . '" title="Ver el detalle del cambio"><i class="bi bi-eye"></i></button>'
                    . ($this->mayOpen('admin.changes.destroy')
                        ? '<form action="' . route('admin.changes.destroy', $change) . '" method="POST" class="frmRevert d-inline">' . csrf_field() . method_field('DELETE')
                            . '<button type="submit" class="btn-icon btn-icon-delete" title="Eliminar el cambio y volver al valor anterior"><i class="bi bi-trash3"></i></button></form>'
                        : '')
                    . '</div>')
                // La búsqueda mira el número del cambio, quién lo hizo y la zona de la programación afectada.
                ->filter(function (Builder $query) use ($request) {
                    $term = trim((string) $request->input('search.value'));

                    if ($term === '') {
                        return;
                    }

                    $query->where(fn (Builder $q) => $q
                        ->when(ctype_digit(ltrim($term, '#')), fn (Builder $inner) => $inner->orWhere('id', (int) ltrim($term, '#')))
                        ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', "%{$term}%")->orWhere('lastname', 'like', "%{$term}%"))
                        ->orWhereHas('programming.zone', fn (Builder $z) => $z->where('name', 'like', "%{$term}%")));
                })
                ->rawColumns(['id', 'type', 'created_at', 'programming', 'before', 'after', 'by', 'actions'])
                ->make(true);
        }

        return view('admin.changes.index', ['types' => ProgrammingChange::TYPES]);
    }

    /** El detalle de un cambio: valores anteriores y nuevos, tipo, quién lo hizo, cuándo y qué programación afectó. */
    public function show(ProgrammingChange $change)
    {
        abort_unless($change->action === ProgrammingChange::UPDATED, 404);

        $change->load(['user', 'batch.user', 'programming.zone', 'programming.schedule', 'programming.vehicle', 'programming.staffGroup']);

        return view('admin.changes.show', ['change' => $change, 'revertible' => ! empty($change->item['from_id']) && ! empty($change->item['to_id'])]);
    }

    /** El formulario del cambio masivo. */
    public function create()
    {
        return view('admin.changes.create', [
            'zones' => Zone::orderBy('name')->get(['id', 'name']),
            'schedules' => Schedule::orderBy('time_start')->get(),
            'vehicles' => Vehicle::orderBy('name')->get(),
            'drivers' => $this->people(UserType::DRIVER),
            'assistants' => $this->people(UserType::ASSISTANT),
            'reasons' => ChangeReason::active()->orderBy('name')->get(['id', 'name', 'description']),
        ]);
    }

    /** Revisa el cambio masivo sin guardar nada: cuántas programaciones se modificarían y cuáles no se pueden. */
    public function validatePreview(Request $request): JsonResponse
    {
        $plan = $this->inspect($request);

        return response()->json($this->preview($plan));
    }

    /** Aplica el cambio masivo a las programaciones que se pueden modificar (el usuario ya vio el resumen y lo confirmó). */
    public function store(Request $request)
    {
        $request->validate(['confirmed' => ['accepted']], ['confirmed.accepted' => 'Confirme que aplicará el cambio a las programaciones del rango.']);

        $plan = $this->inspect($request);

        if ($plan['errors'] !== []) {
            return response()->json(['message' => $plan['errors'][0], 'plan' => $this->preview($plan)], 422);
        }

        $data = $plan['data'];
        $summary = $plan['summary'];
        $applied = 0;
        $blocked = [];
        $batch = null;

        DB::transaction(function () use ($plan, $data, $summary, &$applied, &$blocked, &$batch) {
            $batch = ChangeBatch::create([
                'user_id' => auth()->id(),
                'type' => $data['type'],
                'date_from' => $data['date_from'],
                'date_to' => $data['date_to'],
                'zones' => $summary['zone_names'] ?: null,
                'old_label' => $summary['from'],
                'new_label' => $summary['to'],
                'reason' => $summary['reason'],
                'description' => $data['description'] ?? null,
            ]);

            $changer = new ProgrammingChanger;

            // Se vuelve a evaluar cada programación con lo ya aplicado en esta misma operación (por si dos se afectan entre sí).
            foreach ($plan['programmings'] as $programming) {
                $built = $changer->swap($programming, $data['type'], (int) $data['old_id'], (int) $data['new_id'], (int) $data['reason_id'], $data['description'] ?? null);

                if ($built['result']['errors'] === []) {
                    $changer->apply($programming, $built, ProgrammingChange::MASS, $batch);
                    $applied++;
                } else {
                    $blocked[] = ['label' => $this->label($programming), 'errors' => array_slice($built['result']['errors'], 0, 2)];
                }
            }

            if ($applied === 0) {
                $batch->delete();

                return;
            }

            $batch->update(['affected' => $applied, 'skipped' => count($blocked)]);
        });

        if ($applied === 0) {
            return response()->json([
                'message' => 'No se pudo modificar ninguna programación: ya no cumplen las reglas de disponibilidad.',
                'plan' => $this->preview($this->inspect($request)),
            ], 422);
        }

        $message = 'Cambio masivo aplicado: se modificaron ' . $applied . ' ' . ($applied === 1 ? 'programación' : 'programaciones');

        if ($blocked !== []) {
            $message .= '. No se pudieron modificar ' . count($blocked);
        }

        return response()->json(['message' => $message, 'blocked' => $blocked]);
    }

    /** Elimina un cambio: la programación vuelve al valor anterior y queda constancia en su historial. */
    public function destroy(ProgrammingChange $change)
    {
        abort_unless($change->action === ProgrammingChange::UPDATED, 404);

        $batch = $change->batch;
        $result = (new ProgrammingChanger)->revert($change);

        if (! $result['ok']) {
            return $this->conflict(implode(' ', $result['errors']));
        }

        $this->dropEmptyBatch($batch);

        return $this->ok('Cambio eliminado: la programación volvió a su valor anterior');
    }

    /** Elimina todos los cambios de un cambio masivo (los que se puedan revertir) y avisa de los que no. */
    public function destroyBatch(ChangeBatch $batch)
    {
        $reverted = 0;
        $failed = [];
        $changer = new ProgrammingChanger;

        foreach ($batch->changes()->with('programming.zone')->orderByDesc('id')->get() as $change) {
            $result = $changer->revert($change);

            if ($result['ok']) {
                $reverted++;
            } else {
                $failed[] = ['label' => $change->programming ? $this->label($change->programming) : "Cambio #{$change->id}", 'errors' => array_slice($result['errors'], 0, 2)];
            }
        }

        $this->dropEmptyBatch($batch);

        if ($reverted === 0) {
            return response()->json(['message' => 'No se pudo revertir ninguno de los cambios del lote.', 'failed' => $failed], 409);
        }

        $message = 'Se revirtieron ' . $reverted . ' ' . ($reverted === 1 ? 'cambio' : 'cambios') . ' del cambio masivo';

        if ($failed !== []) {
            $message .= '. No se pudieron revertir ' . count($failed);
        }

        return response()->json(['message' => $message, 'failed' => $failed]);
    }

    // ---- Piezas internas ------------------------------------------------------------------------------------------

    /**
     * Valida lo enviado, busca las programaciones afectadas y evalúa cada una con el planificador. No guarda nada.
     *
     * @return array{errors: array<int, string>, data: array<string, mixed>, summary: array<string, mixed>, programmings: Collection<int, Programming>, rows: array<int, array{programming: Programming, errors: array<int, string>}>, total: int}
     */
    private function inspect(Request $request): array
    {
        $data = $this->validator($request)->validate(); // si algo no es válido responde 422 con los errores por campo
        $summary = $this->summary($data);
        $programmings = $this->candidates($data);

        if ($programmings->isEmpty()) {
            return $this->invalid([
                "No hay programaciones pendientes entre el {$summary['range']} {$summary['which']}"
                . ($summary['zone_names'] ? ' en ' . implode(', ', $summary['zone_names']) : '') . '. Las finalizadas no se modifican.',
            ], $data, $summary);
        }

        if ($programmings->count() > self::MAX_AFFECTED) {
            return $this->invalid([
                "El cambio alcanzaría {$programmings->count()} programaciones y el máximo por operación es " . self::MAX_AFFECTED . '. Acorte el rango de fechas o elija zonas.',
            ], $data, $summary);
        }

        $changer = new ProgrammingChanger;
        $rows = $programmings->map(function (Programming $programming) use ($changer, $data) {
            $built = $changer->swap($programming, $data['type'], (int) $data['old_id'], (int) $data['new_id'], (int) $data['reason_id'], $data['description'] ?? null);

            return ['programming' => $programming, 'errors' => $built['result']['errors']];
        })->all();

        return ['errors' => [], 'data' => $data, 'summary' => $summary, 'programmings' => $programmings, 'rows' => $rows, 'total' => count($rows)];
    }

    /**
     * @param  array<int, string>  $errors
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $summary
     */
    private function invalid(array $errors, array $data = [], array $summary = []): array
    {
        return ['errors' => $errors, 'data' => $data, 'summary' => $summary, 'programmings' => collect(), 'rows' => [], 'total' => 0];
    }

    /** Lo que muestra el resumen antes de confirmar. */
    private function preview(array $plan): array
    {
        $changeable = collect($plan['rows'])->filter(fn (array $row) => $row['errors'] === [])->values();
        $blocked = collect($plan['rows'])->filter(fn (array $row) => $row['errors'] !== [])->values();

        return [
            'ok' => $plan['errors'] === [] && $changeable->isNotEmpty(),
            'errors' => $plan['errors'],
            'summary' => $plan['summary'],
            'total' => $plan['total'],
            'changeable' => $changeable->count(),
            'blocked' => $blocked->count(),
            'items' => $changeable->take(self::PREVIEW_ROWS)->map(fn (array $row) => $this->label($row['programming']))->all(),
            'blocked_items' => $blocked->take(self::PREVIEW_ROWS)->map(fn (array $row) => [
                'label' => $this->label($row['programming']),
                'errors' => array_slice($row['errors'], 0, 2),
            ])->all(),
        ];
    }

    private function validator(Request $request): Validator
    {
        $request->merge(['description' => trim((string) $request->input('description'))]);

        return ValidatorFacade::make($request->all(), [
            'date_from' => ['required', 'date_format:Y-m-d'],
            'date_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'zones' => ['nullable', 'array'],
            'zones.*' => ['integer', 'exists:zones,id'],
            'type' => ['required', Rule::in(array_keys(ProgrammingChange::TYPES))],
            'old_id' => ['required', 'integer'],
            'new_id' => ['required', 'integer', 'different:old_id'],
            'reason_id' => ['required', Rule::exists('changereasons', 'id')->where('status', true)],
            'description' => ['nullable', 'string', 'max:500'],
        ], [
            'date_from.required' => 'Indique la fecha de inicio.',
            'date_to.required' => 'Indique la fecha de fin.',
            'date_to.after_or_equal' => 'La fecha de fin no puede ser anterior a la de inicio.',
            'type.required' => 'Elija el tipo de cambio.',
            'type.in' => 'Elija el tipo de cambio.',
            'old_id.required' => 'Elija lo que se va a reemplazar.',
            'new_id.required' => 'Elija el nuevo valor.',
            'new_id.different' => 'El nuevo valor debe ser distinto del que se reemplaza.',
            'reason_id.required' => 'Elija un motivo predefinido.',
            'reason_id.exists' => 'El motivo elegido no existe o está inactivo.',
            'description.max' => 'El detalle del motivo no puede pasar de 500 caracteres.',
        ])->after(function (Validator $validator) use ($request) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if (Carbon::parse($request->input('date_from'))->diffInDays(Carbon::parse($request->input('date_to'))) >= ProgrammingPlanner::MAX_RANGE_DAYS) {
                $validator->errors()->add('date_to', 'El rango no puede pasar de ' . ProgrammingPlanner::MAX_RANGE_DAYS . ' días.');
            }

            $type = $request->input('type');
            $old = (int) $request->input('old_id');
            $new = (int) $request->input('new_id');

            $found = match ($type) {
                ProgrammingChange::TYPE_SCHEDULE => [Schedule::whereKey($old)->exists(), Schedule::whereKey($new)->exists()],
                ProgrammingChange::TYPE_VEHICLE => [Vehicle::whereKey($old)->exists(), Vehicle::whereKey($new)->exists()],
                default => [
                    User::personnel()->whereKey($old)->whereHas('usertype', fn ($q) => $q->where('name', $this->role($type)))->exists(),
                    User::personnel()->active()->whereKey($new)->whereHas('usertype', fn ($q) => $q->where('name', $this->role($type)))->exists(),
                ],
            };

            if (! $found[0]) {
                $validator->errors()->add('old_id', 'Elija lo que se va a reemplazar.');
            }

            if (! $found[1]) {
                $validator->errors()->add('new_id', 'Elija el nuevo valor.');
            }
        });
    }

    /**
     * Las programaciones pendientes (programadas o reprogramadas) del rango, y de las zonas elegidas, que tienen el valor que
     * se va a reemplazar.
     *
     * @param  array<string, mixed>  $data
     * @return Collection<int, Programming>
     */
    private function candidates(array $data): Collection
    {
        $old = (int) $data['old_id'];

        return Programming::query()->scheduled()
            ->with(['zone', 'schedule', 'vehicle', 'driver', 'assistants'])
            ->whereDate('date', '>=', $data['date_from'])->whereDate('date', '<=', $data['date_to'])
            ->when(! empty($data['zones']), fn (Builder $q) => $q->whereIn('zone_id', $data['zones']))
            ->where(fn (Builder $q) => match ($data['type']) {
                ProgrammingChange::TYPE_SCHEDULE => $q->where('schedule_id', $old),
                ProgrammingChange::TYPE_VEHICLE => $q->where('vehicle_id', $old),
                ProgrammingChange::TYPE_DRIVER => $q->where('driver_id', $old),
                default => $q->whereHas('assistants', fn (Builder $a) => $a->where('users.id', $old)),
            })
            ->orderBy('date')->orderBy('zone_id')->orderBy('id')->get();
    }

    /**
     * Los nombres de lo que se cambia, para el resumen y el lote.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function summary(array $data): array
    {
        $type = $data['type'];
        $old = (int) $data['old_id'];
        $new = (int) $data['new_id'];

        [$from, $to] = match ($type) {
            ProgrammingChange::TYPE_SCHEDULE => [Schedule::find($old)->label, Schedule::find($new)->label],
            ProgrammingChange::TYPE_VEHICLE => [ProgrammingChanger::vehicleLabel(Vehicle::find($old)), ProgrammingChanger::vehicleLabel(Vehicle::find($new))],
            default => [User::find($old)->full_name, User::find($new)->full_name],
        };

        $start = Carbon::parse($data['date_from']);
        $end = Carbon::parse($data['date_to']);

        // Cómo se dice qué programaciones se buscan («que sean del turno X», «en las que Y sea el conductor»...).
        $which = match ($type) {
            ProgrammingChange::TYPE_SCHEDULE => "que sean del turno «{$from}»",
            ProgrammingChange::TYPE_VEHICLE => "que usen el vehículo «{$from}»",
            ProgrammingChange::TYPE_DRIVER => "en las que {$from} sea el conductor",
            default => "en las que {$from} sea ayudante",
        };

        return [
            'type' => $type,
            'type_label' => ProgrammingChange::TYPES[$type],
            'which' => $which,
            'from' => $from,
            'to' => $to,
            'range' => $start->format('d/m/Y') . ' y el ' . $end->format('d/m/Y'),
            'date_from' => $start->format('d/m/Y'),
            'date_to' => $end->format('d/m/Y'),
            'zone_names' => empty($data['zones']) ? [] : Zone::whereIn('id', $data['zones'])->orderBy('name')->pluck('name')->all(),
            'reason' => ChangeReason::find((int) $data['reason_id'])?->name,
            'description' => ($data['description'] ?? '') === '' ? null : $data['description'],
        ];
    }

    /** «lunes 02/11/2026 · Zona Sur · turno Mañana». */
    private function label(Programming $programming): string
    {
        return mb_strtolower($programming->date->translatedFormat('l')) . ' ' . $programming->date->format('d/m/Y') . ' · ' . $programming->zone->name . ' · turno ' . $programming->schedule->name;
    }

    private function typeBadge(ProgrammingChange $change): string
    {
        $type = $change->type ?? 'other';

        return '<span class="change-badge change-' . e($type) . '"><i class="bi bi-arrow-left-right"></i> ' . e($change->type_label) . '</span>';
    }

    /** El tipo de personal que corresponde al tipo de cambio. */
    private function role(string $type): string
    {
        return $type === ProgrammingChange::TYPE_DRIVER ? UserType::DRIVER : UserType::ASSISTANT;
    }

    /** El personal activo de un tipo, por apellido. */
    private function people(string $role): Collection
    {
        return User::query()->personnel()->active()
            ->whereHas('usertype', fn ($q) => $q->where('name', $role))
            ->orderBy('lastname')->orderBy('name')->get();
    }

    /** Si ya no queda ningún cambio del lote, el lote tampoco tiene sentido. */
    private function dropEmptyBatch(?ChangeBatch $batch): void
    {
        if ($batch && ! $batch->changes()->exists()) {
            $batch->delete();
        }
    }
}
