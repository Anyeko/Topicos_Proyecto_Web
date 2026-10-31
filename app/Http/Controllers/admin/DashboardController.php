<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\ChangeReason;
use App\Models\Programming;
use App\Models\Schedule;
use App\Models\User;
use App\Models\UserType;
use App\Support\ProgrammingChanger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Dashboard: el monitoreo de un día (hoy por defecto). Cada programación del día está «completa» si todo su personal (el
 * conductor y los ayudantes) registró asistencia ese día, y entonces la zona puede iniciar su recorrido; si falta alguien está
 * «incompleta». Desde el detalle de una programación incompleta se reemplaza al personal que no asistió por personal que sí
 * asistió y está disponible; el reemplazo es un cambio más del historial de esa programación.
 */
class DashboardController extends Controller
{
    use RespondsToCrud;

    public function index()
    {
        return view('admin.dashboard.index', ['schedules' => Schedule::orderBy('time_start')->get()]);
    }

    /** El tablero de un día (JSON): totales y, por programación, quién asistió y quién falta. */
    public function data(Request $request): JsonResponse
    {
        $data = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'schedule' => ['nullable', 'integer'],
        ]);

        $date = Carbon::parse($data['date'] ?? now()->toDateString())->startOfDay();

        return response()->json($this->board($date, isset($data['schedule']) ? (int) $data['schedule'] : null));
    }

    /** Detalle de una programación del día: quién asistió y, de quien falta, por quién se lo puede reemplazar (panel lateral). */
    public function show(Programming $programming)
    {
        $programming->load(['staffGroup', 'zone', 'schedule', 'vehicle', 'driver', 'assistants']);
        $date = $programming->date;
        $future = $this->isFuture($date);

        $marks = $this->firstMarks($date, $programming->crew()->pluck('id')->all());

        $crew = $programming->crew()->map(fn (User $person) => [
            'user' => $person,
            'role' => $person->id === $programming->driver_id ? UserType::DRIVER : UserType::ASSISTANT,
            'present' => $programming->isFinished() || ($future ? null : isset($marks[$person->id])),
            'time' => $marks[$person->id] ?? null,
        ]);

        $canReplace = ! $programming->isFinished() && ! $future;

        return view('admin.dashboard.detail', [
            'programming' => $programming,
            'crew' => $crew,
            'canReplace' => $canReplace,
            'candidates' => $canReplace
                ? [
                    UserType::DRIVER => $this->candidates($programming, UserType::DRIVER),
                    UserType::ASSISTANT => $this->candidates($programming, UserType::ASSISTANT),
                ]
                : [],
            'reasons' => ChangeReason::active()->orderBy('name')->get(['id', 'name', 'description']),
        ]);
    }

    /**
     * Reemplaza al personal que no asistió. Solo se reemplaza a quien no tiene asistencia ese día, y solo por personal que sí
     * asistió y está libre (contrato, vacaciones y que no salga en otro recorrido: lo valida el mismo planificador de siempre).
     * Cada reemplazo queda en el historial con su motivo, como cualquier otro cambio individual.
     */
    public function replace(Request $request, Programming $programming)
    {
        if ($programming->isFinished()) {
            return $this->conflict('La programación ya está finalizada: no se puede modificar.');
        }

        $programming->load(['driver', 'assistants']);

        if ($this->isFuture($programming->date)) {
            return $this->conflict('Todavía no hay asistencias: la programación es del ' . $programming->date->format('d/m/Y') . '. Para cambiarla con anticipación use «Modificar» en Programación.');
        }

        $replacements = collect($request->input('replacements'))->filter(fn ($row) => is_array($row))->values();

        if ($replacements->isEmpty()) {
            return $this->failed(['Elija a quién reemplaza a cada persona que no asistió.']);
        }

        $date = $programming->date;
        $attended = array_keys($this->firstMarks($date, [
            ...$programming->crew()->pluck('id')->all(),
            ...$replacements->pluck('new_id')->map(fn ($id) => (int) $id)->all(),
        ]));

        $errors = [];

        foreach ($replacements as $position => $row) {
            $n = $position + 1;
            $old = $programming->crew()->firstWhere('id', (int) ($row['old_id'] ?? 0));
            $new = User::find((int) ($row['new_id'] ?? 0));

            if ($old && in_array($old->id, $attended, true)) {
                $errors[] = "Cambio {$n}: {$old->full_name} sí asistió el {$date->format('d/m/Y')}: no se lo puede reemplazar.";
            }

            if ($new && ! in_array($new->id, $attended, true)) {
                $errors[] = "Cambio {$n}: {$new->full_name} no registra asistencia el {$date->format('d/m/Y')}: solo se puede reemplazar por personal que ya asistió.";
            }
        }

        $changer = new ProgrammingChanger;
        $built = $changer->build($programming, $replacements->map(fn (array $row) => [
            'type' => 'staff',
            'old_id' => $row['old_id'] ?? null,
            'new_id' => $row['new_id'] ?? null,
            'reason_id' => $row['reason_id'] ?? null,
            'description' => $row['description'] ?? null,
        ])->all(), requireReasons: true);

        $errors = array_merge($errors, $built['result']['errors']);

        if ($errors !== []) {
            return $this->failed(array_values(array_unique($errors)), $built['result']['suggestions']);
        }

        DB::transaction(fn () => $changer->apply($programming, $built));

        $count = count($built['items']);

        return $this->ok($count === 1
            ? "Se reemplazó a {$built['items'][0]['from']} por {$built['items'][0]['to']}"
            : "Se registraron {$count} reemplazos de personal");
    }

    // ---- Piezas internas ------------------------------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function board(Carbon $date, ?int $scheduleId): array
    {
        $future = $this->isFuture($date);

        $rows = Programming::query()->with(['zone', 'schedule', 'vehicle', 'driver', 'assistants', 'staffGroup'])
            ->whereDate('date', $date->toDateString())
            ->when($scheduleId, fn ($q) => $q->where('schedule_id', $scheduleId))
            ->get()
            ->sortBy([
                fn (Programming $a, Programming $b) => strcmp($a->schedule->time_start, $b->schedule->time_start),
                fn (Programming $a, Programming $b) => strcmp($a->zone->name, $b->zone->name),
            ])->values();

        $marks = $this->firstMarks($date, $rows->flatMap(fn (Programming $row) => $row->crew()->pluck('id'))->unique()->all());

        $items = $rows->map(function (Programming $row) use ($future, $marks, $date) {
            $finished = $row->isFinished();

            $crew = $row->crew()->map(fn (User $person) => [
                'id' => $person->id,
                'name' => $person->full_name,
                'role' => $person->id === $row->driver_id ? 'driver' : 'assistant',
                // Una programación finalizada ya tuvo a todo su personal; en un día futuro todavía no hay asistencias.
                'present' => $finished ? true : ($future ? null : isset($marks[$person->id])),
            ])->values();

            $missing = $crew->filter(fn (array $member) => $member['present'] === false)->count();

            $state = match (true) {
                $finished => 'finished',
                $future => 'pending',
                $missing === 0 => 'complete',
                default => 'incomplete',
            };

            return [
                'id' => $row->id,
                'zone' => $row->zone->name,
                'group' => $row->staffGroup?->name,
                'schedule' => [
                    'id' => $row->schedule_id,
                    'name' => $row->schedule->name,
                    'start' => $row->schedule->time_start_short,
                    'end' => $row->schedule->time_end_short,
                    'timing' => $date->isToday() ? $this->timing($row->schedule) : null,
                ],
                'vehicle' => ['name' => $row->vehicle->name, 'plate' => $row->vehicle->plate],
                'status' => $row->status,
                'status_label' => $row->status_label,
                'state' => $state,
                'crew' => $crew,
                'present' => $crew->filter(fn (array $member) => $member['present'] === true)->count(),
                'total' => $crew->count(),
                'missing' => $missing,
            ];
        });

        return [
            'date' => $date->toDateString(),
            'label' => mb_strtolower($date->translatedFormat('l')) . ' ' . $date->translatedFormat('j \d\e F \d\e Y'),
            'is_today' => $date->isToday(),
            'is_future' => $future,
            'totals' => [
                'programmings' => $items->count(),
                'complete' => $items->whereIn('state', ['complete', 'finished'])->count(),
                'incomplete' => $items->where('state', 'incomplete')->count(),
                'pending' => $items->where('state', 'pending')->count(),
                'missing' => $items->sum('missing'),
            ],
            'items' => $items->all(),
        ];
    }

    /**
     * Cómo va el turno hoy: en curso, por empezar o terminado. Es solo una ayuda para saber a qué zona atender primero.
     *
     * @return array{key: string, text: string}
     */
    private function timing(Schedule $schedule): array
    {
        $now = now()->format('H:i');
        $start = $schedule->time_start_short;
        $end = $schedule->time_end_short;
        $crossesMidnight = $start >= $end;

        if ($now < $start) {
            return ['key' => 'upcoming', 'text' => "Empieza a las {$start}"];
        }

        // Un turno que cruza la medianoche sigue en curso el resto del día; uno normal termina a su hora de fin.
        return $crossesMidnight || $now < $end
            ? ['key' => 'running', 'text' => 'En curso']
            : ['key' => 'over', 'text' => 'Terminó'];
    }

    /**
     * Hora de la primera asistencia (presente) de cada persona ese día; quien no aparece no asistió.
     *
     * @param  array<int, int>  $userIds
     * @return array<int, string> id => H:i
     */
    private function firstMarks(Carbon $date, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return Attendance::query()->present()
            ->whereDate('marked_at', $date->toDateString())->whereIn('user_id', array_unique($userIds))
            ->orderBy('marked_at')->get(['user_id', 'marked_at'])
            ->unique('user_id')
            ->mapWithKeys(fn (Attendance $mark) => [$mark->user_id => $mark->marked_at->format('H:i')])
            ->all();
    }

    /**
     * Personal del tipo indicado por el que se puede reemplazar a alguien de la programación: ya asistió ese día, tiene
     * contrato vigente, no está de vacaciones y no sale en otro recorrido ese día.
     *
     * @return Collection<int, User>
     */
    private function candidates(Programming $programming, string $role): Collection
    {
        $date = $programming->date;

        $otherIds = Programming::query()->whereDate('date', $date->toDateString())->whereKeyNot($programming->id)->get(['id', 'driver_id']);
        $busy = $otherIds->pluck('driver_id')
            ->merge(DB::table('programmingassistants')->whereIn('programming_id', $otherIds->pluck('id'))->pluck('user_id'))
            ->merge($programming->crew()->pluck('id'))
            ->unique()->values()->all();

        return User::query()->personnel()->active()
            ->whereHas('usertype', fn ($q) => $q->where('name', $role))
            ->attendedOn($date)->availableOn($date)
            ->whereNotIn('id', $busy)
            ->orderBy('lastname')->orderBy('name')->get();
    }

    /** Un día posterior a hoy: todavía no puede haber asistencias. */
    private function isFuture(Carbon $date): bool
    {
        return $date->copy()->startOfDay()->gt(now()->startOfDay());
    }

    /**
     * @param  array<int, string>  $errors
     * @param  array<int, string>  $suggestions
     */
    private function failed(array $errors, array $suggestions = []): JsonResponse
    {
        return response()->json([
            'message' => 'Hay errores que corregir',
            'plan' => ['ok' => false, 'count' => 0, 'skipped' => [], 'errors' => $errors, 'suggestions' => $suggestions, 'warnings' => []],
        ], 422);
    }
}
