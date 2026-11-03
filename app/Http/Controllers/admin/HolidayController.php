<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Models\Programming;
use App\Support\HolidaySource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Validation\Validator;
use Yajra\DataTables\DataTables;

/**
 * Feriados. Los feriados activos afectan la programación (en esas fechas no se generan recorridos); los inactivos
 * no se consideran en ninguna validación. «Cargar feriados Perú» agrega los feriados oficiales del año en curso.
 */
class HolidayController extends Controller
{
    use RespondsToCrud;

    public function index(Request $request)
    {
        if ($request->ajax()) {
            $request->validate([
                'from' => ['nullable', 'date_format:Y-m-d'],
                'to' => ['nullable', 'date_format:Y-m-d'],
                'status' => ['nullable', 'in:0,1'],
            ]);

            $holidays = Holiday::query()
                ->when($request->filled('from'), fn (Builder $q) => $q->whereDate('date', '>=', $request->input('from')))
                ->when($request->filled('to'), fn (Builder $q) => $q->whereDate('date', '<=', $request->input('to')))
                ->when($request->filled('status'), fn (Builder $q) => $q->where('status', $request->input('status') === '1'));

            $table = DataTables::of($holidays)
                ->editColumn('date', fn (Holiday $holiday) => '<span class="fw-bold">' . $holiday->date->format('d/m/Y') . '</span>')
                ->editColumn('status', fn (Holiday $holiday) => $holiday->status
                    ? '<span class="status status-on">Activo</span>'
                    : '<span class="status status-bad">Inactivo</span>')
                ->addColumn('weekday', fn (Holiday $holiday) => '<span class="day-chip">' . e($holiday->weekday) . '</span>')
                // Los resúmenes de arriba se actualizan con cada consulta del listado (al guardar, eliminar o cargar).
                ->with('stats', $this->stats());

            return $this->withActionColumns(
                $table,
                'admin.holidays',
                ['date', 'status', 'weekday'],
                fn (Holiday $holiday) => $this->mayOpen('admin.holidays.toggle') ? $this->toggleForm($holiday) : '',
            )->make(true);
        }

        return view('admin.holidays.index', ['stats' => $this->stats()]);
    }

    /** Resumen del listado: total, activos, los que vienen en los próximos días y el año en curso. */
    private function stats(): array
    {
        $today = now()->toDateString();

        return [
            'total' => Holiday::count(),
            'active' => Holiday::active()->count(),
            'upcoming' => Holiday::active()->whereDate('date', '>=', $today)
                ->whereDate('date', '<=', now()->addDays(Holiday::UPCOMING_DAYS)->toDateString())->count(),
            'year' => now()->year,
        ];
    }

    /**
     * Agrega los feriados oficiales del Perú del año en curso; los que ya están registrados no se tocan. La lista sale del
     * servicio en línea y, si no responde, de la lista del sistema (el mensaje dice cuál se usó).
     */
    public function load(): JsonResponse
    {
        $year = now()->year;
        $created = 0;
        $existing = 0;

        ['holidays' => $holidays, 'source' => $source] = HolidaySource::forYear($year);

        foreach ($holidays as $date => $description) {
            if (Holiday::whereDate('date', $date)->exists()) {
                $existing++;

                continue;
            }

            Holiday::create(['date' => $date, 'description' => $description, 'status' => true]);
            $created++;
        }

        $loaded = $created === 1 ? "Se cargó 1 feriado de {$year}" : "Se cargaron {$created} feriados de {$year}";

        $message = match (true) {
            $created === 0 => $existing === 1 ? "El feriado de {$year} ya estaba registrado" : "Los {$existing} feriados de {$year} ya estaban registrados",
            $existing === 0 => $loaded,
            default => "{$loaded} (" . ($existing === 1 ? '1 ya estaba registrado' : "{$existing} ya estaban registrados") . ')',
        };

        $message .= $source === HolidaySource::API
            ? '. Fuente: Nager.Date.'
            : '. No se pudo consultar Nager.Date: se usó la lista de feriados incluida en el sistema.';

        return response()->json(['message' => $message, 'source' => $source]);
    }

