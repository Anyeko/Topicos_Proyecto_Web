<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Yajra\DataTables\DataTables;

/** Consulta y registro manual de asistencias. La marcación con DNI y clave es pública (AttendanceMarkController). */
class AttendanceController extends Controller
{
    use RespondsToCrud;

    public function index(Request $request)
    {
        if ($request->ajax()) {
            $attendances = Attendance::query()->with('user')
                ->when($request->filled('user_id'), fn ($query) => $query->where('user_id', $request->input('user_id')))
                ->when($request->filled('from'), fn ($query) => $query->whereDate('date', '>=', $request->input('from')))
                ->when($request->filled('to'), fn ($query) => $query->whereDate('date', '<=', $request->input('to')));

            $table = DataTables::of($attendances)
                ->editColumn('date', fn (Attendance $attendance) => $attendance->date->format('d/m/Y'))
                ->editColumn('check_in', fn (Attendance $attendance) => $attendance->check_in_short)
                ->editColumn('check_out', fn (Attendance $attendance) => $attendance->check_out_short ?? '<span class="text-muted">Sin salida</span>')
                ->addColumn('source_badge', fn (Attendance $attendance) => '<span class="badge text-bg-' . $this->sourceColor($attendance->source) . '">'
                    . e($attendance->source_label) . '</span>')
                ->orderColumn('date', 'date $1, check_in $1')
                // Subconsulta en lugar de JOIN: el JOIN pisaría columnas de la asistencia con las del usuario.
                ->orderColumn('user.name', fn ($query, $dir) => $query->orderBy(
                    User::select('name')->whereColumn('users.id', 'attendances.user_id'), $dir))
                ->orderColumn('source_badge', 'source $1');

            return $this->withActionColumns($table, 'admin.attendances', ['check_out', 'source_badge'])->make(true);
        }

        return view('admin.attendances.index', [
            'personnel' => $this->personnel(),
            'today' => now()->toDateString(),
            'presentToday' => Attendance::whereDate('date', now())->count(),
            'personnelTotal' => User::personnel()->count(),
        ]);
    }

    public function create()
    {
        return view('admin.attendances.create', ['personnel' => $this->personnel()]);
    }

    public function store(Request $request)
    {
        Attendance::create($this->validated($request) + ['source' => Attendance::SOURCE_MANUAL]);

        return $this->ok('Asistencia registrada');
    }

    public function edit(Attendance $attendance)
    {
        return view('admin.attendances.edit', ['attendance' => $attendance, 'personnel' => $this->personnel()]);
    }

    public function update(Request $request, Attendance $attendance)
    {
        $attendance->update($this->validated($request, $attendance));

        return $this->ok('Asistencia actualizada');
    }

    public function destroy(Attendance $attendance)
    {
        return $this->destroyModel($attendance, 'Asistencia eliminada', 'No se puede eliminar la asistencia.');
    }

    private function personnel()
    {
        return User::personnel()->orderBy('name')->get()
            ->mapWithKeys(fn (User $user) => [$user->id => $user->name . ' (' . $user->dni . ')']);
    }

    private function validated(Request $request, ?Attendance $attendance = null): array
    {
        return $request->validate([
            'user_id' => ['required', Rule::exists('users', 'id')->whereNotNull('usertype_id')],
            'date' => [
                'required', 'date', 'before_or_equal:today',
                // Una asistencia por persona y día.
                Rule::unique('attendances', 'date')->where('user_id', $request->input('user_id'))->ignore($attendance),
            ],
            'check_in' => ['required', 'date_format:H:i'],
            // La salida puede ser de la madrugada siguiente (turno noche), así que solo debe diferir de la entrada.
            'check_out' => ['nullable', 'date_format:H:i', 'different:check_in'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    private function sourceColor(string $source): string
    {
        return match ($source) {
            Attendance::SOURCE_WEB => 'success',
            Attendance::SOURCE_BIOMETRIC => 'info',
            default => 'secondary',
        };
    }
}
