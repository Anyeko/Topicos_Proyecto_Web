<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Vacation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Yajra\DataTables\DataTables;

/**
 * Solicitudes de vacaciones del personal. Nacen pendientes; solo las pendientes se editan, se eliminan,
 * se aprueban o se rechazan. Al aprobar se descuentan los días del año y la persona deja de estar disponible
 * para la programación en esas fechas.
 */
class VacationController extends Controller
{
    use RespondsToCrud;

    public function index(Request $request)
    {
        if ($request->ajax()) {
            $remaining = []; // días restantes por persona y año, para no repetir la consulta en cada fila

            $table = DataTables::of(Vacation::query()->with('user'))
                ->addColumn('dni', fn (Vacation $vacation) => $vacation->user->dni)
                ->addColumn('person', fn (Vacation $vacation) => '<div class="person-cell">'
                    . '<img src="' . e($vacation->user->photo_url) . '" class="avatar-thumb" alt="">'
                    . '<span class="fw-semibold">' . e($vacation->user->full_name) . '</span></div>')
                ->editColumn('start_date', fn (Vacation $vacation) => $vacation->start_date->format('d/m/Y'))
                ->editColumn('end_date', fn (Vacation $vacation) => $vacation->end_date->format('d/m/Y'))
                ->editColumn('days', fn (Vacation $vacation) => '<span class="days-chip">' . $vacation->days . '</span>')
                ->editColumn('status', fn (Vacation $vacation) => $this->statusCell($vacation))
                ->addColumn('remaining', function (Vacation $vacation) use (&$remaining) {
                    $key = $vacation->user_id . '-' . $vacation->start_date->year;
                    $remaining[$key] ??= Vacation::daysAvailable($vacation->user_id, $vacation->start_date->year);

                    return '<span class="days-chip days-chip-muted" title="Días que le quedan en ' . $vacation->start_date->year . '">'
                        . $remaining[$key] . '</span>';
                })
                ->editColumn('notes', fn (Vacation $vacation) => filled($vacation->notes) ? $vacation->notes : '—')
                ->addColumn('actions', fn (Vacation $vacation) => $this->actionsCell($vacation))
                ->filterColumn('person', fn (Builder $query, string $keyword) => $query->whereHas(
                    'user', fn (Builder $user) => $user->search($keyword)))
                ->orderColumn('person', fn (Builder $query, string $dir) => $query->orderBy(
                    User::select('lastname')->whereColumn('users.id', 'vacations.user_id'), $dir))
                ->orderColumn('dni', fn (Builder $query, string $dir) => $query->orderBy(
                    User::select('dni')->whereColumn('users.id', 'vacations.user_id'), $dir));

            return $this->withDateColumns($table)
                ->rawColumns(['person', 'days', 'status', 'remaining', 'actions', 'created_at', 'updated_at'])
                ->make(true);
        }

        return view('admin.vacations.index');
    }

