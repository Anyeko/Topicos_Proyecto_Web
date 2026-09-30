<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as ValidatorInstance;
use Yajra\DataTables\DataTables;

/** Contratos del personal (nombrado, permanente, eventual). */
class ContractController extends Controller
{
    use RespondsToCrud;

    public function index(Request $request)
    {
        if ($request->ajax()) {
            $table = DataTables::of(Contract::query()->with('user'))
                ->addColumn('type_badge', fn (Contract $contract) => '<span class="badge text-bg-' . $this->typeColor($contract->type) . '">'
                    . e($contract->type_label) . '</span>')
                ->addColumn('status_badge', fn (Contract $contract) => '<span class="badge text-bg-' . $this->statusColor($contract->status) . '">'
                    . e($contract->status) . '</span>')
                ->editColumn('start_date', fn (Contract $contract) => $contract->start_date->format('d/m/Y'))
                ->editColumn('end_date', fn (Contract $contract) => $contract->end_date?->format('d/m/Y') ?? 'Indefinido')
                ->addColumn('duration', fn (Contract $contract) => $contract->duration_days ? $contract->duration_days . ' días' : '—')
                ->filterColumn('type_badge', function ($query, $keyword) {
                    $types = collect(Contract::TYPES)->filter(fn ($label) => stripos($label, $keyword) !== false)->keys();
                    $query->whereIn('type', $types);
                })
                ->orderColumn('type_badge', 'type $1')
                // Subconsulta en lugar de JOIN: el JOIN pisaría columnas del contrato con las del usuario.
                ->orderColumn('user.name', fn ($query, $dir) => $query->orderBy(
                    User::select('name')->whereColumn('users.id', 'contracts.user_id'), $dir));

            return $this->withActionColumns($table, 'admin.contracts', ['type_badge', 'status_badge'])->make(true);
        }

        return view('admin.contracts.index');
    }

    public function create()
    {
        return view('admin.contracts.create', ['personnel' => $this->personnel(), 'types' => Contract::TYPES]);
    }

    public function store(Request $request)
    {
        Contract::create($this->validated($request));

        return $this->ok('Contrato registrado');
    }

    public function edit(Contract $contract)
    {
        return view('admin.contracts.edit', [
            'contract' => $contract,
            'personnel' => $this->personnel(),
            'types' => Contract::TYPES,
        ]);
    }

    public function update(Request $request, Contract $contract)
    {
        $contract->update($this->validated($request, $contract));

        return $this->ok('Contrato actualizado');
    }

    public function destroy(Contract $contract)
    {
        return $this->destroyModel($contract, 'Contrato eliminado', 'No se puede eliminar el contrato.');
    }

    private function personnel()
    {
        return User::personnel()->orderBy('name')->get()
            ->mapWithKeys(fn (User $user) => [$user->id => $user->name . ' (' . $user->dni . ')']);
    }

    private function validated(Request $request, ?Contract $contract = null): array
    {
        $isTemporary = $request->input('type') === Contract::TEMPORARY;

        return Validator::make($request->all(), [
            'user_id' => ['required', Rule::exists('users', 'id')->whereNotNull('usertype_id')],
            'type' => ['required', Rule::in(array_keys(Contract::TYPES))],
            'start_date' => ['required', 'date'],
            // El contrato eventual siempre tiene fecha de término; nombrado y permanente pueden ser indefinidos.
            'end_date' => [Rule::requiredIf($isTemporary), 'nullable', 'date', 'after_or_equal:start_date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ])->after(function (ValidatorInstance $validator) use ($request, $contract, $isTemporary) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $start = Carbon::parse($request->input('start_date'))->startOfDay();
            $end = $request->filled('end_date') ? Carbon::parse($request->input('end_date'))->startOfDay() : null;

            if ($isTemporary) {
                $days = (int) $start->diffInDays($end) + 1;

                if ($days > Contract::TEMPORARY_MAX_DAYS) {
                    $validator->errors()->add(
                        'end_date',
                        'El contrato eventual no puede durar más de ' . Contract::TEMPORARY_MAX_DAYS . " días (duración indicada: {$days} días)."
                    );
                }
            }

            $overlaps = Contract::where('user_id', $request->input('user_id'))
                ->when($contract, fn ($query) => $query->whereKeyNot($contract->id))
                ->whereDate('start_date', '<=', $end ?? '9999-12-31')
                ->where(fn ($query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', $start))
                ->exists();

            if ($overlaps) {
                $validator->errors()->add('start_date', 'El personal ya tiene un contrato que se cruza con esas fechas.');
            }
        })->validate();
    }

    private function typeColor(string $type): string
    {
        return match ($type) {
            Contract::APPOINTED => 'primary',
            Contract::PERMANENT => 'success',
            default => 'warning',
        };
    }

    private function statusColor(string $status): string
    {
        return match ($status) {
            'Vigente' => 'success',
            'Por iniciar' => 'info',
            default => 'secondary',
        };
    }
}
