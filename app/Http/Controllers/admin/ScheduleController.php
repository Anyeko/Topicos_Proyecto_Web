<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\Schedule;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Yajra\DataTables\DataTables;

/** Turnos de trabajo (nombre, hora de inicio y fin). */
class ScheduleController extends Controller
{
    use RespondsToCrud;

    public function index(Request $request)
    {
        if ($request->ajax()) {
            $table = DataTables::of(Schedule::query())
                ->editColumn('time_start', fn (Schedule $schedule) => $schedule->time_start_short)
                ->editColumn('time_end', fn (Schedule $schedule) => $schedule->time_end_short);

            return $this->withActionColumns($table, 'admin.schedules')->make(true);
        }

        return view('admin.schedules.index');
    }

    public function create()
    {
        return view('admin.schedules.create');
    }

    public function store(Request $request)
    {
        Schedule::create($request->validate($this->rules()));

        return $this->ok('Turno registrado');
    }

    public function edit(Schedule $schedule)
    {
        return view('admin.schedules.edit', compact('schedule'));
    }

    public function update(Request $request, Schedule $schedule)
    {
        $schedule->update($request->validate($this->rules($schedule)));

        return $this->ok('Turno actualizado');
    }

    public function destroy(Schedule $schedule)
    {
        return $this->destroyModel(
            $schedule,
            'Turno eliminado',
            'No se puede eliminar el turno: tiene asistencias o programaciones asociadas.'
        );
    }

    private function rules(?Schedule $schedule = null): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('schedules', 'name')->ignore($schedule)],
            'time_start' => ['required', 'date_format:H:i'],
            // Un turno de noche puede terminar al día siguiente, así que solo debe ser distinto al inicio.
            'time_end' => ['required', 'date_format:H:i', 'different:time_start'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
