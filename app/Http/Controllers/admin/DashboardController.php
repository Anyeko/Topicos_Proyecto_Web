<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Programming;
use App\Models\Schedule;
use App\Models\User;
use App\Models\UserType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Dashboard: el monitoreo de un día (hoy por defecto). Cada programación del día está «completa» si todo su personal (el
 * conductor y los ayudantes) está presente, y entonces la zona puede iniciar su recorrido; si falta alguien está «incompleta».
 * Una persona está presente mientras su última marcación del día sea una entrada: si marcó su salida deja de estarlo. Desde el
 * detalle de una programación se cambia a una persona con «Cambiar», que abre el editor de Programación con ella preseleccionada.
 */
class DashboardController extends Controller
{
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

    /** Detalle de una programación del día: cómo está cada persona de la cuadrilla y el botón para cambiarla (panel lateral). */
    public function show(Programming $programming)
    {
        $programming->load(['staffGroup', 'zone', 'schedule', 'vehicle', 'driver', 'assistants']);
        $future = $this->isFuture($programming->date);

        $presence = Attendance::presenceOn($programming->date, $programming->crew()->pluck('id')->all());

        $crew = $programming->crew()->map(fn (User $person) => [
            'user' => $person,
            'role' => $person->id === $programming->driver_id ? UserType::DRIVER : UserType::ASSISTANT,
            // Una finalizada ya tuvo a todo su personal; en un día futuro todavía no hay asistencias.
            'present' => $programming->isFinished() ? true : ($future ? null : $presence[$person->id]['state'] === 'in'),
            'state' => $programming->isFinished() || $future ? null : $presence[$person->id]['state'],
            'time' => $presence[$person->id]['time'],
            'since' => $presence[$person->id]['since'],
        ]);

        return view('admin.dashboard.detail', ['programming' => $programming, 'crew' => $crew]);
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

        $presence = Attendance::presenceOn($date, $rows->flatMap(fn (Programming $row) => $row->crew()->pluck('id'))->unique()->all());

        $items = $rows->map(function (Programming $row) use ($future, $presence, $date) {
            $finished = $row->isFinished();

            $crew = $row->crew()->map(fn (User $person) => [
                'id' => $person->id,
                'name' => $person->full_name,
                'role' => $person->id === $row->driver_id ? 'driver' : 'assistant',
                // Presente = su última marcación del día es una entrada (si marcó su salida, ya no lo está). Una programación
                // finalizada ya tuvo a todo su personal; en un día futuro todavía no hay asistencias.
                'present' => $finished ? true : ($future ? null : $presence[$person->id]['state'] === 'in'),
                // Qué marcó: in (entrada), out (salida) o none (nada), con la hora de su última marcación.
                'mark' => $finished || $future ? null : ['state' => $presence[$person->id]['state'], 'time' => $presence[$person->id]['time']],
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

    /** Un día posterior a hoy: todavía no puede haber asistencias. */
    private function isFuture(Carbon $date): bool
    {
        return $date->copy()->startOfDay()->gt(now()->startOfDay());
    }
}
