<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Schedule;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\DataTables;

/**
 * Asistencias registradas por el administrador. El turno y el tipo (entrada o salida) los calcula
 * el sistema: el turno según la hora y el tipo según el orden de las marcaciones de la persona.
 */
class AttendanceController extends Controller
{
    use RespondsToCrud;

    public function index(Request $request)
    {
        if ($request->ajax()) {
            $request->validate([
                'from' => ['nullable', 'date_format:Y-m-d'],
                'to' => ['nullable', 'date_format:Y-m-d'],
            ]);

            $attendances = Attendance::query()->with(['user.usertype', 'schedule'])
                ->when($request->filled('from'), fn (Builder $q) => $q->whereDate('marked_at', '>=', $request->input('from')))
                ->when($request->filled('to'), fn (Builder $q) => $q->whereDate('marked_at', '<=', $request->input('to')))
                ->when(filled(trim((string) $request->input('person'))), fn (Builder $q) => $q->whereHas(
                    'user', fn (Builder $user) => $user->search((string) $request->input('person'))));

            $table = DataTables::of($attendances)
                ->addColumn('dni', fn (Attendance $attendance) => $attendance->user->dni)
                ->addColumn('person', fn (Attendance $attendance) => '<div class="person-cell">'
                    . '<img src="' . e($attendance->user->photo_url) . '" class="avatar-thumb" alt="">'
                    . '<span class="fw-semibold">' . e($attendance->user->full_name) . '</span></div>')
                ->editColumn('marked_at', fn (Attendance $attendance) => $this->dateCell($attendance->marked_at))
                ->editColumn('type', fn (Attendance $attendance) => match ($attendance->type) {
                    Attendance::IN => '<span class="pill pill-in">Entrada</span>',
                    Attendance::OUT => '<span class="pill pill-out">Salida</span>',
                    default => '—',
                })
                ->editColumn('status', fn (Attendance $attendance) => $attendance->status === Attendance::PRESENT
                    ? '<span class="status status-ok">Presente</span>'
                    : '<span class="status status-bad">Ausente</span>')
                ->addColumn('schedule', fn (Attendance $attendance) => $attendance->schedule
                    ? '<span class="pill pill-muted">' . e($attendance->schedule->name) . '</span>'
                    : '—')
                ->editColumn('notes', fn (Attendance $attendance) => filled($attendance->notes)
                    ? Str::limit($attendance->notes, 70)
                    : '—')
                ->orderColumn('person', fn (Builder $query, string $dir) => $query->orderBy(
                    User::select('lastname')->whereColumn('users.id', 'attendances.user_id'), $dir))
                ->orderColumn('dni', fn (Builder $query, string $dir) => $query->orderBy(
                    User::select('dni')->whereColumn('users.id', 'attendances.user_id'), $dir))
                ->orderColumn('schedule', fn (Builder $query, string $dir) => $query->orderBy(
                    Schedule::select('name')->whereColumn('schedules.id', 'attendances.schedule_id'), $dir));

            return $this->withActionColumns(
                $table, 'admin.attendances', ['person', 'marked_at', 'type', 'status', 'schedule']
            )->make(true);
        }

        return view('admin.attendances.index');
    }

