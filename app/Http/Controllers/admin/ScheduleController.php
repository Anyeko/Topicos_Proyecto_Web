<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\Schedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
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

    /** Validación en vivo: avisa de los cruces mientras se escriben las horas, sin guardar. */
    public function check(Request $request, ?Schedule $schedule = null): JsonResponse
    {
        $this->validator($request, $schedule, strict: false)->validate();

        return response()->json(['message' => 'Horario válido']);
    }

    public function store(Request $request)
    {
        Schedule::create($this->validator($request, null, strict: true)->validate());

        return $this->ok('Turno registrado');
    }

    public function edit(Schedule $schedule)
    {
        return view('admin.schedules.edit', ['schedule' => $schedule->loadCount('attendances')]);
    }

    public function update(Request $request, Schedule $schedule)
    {
        $schedule->update($this->validator($request, $schedule, strict: true)->validate());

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

    /** Validador compartido por guardar (estricto) y por la validación en vivo (solo lo ya escrito). */
    private function validator(Request $request, ?Schedule $schedule, bool $strict): Validator
    {
        $presence = $strict ? 'required' : 'nullable';

        $rules = [
            'name' => [$presence, 'string', 'max:100', Rule::unique('schedules', 'name')->ignore($schedule)],
            'time_start' => [$presence, 'date_format:H:i'],
            // Un turno de noche puede terminar al día siguiente, así que solo debe ser distinto al inicio.
            'time_end' => [$presence, 'date_format:H:i', 'different:time_start'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];

        return ValidatorFacade::make($request->all(), $rules)
            ->after(fn (Validator $validator) => $this->checkOverlap($validator, $request, $schedule));
    }

    /**
     * Dos turnos no pueden cruzarse: la asistencia elige el turno según la hora de la marcación y una hora no puede
     * pertenecer a dos turnos. Primero se revisa la hora de inicio; la de término solo si el inicio está bien.
     */
    private function checkOverlap(Validator $validator, Request $request, ?Schedule $schedule): void
    {
        $errors = $validator->errors();

        if ($errors->has('time_start') || ! $request->filled('time_start')) {
            return;
        }

        $start = (string) $request->input('time_start');

        // Inicio: no puede caer dentro de otro turno.
        $inside = Schedule::query()->when($schedule, fn ($q) => $q->whereKeyNot($schedule->id))
            ->get()->first(fn (Schedule $other) => $other->covers($start));

        if ($inside) {
            $errors->add('time_start', 'La hora de inicio cae dentro del turno «' . $inside->name . '» (' . $inside->time_start_short
                . ' – ' . $inside->time_end_short . '). Los turnos no pueden cruzarse: la asistencia elige el turno según la hora.');
            $errors->forget('time_end');

            return;
        }

        if ($errors->has('time_end') || ! $request->filled('time_end')) {
            return;
        }

        if ($clash = Schedule::conflictFor($start, (string) $request->input('time_end'), $schedule?->id)) {
            $errors->add('time_end', 'Con esa hora de término el turno se cruza con «' . $clash->name . '» (' . $clash->time_start_short
                . ' – ' . $clash->time_end_short . '). Los turnos no pueden cruzarse: la asistencia elige el turno según la hora.');
        }
    }
}