    /** Datos que el formulario muestra al elegir persona y fecha: contrato, días del año y solicitudes de ese año. */
    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'ignore' => ['nullable', 'integer'],
        ]);

        $user = User::with('usertype')->personnel()->findOrFail($data['user_id']);
        $on = filled($data['start_date'] ?? null) ? Carbon::parse($data['start_date'])->startOfDay() : now()->startOfDay();
        $year = $on->year;
        $contract = $user->contractOn($on);

        $requests = Vacation::query()->blocking()
            ->where('user_id', $user->id)
            ->whereYear('start_date', $year)
            ->when(! empty($data['ignore']), fn (Builder $q) => $q->whereKeyNot((int) $data['ignore']))
            ->orderBy('start_date')->get();

        return response()->json([
            'person' => ['name' => $user->full_name, 'dni' => $user->dni, 'position' => $user->usertype?->name, 'photo' => $user->photo_url],
            'contract' => $contract?->type_label,
            'entitled' => Vacation::entitlingContract($user->id, $on) !== null,
            'year' => $year,
            'yearly' => Vacation::YEARLY_DAYS,
            'taken' => Vacation::daysTaken($user->id, $year),
            'available' => Vacation::daysAvailable($user->id, $year),
            'requests' => $requests->map(fn (Vacation $v) => [
                'period' => $v->period_label,
                'days' => $v->days,
                'status' => $v->status,
                'label' => $v->status_label,
            ]),
        ]);
    }

    /** Validación en vivo: avisa de los errores mientras se llena el formulario, sin guardar. */
    public function check(Request $request, ?Vacation $vacation = null): JsonResponse
    {
        $this->validator($request, $vacation, strict: false)->validate();

        return response()->json(['message' => 'Datos válidos']);
    }

    public function create()
    {
        return view('admin.vacations.create');
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        Vacation::create($data + ['status' => Vacation::PENDING]);

        return $this->ok('Solicitud de vacaciones registrada: queda pendiente de aprobación');
    }

    public function edit(Vacation $vacation)
    {
        if (! $vacation->isPending()) {
            return $this->conflict('Solo las solicitudes pendientes se pueden editar.');
        }

        return view('admin.vacations.edit', compact('vacation'));
    }

    public function update(Request $request, Vacation $vacation)
    {
        if (! $vacation->isPending()) {
            return $this->conflict('Solo las solicitudes pendientes se pueden editar.');
        }

        // La persona no cambia: para otra persona se registra una solicitud nueva.
        $vacation->update(collect($this->validated($request, $vacation))->except('user_id')->all());

        return $this->ok('Solicitud actualizada');
    }

    public function destroy(Vacation $vacation)
    {
        if (! $vacation->isPending()) {
            return $this->conflict('Solo las solicitudes pendientes se pueden eliminar.');
        }

        $vacation->delete();

        return $this->ok('Solicitud eliminada');
    }

    /** Aprueba la solicitud: se descuentan sus días del año de la persona. */
    public function approve(Vacation $vacation)
    {
        if (! $vacation->isPending()) {
            return $this->conflict('Solo se pueden aprobar las solicitudes pendientes.');
        }

        $year = $vacation->start_date->year;

        if (! Vacation::entitlingContract($vacation->user_id, $vacation->start_date)) {
            return $this->conflict('No se puede aprobar: la persona ya no tiene un contrato nombrado o permanente vigente en esas fechas.');
        }

        $available = Vacation::daysAvailable($vacation->user_id, $year);

        if ($vacation->days > $available) {
            return $this->conflict("No se puede aprobar: la persona solo tiene {$available} días disponibles en {$year} y la solicitud es de {$vacation->days}.");
        }

        $vacation->update(['status' => Vacation::APPROVED]);

        return $this->ok("Vacaciones aprobadas: se descontaron {$vacation->days} días de {$year} (le quedan " . ($available - $vacation->days) . ')');
    }

    /** Rechaza la solicitud: no se descuenta ningún día. */
    public function reject(Vacation $vacation)
    {
        if (! $vacation->isPending()) {
            return $this->conflict('Solo se pueden rechazar las solicitudes pendientes.');
        }

        $vacation->update(['status' => Vacation::REJECTED]);

        return $this->ok('Solicitud rechazada: no se descontó ningún día');
    }

    /** @return array{user_id: int|null, start_date: string, end_date: string, days: int, notes: string|null} */
    private function validated(Request $request, ?Vacation $vacation = null): array
    {
        $data = $this->validator($request, $vacation, strict: true)->validate();
        $days = (int) $data['days'];

        return [
            'user_id' => $data['user_id'] ?? $vacation?->user_id,
            'start_date' => $data['start_date'],
            // La fecha de fin no se escribe: se calcula (inicio + días - 1) para que nunca contradiga los días.
            'end_date' => Vacation::endDateFor(Carbon::parse($data['start_date']), $days)->toDateString(),
            'days' => $days,
            'notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null,
        ];
    }

    /** Validador compartido por guardar (estricto) y por la validación en vivo (solo lo ya escrito). */
    private function validator(Request $request, ?Vacation $vacation, bool $strict): Validator
    {
        $presence = $strict ? 'required' : 'nullable';

        $rules = [
            'start_date' => [$presence, 'date'],
            'days' => [$presence, 'integer', 'min:1', 'max:' . Vacation::YEARLY_DAYS],
            'notes' => ['nullable', 'string', 'max:500'],
        ];

        // La persona solo se elige al registrar: solo personal activo (no cuentas del sistema ni personal dado de baja).
        if (! $vacation) {
            $rules['user_id'] = [
                $presence,
                Rule::exists('users', 'id')->where(fn ($q) => $q->whereNotNull('usertype_id')->where('status', true)),
            ];
        }

        return ValidatorFacade::make($request->all(), $rules, [
            'start_date.required' => 'Indique la fecha de inicio de las vacaciones.',
            'days.required' => 'Indique cuántos días de vacaciones solicita.',
        ])->after(fn (Validator $validator) => $this->checkRules($validator, $request, $vacation));
    }

    /**
     * Reglas de negocio, en este orden (cada etapa solo se revisa si la anterior está bien):
     *  1. la persona tiene derecho a vacaciones (contrato nombrado o permanente vigente);
     *  2. la fecha de inicio no cae dentro de otra solicitud pendiente o aprobada;
     *  3. los días: mismo año, no más de los disponibles y sin cruzarse con otra solicitud.
     */
    private function checkRules(Validator $validator, Request $request, ?Vacation $vacation): void
    {
        $errors = $validator->errors();
        $userId = $vacation?->user_id ?? ((int) $request->input('user_id') ?: null);

        if (! $userId || $errors->has('user_id')) {
            return; // sin una persona válida no hay con qué comparar
        }

        $start = $errors->has('start_date') || ! $request->filled('start_date')
            ? null
            : Carbon::parse($request->input('start_date'))->startOfDay();

        // 1) Derecho a vacaciones (si todavía no hay fecha de inicio se mira el contrato de hoy).
        $on = $start ?? now()->startOfDay();

        if (! Vacation::entitlingContract($userId, $on)) {
            $contract = User::find($userId)?->contractOn($on);

            $errors->add('user_id', ($contract
                ? 'La persona tiene un contrato ' . mb_strtolower($contract->type_label) . '. '
                : 'La persona no tiene un contrato vigente en esa fecha. ')
                . 'Solo el personal nombrado o con contrato permanente puede solicitar vacaciones.');

            return;
        }

        if (! $start) {
            return;
        }

        // 2) La fecha de inicio manda: si falla, ningún número de días lo arregla.
        if ($other = Vacation::overlapping($userId, $start, $start, $vacation?->id)->first()) {
            $errors->add('start_date', 'La fecha de inicio cae dentro de otra solicitud ' . mb_strtolower($other->status_label)
                . ' de la persona (' . $other->period_label . '). No se pueden solicitar vacaciones en fechas que coincidan con otras solicitudes.');
            $errors->forget('days');

            return;
        }

        if ($errors->has('days') || ! $request->filled('days')) {
            return;
        }

        // 3) Días solicitados.
        $days = (int) $request->input('days');
        $end = Vacation::endDateFor($start, $days);

        if ($end->year !== $start->year) {
            $errors->add('days', "Las vacaciones deben terminar dentro del mismo año: con {$days} días terminarían el "
                . $end->format('d/m/Y') . '. Reduzca los días o adelante la fecha de inicio.');

            return;
        }

        $available = Vacation::daysAvailable($userId, $start->year);

        if ($days > $available) {
            $errors->add('days', "La persona solo tiene {$available} días disponibles en {$start->year} "
                . '(' . Vacation::daysTaken($userId, $start->year) . ' ya aprobados de ' . Vacation::YEARLY_DAYS . ').');

            return;
        }

        if ($clash = Vacation::overlapping($userId, $start, $end, $vacation?->id)->first()) {
            $errors->add('days', "Con {$days} días las vacaciones se cruzan con otra solicitud " . mb_strtolower($clash->status_label)
                . ' (' . $clash->period_label . '). Reduzca los días.');
        }
    }

    private function statusCell(Vacation $vacation): string
    {
        $class = match ($vacation->status) {
            Vacation::APPROVED => 'status-ok',
            Vacation::REJECTED => 'status-bad',
            default => 'status-warn',
        };

        return '<span class="status ' . $class . '">' . e($vacation->status_label) . '</span>';
    }

    /** Pendiente: aprobar, rechazar, editar y eliminar. Cerrada (aprobada o rechazada): ya no se modifica. */
    private function actionsCell(Vacation $vacation): string
    {
        if (! $vacation->isPending()) {
            return '<div class="actions"><span class="btn-icon btn-icon-locked" title="Solicitud cerrada: ya no se puede modificar">'
                . '<i class="bi bi-lock"></i></span></div>';
        }

        $decide = $this->mayOpen('admin.vacations.approve');

        return '<div class="actions">'
            . ($decide ? $this->decisionForm(route('admin.vacations.approve', $vacation->id), 'approve', 'Aprobar', 'bi-check-lg', 'btn-icon-ok') : '')
            . ($decide ? $this->decisionForm(route('admin.vacations.reject', $vacation->id), 'reject', 'Rechazar', 'bi-x-lg', 'btn-icon-reject') : '')
            . ($this->mayOpen('admin.vacations.edit')
                ? '<button type="button" class="btn-icon btn-icon-edit btnEditar" data-id="' . $vacation->id . '" title="Editar">'
                    . '<i class="bi bi-pencil"></i></button>'
                : '')
            . ($this->mayOpen('admin.vacations.destroy') ? $this->deleteForm(route('admin.vacations.destroy', $vacation->id)) : '')
            . '</div>';
    }

    /** Botón de aprobar o rechazar; el JS del listado lo intercepta (clase «frmDecision») y pide confirmación. */
    private function decisionForm(string $url, string $kind, string $title, string $icon, string $class): string
    {
        return '<form action="' . $url . '" method="POST" class="frmDecision d-inline" data-kind="' . $kind . '">' . csrf_field()
            . '<button type="submit" class="btn-icon ' . $class . '" title="' . $title . '"><i class="bi ' . $icon . '"></i></button></form>';
    }
}
