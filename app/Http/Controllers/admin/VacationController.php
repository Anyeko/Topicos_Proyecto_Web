<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\User;
use App\Models\Vacation;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as ValidatorInstance;
use Yajra\DataTables\DataTables;

/**
 * Vacaciones del personal nombrado o con contrato permanente: máximo 30 días
 * por año. Cada periodo se imputa al año de su fecha de inicio.
 */
class VacationController extends Controller
{
    use RespondsToCrud;

    public function index(Request $request)
    {
        if ($request->ajax()) {
            // Días programados por la misma persona en el mismo año (para calcular los pendientes).
            $yearDays = Vacation::from('vacations as v2')
                ->selectRaw('coalesce(sum(v2.days), 0)')
                ->whereColumn('v2.user_id', 'vacations.user_id')
                ->whereColumn('v2.year', 'vacations.year');

            $vacations = Vacation::query()->with('user')->select('vacations.*')->selectSub($yearDays, 'year_days');

            $table = DataTables::of($vacations)
                ->editColumn('start_date', fn (Vacation $vacation) => $vacation->start_date->format('d/m/Y'))
                ->editColumn('end_date', fn (Vacation $vacation) => $vacation->end_date->format('d/m/Y'))
                ->addColumn('scheduled', fn (Vacation $vacation) => (int) $vacation->year_days)
                ->addColumn('pending', fn (Vacation $vacation) => max(0, Vacation::MAX_DAYS_PER_YEAR - (int) $vacation->year_days))
                // Subconsulta en lugar de JOIN: el JOIN pisaría columnas de la vacación con las del usuario.
                ->orderColumn('user.name', fn ($query, $dir) => $query->orderBy(
                    User::select('name')->whereColumn('users.id', 'vacations.user_id'), $dir));

            return $this->withActionColumns($table, 'admin.vacations')->make(true);
        }

        return view('admin.vacations.index');
    }

    public function create()
    {
        return view('admin.vacations.create', ['personnel' => $this->eligiblePersonnel()]);
    }

    public function store(Request $request)
    {
        Vacation::create($this->validated($request));

        return $this->ok('Vacaciones registradas');
    }

    public function edit(Vacation $vacation)
    {
        return view('admin.vacations.edit', ['vacation' => $vacation, 'personnel' => $this->eligiblePersonnel()]);
    }

    public function update(Request $request, Vacation $vacation)
    {
        $vacation->update($this->validated($request, $vacation));

        return $this->ok('Vacaciones actualizadas');
    }

    public function destroy(Vacation $vacation)
    {
        return $this->destroyModel($vacation, 'Vacaciones eliminadas', 'No se pueden eliminar las vacaciones.');
    }

    /** Días programados y pendientes de una persona en un año (se muestra en el formulario). */
    public function balance(Request $request)
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'except' => ['nullable', 'integer'],
        ]);

        $scheduled = Vacation::scheduledDays($data['user_id'], $data['year'], $data['except'] ?? null);

        return response()->json([
            'scheduled' => $scheduled,
            'pending' => max(0, Vacation::MAX_DAYS_PER_YEAR - $scheduled),
            'max' => Vacation::MAX_DAYS_PER_YEAR,
        ]);
    }

    /** Solo el personal que tiene (o tuvo) un contrato nombrado o permanente puede tener vacaciones. */
    private function eligiblePersonnel()
    {
        return User::personnel()
            ->whereHas('contracts', fn ($query) => $query->whereIn('type', Contract::VACATION_TYPES))
            ->orderBy('name')->get()
            ->mapWithKeys(fn (User $user) => [$user->id => $user->name . ' (' . $user->dni . ')']);
    }

    private function validated(Request $request, ?Vacation $vacation = null): array
    {
        $data = Validator::make($request->all(), [
            'user_id' => ['required', Rule::exists('users', 'id')->whereNotNull('usertype_id')],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ])->after(function (ValidatorInstance $validator) use ($request, $vacation) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $userId = (int) $request->input('user_id');
            $start = Carbon::parse($request->input('start_date'))->startOfDay();
            $end = Carbon::parse($request->input('end_date'))->startOfDay();
            $days = (int) $start->diffInDays($end) + 1;

            // Solo personal nombrado o con contrato permanente vigente al iniciar las vacaciones.
            $eligible = Contract::where('user_id', $userId)
                ->whereIn('type', Contract::VACATION_TYPES)
                ->activeOn($start)
                ->exists();

            if (! $eligible) {
                $validator->errors()->add('user_id', 'Solo el personal nombrado o con contrato permanente vigente puede tener vacaciones.');
            }

            $overlaps = Vacation::where('user_id', $userId)
                ->when($vacation, fn ($query) => $query->whereKeyNot($vacation->id))
                ->whereDate('start_date', '<=', $end)
                ->whereDate('end_date', '>=', $start)
                ->exists();

            if ($overlaps) {
                $validator->errors()->add('start_date', 'El personal ya tiene vacaciones que se cruzan con esas fechas.');
            }

            $already = Vacation::scheduledDays($userId, $start->year, $vacation?->id);

            if ($already + $days > Vacation::MAX_DAYS_PER_YEAR) {
                $validator->errors()->add(
                    'end_date',
                    'Superaría los ' . Vacation::MAX_DAYS_PER_YEAR . " días de vacaciones del {$start->year} "
                    . "(ya programados: {$already}, solicitados: {$days})."
                );
            }
        })->validate();

        $start = Carbon::parse($data['start_date']);

        $data['year'] = $start->year;
        $data['days'] = (int) $start->startOfDay()->diffInDays(Carbon::parse($data['end_date'])->startOfDay()) + 1;

        return $data;
    }
}