    /**
     * Datos que el formulario muestra al elegir persona, fecha y hora: ficha de la persona, sus
     * registros del día y el turno y el tipo que se asignarán.
     */
    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'ignore' => ['nullable', 'integer'],
        ]);

        $user = User::with('usertype')->personnel()->findOrFail($data['user_id']);
        $at = $this->moment($data['date'], $data['time']);
        $ignore = isset($data['ignore']) ? (int) $data['ignore'] : null;

        $marks = Attendance::query()
            ->where('user_id', $user->id)
            ->whereDate('marked_at', $at->toDateString())
            ->when($ignore, fn (Builder $q) => $q->whereKeyNot($ignore))
            ->orderBy('marked_at')->get();

        $type = Attendance::resolveType($user->id, $at, $ignore);
        $open = $type === Attendance::OUT ? Attendance::previousMark($user->id, $at, $ignore) : null;

        $contract = $user->contractOn($at);

        return response()->json([
            'person' => [
                'name' => $user->full_name,
                'dni' => $user->dni,
                'email' => $user->email,
                'phone' => $user->phone,
                'position' => $user->usertype?->name,
                'photo' => $user->photo_url,
            ],
            'contract' => $contract ? $contract->type_label . ' · ' . $contract->period_label : null,
            'marks' => $marks->map(fn (Attendance $mark) => [
                'time' => $mark->marked_at->format('H:i'),
                'type' => $mark->type_label,
                'status' => ucfirst($mark->status),
            ]),
            'type' => $type,
            'type_label' => $type === Attendance::OUT ? 'Salida' : 'Entrada',
            'hint' => match (true) {
                $open !== null => 'Tiene una entrada abierta desde las ' . $open->marked_at->format('H:i')
                    . ': este registro será SALIDA.',
                $marks->where('status', Attendance::PRESENT)->where('marked_at', '<', $at)->isEmpty()
                    => 'Primer registro del día: será ENTRADA.',
                default => 'La marcación anterior ya fue una salida: este registro será ENTRADA.',
            },
            'schedule' => Schedule::forTime($at)?->label,
        ]);
    }

    public function create()
    {
        return view('admin.attendances.create');
    }

    public function store(Request $request)
    {
        [$data, $at] = $this->validated($request);

        $attendance = Attendance::create($this->payload($data['user_id'], $at, $data) + [
            'user_id' => $data['user_id'],
            'source' => Attendance::SOURCE_ADMIN,
        ]);

        // Una marcación con fecha pasada puede cambiar el tipo de las que le siguen.
        Attendance::resequence($attendance->user_id, $at);

        return $this->ok('Asistencia registrada');
    }

    public function edit(Attendance $attendance)
    {
        return view('admin.attendances.edit', compact('attendance'));
    }

    public function update(Request $request, Attendance $attendance)
    {
        [$data, $at] = $this->validated($request, $attendance);

        $previousAt = $attendance->marked_at;

        $attendance->update($this->payload($attendance->user_id, $at, $data, $attendance->id));

        Attendance::resequence($attendance->user_id, $at->lt($previousAt) ? $at : $previousAt);

        return $this->ok('Asistencia actualizada');
    }

    public function destroy(Attendance $attendance)
    {
        $attendance->delete();

        // Al quitar una marcación equivocada, las siguientes vuelven a alternar entrada y salida.
        Attendance::resequence($attendance->user_id, $attendance->marked_at);

        return $this->ok('Asistencia eliminada');
    }

    /** @return array{0: array<string, mixed>, 1: Carbon} datos validados y el instante de la marcación */
    private function validated(Request $request, ?Attendance $attendance = null): array
    {
        $rules = [
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'status' => ['required', Rule::in([Attendance::PRESENT, Attendance::ABSENT])],
            'notes' => ['nullable', 'string', 'max:500'],
        ];

        // La persona solo se elige al registrar: solo personal activo.
        if (! $attendance) {
            $rules['user_id'] = [
                'required',
                Rule::exists('users', 'id')->where(fn ($q) => $q->whereNotNull('usertype_id')->where('status', true)),
            ];
        }

        $data = $request->validate($rules, $this->messages());
        $at = $this->moment($data['date'], $data['time']);

        $this->assertMomentAllowed($at, $attendance?->user_id ?? (int) $data['user_id'], $attendance);

        return [$data, $at];
    }

    /**
     * Validación en vivo: el formulario la consulta mientras se escribe la fecha o la hora para avisar
     * de inmediato (sin guardar). Solo revisa lo que ya se escribió.
     */
    public function check(Request $request, ?Attendance $attendance = null): JsonResponse
    {
        $data = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'time' => ['nullable', 'date_format:H:i'],
            'user_id' => ['nullable', 'integer'],
        ], $this->messages());

        if (! empty($data['date']) && ! empty($data['time'])) {
            $this->assertMomentAllowed(
                $this->moment($data['date'], $data['time']), $attendance?->user_id ?? ($data['user_id'] ?? null), $attendance
            );
        }

        return response()->json(['message' => 'Fecha y hora válidas']);
    }

    private function messages(): array
    {
        return [
            'date.required' => 'Indique la fecha de la asistencia.',
            'time.required' => 'Indique la hora de la asistencia.',
        ];
    }

    /**
     * Reglas de negocio del instante: no puede ser futuro, la persona debe tener un contrato vigente y en curso ese día, y no
     * puede repetir un registro de la misma persona en ese minuto.
     */
    private function assertMomentAllowed(Carbon $at, ?int $userId, ?Attendance $attendance): void
    {
        if ($at->gt(now())) {
            // Si el día ya es futuro el aviso va en la fecha; si es hoy pero más tarde que ahora, en la hora.
            $field = $at->toDateString() > now()->toDateString() ? 'date' : 'time';

            throw ValidationException::withMessages([$field => 'No se puede registrar una asistencia con fecha u hora futura.']);
        }

        // Solo se registra asistencia (presente o ausente) al personal con contrato activo que cubra ese día. El aviso va en la
        // fecha: es la fecha la que lo decide, y así también aparece al editar un registro (donde la persona no se puede cambiar).
        $user = $userId ? User::personnel()->find($userId) : null;

        if ($user && ! $user->contractOn($at)) {
            throw ValidationException::withMessages([
                'date' => "No se puede registrar la asistencia: {$user->full_name} no tiene un contrato vigente el {$at->format('d/m/Y')}.",
            ]);
        }

        $duplicated = $userId && Attendance::query()
            ->where('user_id', $userId)
            ->whereBetween('marked_at', [$at, $at->copy()->endOfMinute()])
            ->when($attendance, fn (Builder $q) => $q->whereKeyNot($attendance->id))
            ->exists();

        if ($duplicated) {
            throw ValidationException::withMessages(['time' => 'Esta persona ya tiene un registro a las ' . $at->format('H:i') . '.']);
        }
    }

    /** Campos calculados por el sistema: turno según la hora y tipo según el orden de las marcaciones. */
    private function payload(int $userId, CarbonInterface $at, array $data, ?int $ignoreId = null): array
    {
        return [
            'marked_at' => $at,
            'status' => $data['status'],
            'notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null,
            'schedule_id' => Schedule::forTime($at)?->id,
            'type' => $data['status'] === Attendance::PRESENT ? Attendance::resolveType($userId, $at, $ignoreId) : null,
        ];
    }

    private function moment(string $date, string $time): Carbon
    {
        return Carbon::createFromFormat('!Y-m-d H:i', "{$date} {$time}");
    }
}
