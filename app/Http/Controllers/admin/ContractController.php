<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Yajra\DataTables\DataTables;

/**
 * Contratos del personal. Los contratos no se eliminan: se desactivan. Solo el personal con un
 * contrato activo puede ser asignado en la programación.
 */
class ContractController extends Controller
{
    use RespondsToCrud;

    public function index(Request $request)
    {
        if ($request->ajax()) {
            $table = DataTables::of(Contract::query()->with('user.usertype'))
                ->addColumn('dni', fn (Contract $contract) => $contract->user->dni)
                ->addColumn('person', fn (Contract $contract) => '<div class="person-cell">'
                    . '<img src="' . e($contract->user->photo_url) . '" class="avatar-thumb" alt="">'
                    . '<span class="fw-semibold">' . e($contract->user->full_name) . '</span></div>')
                ->addColumn('position', fn (Contract $contract) => $contract->user->usertype?->name ?? '—')
                ->editColumn('type', fn (Contract $contract) => '<span class="pill">' . e($contract->type_label) . '</span>')
                ->editColumn('start_date', fn (Contract $contract) => $contract->start_date->format('d/m/Y'))
                ->editColumn('end_date', fn (Contract $contract) => $contract->end_date?->format('d/m/Y') ?? '—')
                ->editColumn('salary', fn (Contract $contract) => '<span class="money">S/ '
                    . number_format((float) $contract->salary, 2) . '</span>')
                ->addColumn('state', fn (Contract $contract) => $this->stateCell($contract))
                ->filterColumn('person', fn (Builder $query, string $keyword) => $query->whereHas(
                    'user', fn (Builder $user) => $user->search($keyword)))
                ->orderColumn('person', fn (Builder $query, string $dir) => $query->orderBy(
                    User::select('lastname')->whereColumn('users.id', 'contracts.user_id'), $dir))
                ->orderColumn('dni', fn (Builder $query, string $dir) => $query->orderBy(
                    User::select('dni')->whereColumn('users.id', 'contracts.user_id'), $dir));

            return $this->withActionColumns(
                $table,
                'admin.contracts',
                ['person', 'type', 'salary', 'state'],
                fn (Contract $contract) => $this->mayOpen('admin.contracts.toggle') ? $this->toggleForm($contract) : '',
                withDelete: false,
            )->make(true);
        }

        return view('admin.contracts.index');
    }

    public function create()
    {
        return view('admin.contracts.create');
    }

    public function store(Request $request)
    {
        Contract::create($this->validated($request));

        return $this->ok('Contrato registrado');
    }

    public function edit(Contract $contract)
    {
        return view('admin.contracts.edit', compact('contract'));
    }

    public function update(Request $request, Contract $contract)
    {
        // El contrato pertenece siempre a la misma persona: para otra persona se registra uno nuevo.
        $contract->update($this->validated($request, $contract));

        return $this->ok('Contrato actualizado');
    }

    /** Desactiva o reactiva el contrato (al reactivar se vuelven a validar los cruces). */
    public function toggle(Contract $contract)
    {
        if (! $contract->is_active) {
            $conflict = Contract::conflictFor(
                $contract->user_id, $contract->type, $contract->start_date, $contract->end_date, $contract->id
            );

            if ($conflict) {
                return $this->conflict($conflict);
            }
        }

        $contract->update(['is_active' => ! $contract->is_active]);

        return $this->ok($contract->is_active ? 'Contrato activado' : 'Contrato desactivado');
    }

    /**
     * Validación en vivo: el formulario la consulta mientras se escriben las fechas para avisar de
     * inmediato (sin guardar). Solo revisa lo que ya se escribió; lo que falta se avisa al guardar.
     */
    public function check(Request $request, ?Contract $contract = null): JsonResponse
    {
        $this->validator($request, $contract, strict: false)->validate();

        return response()->json(['message' => 'Fechas válidas']);
    }

    private function validated(Request $request, ?Contract $contract = null): array
    {
        $data = $this->validator($request, $contract, strict: true)->validate();

        $data['is_active'] = $request->boolean('is_active');
        $data['end_date'] = $data['type'] === Contract::TEMPORARY ? $data['end_date'] : null;

        return $data;
    }

