<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\admin\Concerns\RespondsToCrud;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\District;
use App\Models\Province;
use App\Models\Zone;
use App\Support\ZoneGeometry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Yajra\DataTables\DataTables;

/**
 * Zonas de recolección: datos de la zona (con su ubigeo) y su perímetro, dibujado en un mapa. El perímetro se
 * guarda como una lista ordenada de coordenadas (tabla zonecoords).
 */
class ZoneController extends Controller
{
    use RespondsToCrud;

    /** Código INEI de José Leonardo Ortiz: distrito que se propone por defecto al crear una zona. */
    private const DEFAULT_DISTRICT = '140105';

    /** Rectángulo aproximado del Perú (sur, norte, oeste, este): descarta coordenadas con errores de digitación. */
    private const PERU_BOUNDS = [-18.4, 0.1, -81.5, -68.6];

    public function index(Request $request)
    {
        if ($request->ajax()) {
            $zones = Zone::query()->with(['department', 'province', 'district'])->withCount('coords');

            $table = DataTables::of($zones)
                ->editColumn('description', fn (Zone $zone) => filled($zone->description) ? $zone->description : '—')
                ->editColumn('coords_count', fn (Zone $zone) => '<span class="pill">' . $zone->coords_count . ' puntos</span>')
                ->editColumn('status', fn (Zone $zone) => $zone->status
                    ? '<span class="status status-on">Activa</span>'
                    : '<span class="status status-bad">Inactiva</span>')
                // Subconsultas en lugar de JOIN: el JOIN pisaría las columnas «name» y «created_at» de la zona.
                ->orderColumn('district.name', fn ($query, $dir) => $query->orderBy(
                    District::select('name')->whereColumn('districts.id', 'zones.district_id'), $dir))
                ->orderColumn('province.name', fn ($query, $dir) => $query->orderBy(
                    Province::select('name')->whereColumn('provinces.id', 'zones.province_id'), $dir))
                ->orderColumn('department.name', fn ($query, $dir) => $query->orderBy(
                    Department::select('name')->whereColumn('departments.id', 'zones.department_id'), $dir));

            return $this->withActionColumns(
                $table,
                'admin.zones',
                ['coords_count', 'status'],
                fn (Zone $zone) => '<button type="button" class="btn-icon btn-icon-map btnVerMapa" data-id="' . $zone->id . '" title="Ver perímetro en el mapa">'
                    . '<i class="bi bi-map"></i></button>',
            )->make(true);
        }

        return view('admin.zones.index', ['explorer' => $this->explorerData()]);
    }