    /** Validación en vivo: avisa si la fecha ya tiene un feriado mientras se escribe. */
    public function check(Request $request, ?Holiday $holiday = null): JsonResponse
    {
        $this->validator($request, $holiday, strict: false)->validate();

        return response()->json(['message' => 'Datos válidos']);
    }

    public function create()
    {
        return view('admin.holidays.create');
    }

    public function store(Request $request)
    {
        $holiday = Holiday::create($this->validator($request, null, strict: true)->validate());

        return $this->ok($this->withProgrammingNotice('Feriado registrado', $holiday));
    }

    public function edit(Holiday $holiday)
    {
        return view('admin.holidays.edit', compact('holiday'));
    }

    public function update(Request $request, Holiday $holiday)
    {
        $holiday->update($this->validator($request, $holiday, strict: true)->validate());

        return $this->ok($this->withProgrammingNotice('Feriado actualizado', $holiday));
    }

    /** Activa o desactiva el feriado desde el listado, sin abrir el formulario de edición. */
    public function toggle(Holiday $holiday): JsonResponse
    {
        $holiday->update(['status' => ! $holiday->status]);

        return $this->ok($this->withProgrammingNotice($holiday->status ? 'Feriado activado' : 'Feriado desactivado', $holiday));
    }

    public function destroy(Holiday $holiday)
    {
        $holiday->delete();

        return $this->ok('Feriado eliminado');
    }

    /** Botón de activar/desactivar del listado; el JS lo intercepta (clase "frmToggle"). */
    private function toggleForm(Holiday $holiday): string
    {
        $active = $holiday->status;

        return '<form action="' . route('admin.holidays.toggle', $holiday->id) . '" method="POST" class="frmToggle d-inline">'
            . csrf_field()
            . '<button type="submit" class="btn-icon ' . ($active ? 'btn-icon-delete' : 'btn-icon-ok') . '" '
            . 'title="' . ($active ? 'Desactivar' : 'Activar') . '">'
            . '<i class="bi ' . ($active ? 'bi-slash-circle' : 'bi-check-circle') . '"></i></button></form>';
    }

    /** Si el feriado está activo y ese día ya hay programaciones, se avisa: el feriado no las cancela solo. */
    private function withProgrammingNotice(string $message, Holiday $holiday): string
    {
        if (! $holiday->status) {
            return $message;
        }

        $count = Programming::scheduled()->whereDate('date', $holiday->date->toDateString())->count();

        return $count === 0
            ? $message
            : $message . ". Atención: ya hay {$count} " . ($count === 1 ? 'programación' : 'programaciones') . ' ese día; revíselas en Programación.';
    }

    /** Validador compartido por guardar (estricto) y por la validación en vivo (solo lo ya escrito). */
    private function validator(Request $request, ?Holiday $holiday, bool $strict): Validator
    {
        $presence = $strict ? 'required' : 'nullable';

        $rules = [
            'date' => [$presence, 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'description' => [$presence, 'string', 'max:150'],
            'status' => [$presence, 'boolean'],
        ];

        $messages = [
            'date.required' => 'Indique la fecha del feriado.',
            'description.required' => 'Escriba la descripción del feriado.',
        ];

        return ValidatorFacade::make($request->all(), $rules, $messages, ['date' => 'fecha', 'description' => 'descripción', 'status' => 'estado'])
            ->after(function (Validator $validator) use ($request, $holiday) {
                if ($validator->errors()->has('date') || ! $request->filled('date')) {
                    return;
                }

                $other = Holiday::whereDate('date', $request->input('date'))
                    ->when($holiday, fn (Builder $q) => $q->whereKeyNot($holiday->id))->first();

                if ($other) {
                    $validator->errors()->add('date', "Ya hay un feriado registrado en esa fecha: «{$other->description}».");
                }
            });
    }
}