    /**
     * Validador compartido por guardar (estricto) y por la validación en vivo (solo lo ya escrito).
     * Los errores de fechas siguen un orden: PRIMERO la fecha de inicio; la de fin solo se revisa si el inicio está bien.
     */
    private function validator(Request $request, ?Contract $contract, bool $strict): Validator
    {
        $presence = $strict ? 'required' : 'nullable';
        $temporary = $request->input('type') === Contract::TEMPORARY;

        $rules = [
            'type' => [$presence, Rule::in(array_keys(Contract::TYPES))],
            'start_date' => [$presence, 'date'],
            // Permanente y nombrado no tienen fecha de fin; el temporal la necesita.
            'end_date' => $temporary ? [$presence, 'date', 'after_or_equal:start_date'] : ['nullable'],
        ];

        if ($strict) {
            $rules += [
                'salary' => ['required', 'numeric', 'min:0.01', 'max:99999.99'],
                'is_active' => ['required', 'boolean'],
            ];

            // La persona solo se elige al crear: solo personal activo (no cuentas del sistema ni personal dado de baja).
            if (! $contract) {
                $rules['user_id'] = [
                    'required',
                    Rule::exists('users', 'id')->where(fn ($q) => $q->whereNotNull('usertype_id')->where('status', true)),
                ];
            }
        }

        $validator = ValidatorFacade::make($request->all(), $rules, $this->messages());

        return $validator->after(fn (Validator $v) => $this->checkDates($v, $request, $contract));
    }

    /**
     * Reglas de negocio de las fechas, en este orden:
     *  1. inicio válido y sin conflicto con otros contratos (si falla, no se muestran avisos de la fecha de fin);
     *  2. fin: duración máxima del temporal y cruces con contratos posteriores.
     */
    private function checkDates(Validator $validator, Request $request, ?Contract $contract): void
    {
        $errors = $validator->errors();
        $type = $request->input('type');

        // La fecha de inicio manda: mientras tenga un error, ninguna fecha de fin lo arregla.
        if ($errors->has('start_date')) {
            $errors->forget('end_date');

            return;
        }

        if ($errors->has('type') || ! array_key_exists((string) $type, Contract::TYPES) || ! $request->filled('start_date')) {
            return;
        }

        $userId = $contract?->user_id ?? ((int) $request->input('user_id') ?: null);
        // Las reglas valen igual aunque el contrato se guarde como inactivo (si no, bastaría con desmarcarlo para registrar
        // cualquier fecha). Se comparan con los demás contratos ACTIVOS de la persona; sin persona elegida no hay con qué cruzar.
        $compete = (bool) $userId;
        $start = Carbon::parse($request->input('start_date'))->startOfDay();

        if ($compete && ($conflict = Contract::startConflictFor($userId, $type, $start, $contract?->id))) {
            $errors->add('start_date', $conflict);
            $errors->forget('end_date');

            return;
        }

        if ($type !== Contract::TEMPORARY || $errors->has('end_date') || ! $request->filled('end_date')) {
            return;
        }

        $end = Carbon::parse($request->input('end_date'))->startOfDay();

        if ($start->diffInDays($end) + 1 > Contract::TEMPORARY_MAX_DAYS) {
            $errors->add('end_date', 'Un contrato temporal dura como máximo ' . Contract::TEMPORARY_MAX_DAYS . ' días.');
        } elseif ($compete && ($conflict = Contract::endConflictFor($userId, $type, $start, $end, $contract?->id))) {
            $errors->add('end_date', $conflict);
        }
    }

    private function messages(): array
    {
        return [
            'start_date.required' => 'Indique la fecha de inicio del contrato.',
            'end_date.required' => 'Un contrato temporal necesita fecha de fin.',
        ];
    }

    private function stateCell(Contract $contract): string
    {
        [$class, $label] = match ($contract->phase()) {
            'current' => ['status-ok', 'Vigente'],
            'upcoming' => ['status-warn', 'Por iniciar'],
            'expired' => ['status-off', 'Vencido'],
            default => ['status-bad', 'Inactivo'],
        };

        return '<span class="status ' . $class . '">' . $label . '</span>';
    }

    /** Botón para desactivar o reactivar el contrato; el JS del listado lo intercepta (clase "frmToggle"). */
    private function toggleForm(Contract $contract): string
    {
        $active = $contract->is_active;

        return '<form action="' . route('admin.contracts.toggle', $contract->id) . '" method="POST" class="frmToggle d-inline" '
            . 'data-active="' . ($active ? '1' : '0') . '">' . csrf_field()
            . '<button type="submit" class="btn-icon ' . ($active ? 'btn-icon-delete' : 'btn-icon-edit') . '" '
            . 'title="' . ($active ? 'Desactivar' : 'Activar') . '">'
            . '<i class="bi ' . ($active ? 'bi-slash-circle' : 'bi-check-circle') . '"></i></button></form>';
    }
}
