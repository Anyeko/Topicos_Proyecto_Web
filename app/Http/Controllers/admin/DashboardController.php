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
 * Una persona está presente mientras su última marcación del día sea una entrada: si marcó su salida deja de estarlo. Solo valen
 * las marcaciones desde 30 minutos antes de que empiece el turno de la programación ({@see Attendance::EARLY_MINUTES}): quien marcó
 * a las 13:00 no está presente para un turno de las 18:00. Mientras el
 * turno de una programación no empieza (un día futuro, u hoy antes de su hora de inicio) nadie cuenta como falta: queda «por
 * iniciar», y solo se marca como presente a quien ya llegó. Desde el
 * detalle de una programación se cambia a una persona con «Cambiar», que abre el editor de Programación con ella preseleccionada,
 * y se registra su asistencia con «Marcar» (atajo de Asistencias, que pide el permiso de crearlas).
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
        $finished = $programming->isFinished();
        $future = $this->isFuture($programming->date);
        $notStarted = $this->notStarted($programming->date, $programming->schedule);

        $presence = Attendance::presenceOn($programming->date, $programming->crew()->pluck('id')->all(), $programming->schedule);

        $crew = $programming->crew()->map(fn (User $person) => [
            'user' => $person,
            'role' => $person->id === $programming->driver_id ? UserType::DRIVER : UserType::ASSISTANT,
            'present' => $this->presentOf($finished, $future, $notStarted, $presence[$person->id]['state']),
            // Antes de que empiece el turno, quien aún no marcó no está «sin asistencia»: todavía no se espera que haya llegado.
            'state' => $finished || $future || ($notStarted && $presence[$person->id]['state'] === 'none') ? null : $presence[$person->id]['state'],
            'time' => $presence[$person->id]['time'],
            'since' => $presence[$person->id]['since'],
        ]);

        // El atajo «Marcar» solo aparece hoy, con el turno ya habilitado (desde 30 min antes de su inicio) y sin finalizar.
        $opensAt = $programming->schedule->attendanceOpensAt($programming->date);
        $canMark = ! $finished && $programming->date->isToday() && now()->gte($opensAt);

        return view('admin.dashboard.detail', [
            'programming' => $programming,
            'crew' => $crew->map(fn (array $member) => $member + [
                // Lo que registraría el atajo para esta persona ahora mismo: su entrada o, si ya está presente, su salida.
                'next' => $canMark ? Attendance::resolveType($member['user']->id, now()) : null,
            ]),
            'future' => $future,
            'notStarted' => $notStarted,
            'canMark' => $canMark,
            'markOpensAt' => $opensAt,
        ]);
    }

    /**
     * Atajo de «Asistencias» desde el detalle de una programación: registra la marcación de ahora de una persona de la cuadrilla
     * (su entrada o, si ya está presente, su salida) o, sin indicar persona, la entrada de todos los que aún no están presentes.
     * Solo se marca la asistencia de hoy, con el turno ya habilitado y sin finalizar; la persona necesita un contrato vigente. El
     * turno de la marcación es el de la programación y el tipo lo decide el mismo orden de marcaciones de siempre.
     */
    public function mark(Request $request, Programming $programming): JsonResponse
    {
        $data = $request->validate(['user_id' => ['nullable', 'integer']]);
        $programming->load(['schedule', 'driver', 'assistants']);

        $opensAt = $programming->schedule->attendanceOpensAt($programming->date);

        $refusal = match (true) {
            $programming->isFinished() => 'La programación ya está finalizada.',
            ! $programming->date->isToday() => 'Desde el dashboard solo se marca la asistencia de hoy. Para otro día use Asistencias.',
            now()->lt($opensAt) => 'La asistencia de este turno se puede marcar desde las ' . $opensAt->format('H:i') . '.',
            default => null,
        };

        if ($refusal) {
            return response()->json(['message' => $refusal], 422);
        }

        $crew = $programming->crew();
        $at = now();

        if (isset($data['user_id'])) {
            $person = $crew->firstWhere('id', (int) $data['user_id']);

            if (! $person) {
                return response()->json(['message' => 'Esa persona no está en el personal de esta programación.'], 422);
            }

            $targets = collect([$person]);
        } else {
            $presence = Attendance::presenceOn($programming->date, $crew->pluck('id')->all(), $programming->schedule);
            $targets = $crew->filter(fn (User $person) => $presence[$person->id]['state'] !== 'in')->values();

            if ($targets->isEmpty()) {
                return response()->json(['message' => 'Todo el personal ya está presente.'], 422);
            }
        }

        $done = collect();
        $skipped = collect();

        foreach ($targets as $person) {
            if (! $person->contractOn($at)) {
                $skipped->push("{$person->full_name} no tiene un contrato vigente hoy");
            } elseif (Attendance::query()->where('user_id', $person->id)
                ->whereBetween('marked_at', [$at->copy()->startOfMinute(), $at->copy()->endOfMinute()])->exists()) {
                // También evita el doble clic: la segunda marcación del mismo minuto sería una salida.
                $skipped->push("{$person->full_name} ya tiene un registro a las {$at->format('H:i')}");
            } else {
                $type = Attendance::resolveType($person->id, $at);

                Attendance::create([
                    'user_id' => $person->id,
                    'schedule_id' => $programming->schedule_id,
                    'marked_at' => $at,
                    'type' => $type,
                    'status' => Attendance::PRESENT,
                    'notes' => 'Registrada desde el dashboard.',
                    'source' => Attendance::SOURCE_ADMIN,
                ]);

                $done->push([$person->full_name, $type]);
            }
        }

        if ($done->isEmpty()) {
            return response()->json(['message' => 'No se registró ninguna asistencia: ' . $skipped->implode('; ') . '.'], 422);
        }

        $entries = $done->where(1, Attendance::IN)->pluck(0);
        $exits = $done->where(1, Attendance::OUT)->pluck(0);

        $message = collect([
            $entries->isNotEmpty() ? ($entries->count() === 1 ? 'Entrada registrada: ' : 'Entradas registradas: ') . $entries->implode(', ') . '.' : null,
            $exits->isNotEmpty() ? ($exits->count() === 1 ? 'Salida registrada: ' : 'Salidas registradas: ') . $exits->implode(', ') . '.' : null,
        ])->filter()->implode(' ');

        return response()->json(['message' => $message, 'warnings' => $skipped->values()]);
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

        $items = $rows->map(function (Programming $row) use ($future, $date) {
            // La asistencia se lee por programación: solo valen las marcaciones desde 30 min antes del inicio de su turno.
            $presence = Attendance::presenceOn($date, $row->crew()->pluck('id')->all(), $row->schedule);
            $finished = $row->isFinished();
            // Hoy, un turno que todavía no llega a su hora de inicio se trata como un día futuro: nadie cuenta como falta.
            $notStarted = $this->notStarted($date, $row->schedule);

            $crew = $row->crew()->map(fn (User $person) => [
                'id' => $person->id,
                'name' => $person->full_name,
                'role' => $person->id === $row->driver_id ? 'driver' : 'assistant',
                // Presente = su última marcación del día es una entrada (si marcó su salida, ya no lo está). Una programación
                // finalizada ya tuvo a todo su personal; si el turno aún no empieza, quien no marcó queda «sin saber» (null).
                'present' => $this->presentOf($finished, $future, $notStarted, $presence[$person->id]['state']),
                // Qué marcó: in (entrada), out (salida) o none (nada), con la hora de su última marcación.
                'mark' => $finished || $future ? null : ['state' => $presence[$person->id]['state'], 'time' => $presence[$person->id]['time']],
            ])->values();

            $missing = $crew->filter(fn (array $member) => $member['present'] === false)->count();

            $state = match (true) {
                $finished => 'finished',
                $future => 'pending',
                $missing > 0 => 'incomplete',
                // Turno por empezar con alguien que aún no llega: se espera, no es falta. Si todos ya marcaron, está completa.
                $crew->contains(fn (array $member) => $member['present'] === null) => 'pending',
                default => 'complete',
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

    /** El turno aún no empieza: un día posterior a hoy, o hoy pero antes de la hora de inicio de su turno. */
    private function notStarted(Carbon $date, Schedule $schedule): bool
    {
        return $this->isFuture($date) || ($date->isToday() && $this->timing($schedule)['key'] === 'upcoming');
    }

    /**
     * Si una persona cuenta como presente: true / false, o null cuando todavía no se sabe. Gana su última marcación (una entrada
     * la deja presente, aunque llegue antes de tiempo); si no, una programación finalizada ya tuvo a todo su personal, y mientras
     * el turno no empieza quien no marcó queda en null en lugar de contar como falta.
     */
    private function presentOf(bool $finished, bool $future, bool $notStarted, string $markState): ?bool
    {
        return match (true) {
            $finished => true,
            $future => null,
            $markState === 'in' => true,
            $notStarted => null,
            default => false,
        };
    }
}