    /**
     * Zonas para el explorador de mapas («Ver mapa de zonas»), filtradas por ubicación. Sin filtros trae todas;
     * cada filtro (departamento, provincia, distrito) acota más.
     */
    public function map(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'department_id' => ['nullable', 'integer'],
            'province_id' => ['nullable', 'integer'],
            'district_id' => ['nullable', 'integer'],
        ]);

        $zones = Zone::with('coords')
            ->when(! empty($filters['department_id']), fn (Builder $q) => $q->where('department_id', $filters['department_id']))
            ->when(! empty($filters['province_id']), fn (Builder $q) => $q->where('province_id', $filters['province_id']))
            ->when(! empty($filters['district_id']), fn (Builder $q) => $q->where('district_id', $filters['district_id']))
            ->orderBy('name')->get();

        // «José Leonardo Ortiz, Chiclayo, Lambayeque»: el lugar más específico elegido y lo que lo contiene.
        $place = match (true) {
            ! empty($filters['district_id']) => District::with('province.department')->find($filters['district_id']),
            ! empty($filters['province_id']) => Province::with('department')->find($filters['province_id']),
            ! empty($filters['department_id']) => Department::find($filters['department_id']),
            default => null,
        };

        $names = [];

        for ($level = $place; $level; $level = $level->province ?? $level->department ?? null) {
            $names[] = $level->name;
        }

        return response()->json([
            'place' => implode(', ', $names),
            'zones' => $zones->map(fn (Zone $zone) => [
                'id' => $zone->id,
                'name' => $zone->name,
                'description' => $zone->description,
                'status' => $zone->status,
                'points' => $zone->points(),
            ])->values(),
        ]);
    }

    /** Selectores del explorador de mapas: parte del distrito por defecto (el mismo que propone el formulario). */
    private function explorerData(): array
    {
        $default = District::with('province')->where('code', self::DEFAULT_DISTRICT)->first();
        $departmentId = $default?->province->department_id;
        $provinceId = $default?->province_id;

        return [
            'departments' => Department::has('provinces')->orderBy('name')->pluck('name', 'id'),
            'provinces' => Province::where('department_id', $departmentId)->orderBy('name')->pluck('name', 'id'),
            'districts' => District::where('province_id', $provinceId)->orderBy('name')->pluck('name', 'id'),
            'selected' => ['department' => $departmentId, 'province' => $provinceId, 'district' => $default?->id],
        ];
    }

    /** Datos de la zona para el visor del mapa (JSON). */
    public function show(Zone $zone): JsonResponse
    {
        $zone->load(['department', 'province', 'district', 'coords']);
        $area = $zone->displayAreaKm2();

        return response()->json([
            'id' => $zone->id,
            'name' => $zone->name,
            'description' => $zone->description,
            'status' => $zone->status,
            'avg_waste' => $zone->avg_waste,
            'department' => $zone->department->name,
            'province' => $zone->province->name,
            'district' => $zone->district->name,
            'points' => $zone->points(),
            'area_km2' => round($area, 4),
            'area_ha' => round($area * 100, 2),
        ]);
    }

    /** Provincias de un departamento (para el selector en cascada). */
    public function provinces(Request $request): JsonResponse
    {
        return response()->json(
            Province::where('department_id', (int) $request->input('department_id'))->orderBy('name')->get(['id', 'name'])
        );
    }

    /** Distritos de una provincia (para el selector en cascada). */
    public function districts(Request $request): JsonResponse
    {
        return response()->json(
            District::where('province_id', (int) $request->input('province_id'))->orderBy('name')->get(['id', 'name'])
        );
    }

    /** Validación en vivo: avisa de los errores del perímetro (cruces con otras zonas, etc.) mientras se dibuja. */
    public function check(Request $request, ?Zone $zone = null): JsonResponse
    {
        $this->normalize($request);
        $this->validator($request, $zone, strict: false)->validate();

        return response()->json(['message' => 'Perímetro válido']);
    }

    public function create()
    {
        return view('admin.zones.create', $this->formData());
    }

    public function store(Request $request)
    {
        $this->normalize($request);
        $data = $this->validator($request, null, strict: true)->validate();

        DB::transaction(function () use ($data) {
            Zone::create($this->attributes($data))->syncPoints($data['points']);
        });

        return $this->ok('Zona registrada');
    }

    public function edit(Zone $zone)
    {
        return view('admin.zones.edit', $this->formData($zone));
    }

    public function update(Request $request, Zone $zone)
    {
        $this->normalize($request);
        $data = $this->validator($request, $zone, strict: true)->validate();

        DB::transaction(function () use ($zone, $data) {
            $zone->update($this->attributes($data));
            $zone->syncPoints($data['points']);
        });

        return $this->ok('Zona actualizada');
    }

    public function destroy(Zone $zone)
    {
        return $this->destroyModel(
            $zone,
            'Zona eliminada',
            'No se puede eliminar la zona: tiene programaciones asociadas.'
        );
    }

    /** Lo que necesita el formulario: selectores de ubigeo y las otras zonas, que el mapa muestra de referencia. */
    private function formData(?Zone $zone = null): array
    {
        $default = District::with('province')->where('code', self::DEFAULT_DISTRICT)->first();

        $departmentId = $zone?->department_id ?? $default?->province->department_id;
        $provinceId = $zone?->province_id ?? $default?->province_id;
        $districtId = $zone?->district_id ?? $default?->id;

        return [
            'zone' => $zone,
            // Solo los departamentos que tienen provincias cargadas: así no se llega a un selector vacío.
            'departments' => Department::has('provinces')->orderBy('name')->pluck('name', 'id'),
            'provinces' => Province::where('department_id', $departmentId)->orderBy('name')->pluck('name', 'id'),
            'districts' => District::where('province_id', $provinceId)->orderBy('name')->pluck('name', 'id'),
            'selected' => ['department' => $departmentId, 'province' => $provinceId, 'district' => $districtId],
            'references' => Zone::with('coords')
                ->when($zone, fn (Builder $q) => $q->whereKeyNot($zone->id))
                ->orderBy('name')->get()
                ->map(fn (Zone $other) => ['id' => $other->id, 'name' => $other->name, 'points' => $other->points()])
                ->values(),
        ];
    }

    /** El perímetro viaja como texto JSON ([[lat, lng], ...]); se convierte en lista para validarlo. */
    private function normalize(Request $request): void
    {
        $points = $request->input('points');

        if (is_string($points)) {
            $decoded = json_decode($points, true);
            $request->merge(['points' => is_array($decoded) ? $decoded : null]);
        }

        $request->merge(['name' => trim((string) $request->input('name'))]);
    }

    private function attributes(array $data): array
    {
        return [
            'name' => $data['name'],
            'department_id' => $data['department_id'],
            'province_id' => $data['province_id'],
            'district_id' => $data['district_id'],
            'description' => filled($data['description'] ?? null) ? trim($data['description']) : null,
            'avg_waste' => $data['avg_waste'] ?? null,
            // El usuario puede ajustar el área sin cambiar el dibujo; si la deja vacía se calcula con las coordenadas.
            'area_km2' => $data['area_km2'] ?? Zone::calculatedAreaKm2($data['points']),
            'status' => (bool) $data['status'],
        ];
    }

    /** Validador compartido por guardar (estricto) y por la validación en vivo (solo lo ya escrito). */
    private function validator(Request $request, ?Zone $zone, bool $strict): Validator
    {
        $presence = $strict ? 'required' : 'nullable';

        $rules = [
            'name' => [$presence, 'string', 'max:100', Rule::unique('zones', 'name')->ignore($zone)],
            'department_id' => [$presence, 'exists:departments,id'],
            'province_id' => [$presence, 'exists:provinces,id'],
            'district_id' => [$presence, 'exists:districts,id'],
            'description' => ['nullable', 'string', 'max:1000'],
            'avg_waste' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'area_km2' => ['nullable', 'numeric', 'min:0', 'max:1300000'], // más que todo el Perú (≈ 1,29 millones de km²)
            'status' => [$presence, 'boolean'],
            'points' => [$presence, 'array'],
        ];

        $messages = [
            'points.required' => 'Dibuje el perímetro de la zona en el mapa (mínimo 3 coordenadas).',
            'points.array' => 'Dibuje el perímetro de la zona en el mapa (mínimo 3 coordenadas).',
        ];

        return ValidatorFacade::make($request->all(), $rules, $messages, ['avg_waste' => 'residuos promedio', 'area_km2' => 'área'])
            ->after(function (Validator $validator) use ($request, $zone, $strict) {
                $this->checkUbigeo($validator, $request);
                $this->checkPerimeter($validator, $request, $zone, $strict);
            });
    }

    /** La provincia debe ser del departamento y el distrito de la provincia. */
    private function checkUbigeo(Validator $validator, Request $request): void
    {
        $errors = $validator->errors();

        if (! $errors->has('province_id') && $request->filled('province_id') && $request->filled('department_id')
            && ! Province::whereKey($request->input('province_id'))->where('department_id', $request->input('department_id'))->exists()) {
            $errors->add('province_id', 'La provincia no pertenece al departamento elegido.');
        }

        if (! $errors->has('district_id') && $request->filled('district_id') && $request->filled('province_id')
            && ! District::whereKey($request->input('district_id'))->where('province_id', $request->input('province_id'))->exists()) {
            $errors->add('district_id', 'El distrito no pertenece a la provincia elegida.');
        }
    }

    /**
     * Reglas del perímetro, en este orden (cada una solo se revisa si la anterior está bien):
     * coordenadas válidas y dentro del Perú → polígono que no se cruce consigo mismo → sin quedar encima de otras zonas.
     */
    private function checkPerimeter(Validator $validator, Request $request, ?Zone $zone, bool $strict): void
    {
        $errors = $validator->errors();
        $points = $request->input('points');

        if ($errors->has('points') || ! is_array($points)) {
            return;
        }

        if (count($points) === 0) {
            return;
        }

        if (! $this->validPoints($points)) {
            $errors->add('points', 'Hay coordenadas inválidas: la latitud debe estar entre -90 y 90 y la longitud entre -180 y 180.');

            return;
        }

        [$south, $north, $west, $east] = self::PERU_BOUNDS;

        foreach ($points as [$lat, $lng]) {
            if ($lat < $south || $lat > $north || $lng < $west || $lng > $east) {
                $errors->add('points', 'Hay coordenadas fuera del Perú: revise que la latitud y la longitud estén bien escritas.');

                return;
            }
        }

        if (count($points) < 3) {
            if ($strict) {
                $errors->add('points', 'El perímetro necesita al menos 3 coordenadas.');
            }

            return;
        }

        if (count($points) > 200) {
            $errors->add('points', 'El perímetro puede tener como máximo 200 coordenadas.');

            return;
        }

        $points = array_map(fn (array $p) => [(float) $p[0], (float) $p[1]], $points);

        if (! ZoneGeometry::isSimple($points)) {
            $errors->add('points', 'Los lados del perímetro se cruzan entre sí o hay coordenadas repetidas. Corrija el dibujo.');

            return;
        }

        $overlapping = Zone::with('coords')
            ->when($zone, fn (Builder $q) => $q->whereKeyNot($zone->id))
            ->get()
            ->filter(fn (Zone $other) => count($other->coords) >= 3
                && ZoneGeometry::overlapRatio($points, $other->points()) > Zone::MAX_OVERLAP)
            ->pluck('name')->sort()->values();

        if ($overlapping->isNotEmpty()) {
            $errors->add('points', 'El perímetro queda encima de ' . ($overlapping->count() === 1 ? 'la zona' : 'las zonas')
                . ' «' . $overlapping->implode('», «') . '». Dibújelo fuera de las zonas ya creadas (se muestran en rojo en el mapa).');
        }
    }

    /** @param  array<int, mixed>  $points */
    private function validPoints(array $points): bool
    {
        foreach ($points as $point) {
            if (! is_array($point) || count($point) !== 2 || ! is_numeric($point[0] ?? null) || ! is_numeric($point[1] ?? null)
                || abs((float) $point[0]) > 90 || abs((float) $point[1]) > 180) {
                return false;
            }
        }

        return true;
    }
}
