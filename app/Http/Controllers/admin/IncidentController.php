<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Models\Incident;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;
use Yajra\DataTables\DataTables;

/** Incidencias que los conductores reportan durante sus recorridos: la lista y la foto de cada una (solo consulta). */
class IncidentController extends Controller
{
    public function index(Request $request)
    {
        if ($request->ajax()) {
            $request->validate([
                'from' => ['nullable', 'date_format:Y-m-d'],
                'to' => ['nullable', 'date_format:Y-m-d'],
                'type' => ['nullable', Rule::in(array_keys(Incident::TYPES))],
            ]);

            $rows = Incident::query()->with(['tour.programming.zone', 'tour.programming.driver', 'tour.programming.vehicle'])
                ->when($request->filled('from'), fn (Builder $q) => $q->whereDate('reported_at', '>=', $request->input('from')))
                ->when($request->filled('to'), fn (Builder $q) => $q->whereDate('reported_at', '<=', $request->input('to')))
                ->when($request->filled('type'), fn (Builder $q) => $q->where('type', $request->input('type')));

            return DataTables::of($rows)
                ->editColumn('id', fn (Incident $incident) => '<span class="code-chip">#' . $incident->id . '</span>')
                ->editColumn('reported_at', fn (Incident $incident) => '<span class="when"><b>' . $incident->reported_at->format('d/m/Y') . '</b><small>'
                    . $incident->reported_at->format('H:i') . '</small></span>')
                ->editColumn('type', fn (Incident $incident) => '<span class="tr-badge tr-incident">' . e($incident->type_label) . '</span>')
                ->editColumn('note', fn (Incident $incident) => $incident->note !== null
                    ? '<span class="tr-note">' . e($incident->note) . '</span>' : '<span class="text-muted">Sin nota</span>')
                ->addColumn('tour', fn (Incident $incident) => '<span class="when"><b>' . e($incident->tour->programming->zone->name) . '</b><small>Recorrido #'
                    . $incident->tour_id . ' · ' . e($incident->tour->programming->vehicle->plate) . '</small></span>')
                ->addColumn('driver', fn (Incident $incident) => e($incident->tour->programming->driver?->full_name ?? '—'))
                ->addColumn('photo', fn (Incident $incident) => $incident->hasPhoto()
                    ? '<a href="' . route('admin.incidents.photo', $incident) . '" target="_blank" rel="noopener" title="Ver la foto"><img class="inc-thumb" loading="lazy" alt="Foto de la incidencia" src="'
                        . route('admin.incidents.photo', $incident) . '"></a>'
                    : '<span class="text-muted">Sin foto</span>')
                ->addColumn('actions', fn (Incident $incident) => '<div class="actions"><a href="' . route('admin.tours.show', $incident->tour_id) . '#incident-' . $incident->id
                    . '" class="btn-icon btn-icon-detail" title="Ver el recorrido y dónde ocurrió"><i class="bi bi-geo-alt"></i></a></div>')
                // La búsqueda mira la nota, la zona y el conductor.
                ->filter(function (Builder $query) use ($request) {
                    $term = trim((string) $request->input('search.value'));

                    if ($term === '') {
                        return;
                    }

                    $query->where(fn (Builder $q) => $q
                        ->orWhere('note', 'like', "%{$term}%")
                        ->orWhereHas('tour.programming.zone', fn (Builder $z) => $z->where('name', 'like', "%{$term}%"))
                        ->orWhereHas('tour.programming.driver', fn (Builder $u) => $u->where('name', 'like', "%{$term}%")->orWhere('lastname', 'like', "%{$term}%")));
                })
                ->rawColumns(['id', 'reported_at', 'type', 'note', 'tour', 'driver', 'photo', 'actions'])
                ->make(true);
        }

        return view('admin.incidents.index', ['types' => Incident::TYPES]);
    }

    /** La foto de una incidencia. Está en el disco privado: solo la entrega quien tiene permiso para ver incidencias. */
    public function photo(Incident $incident): Response
    {
        abort_unless($incident->hasPhoto() && Storage::disk('local')->exists($incident->photo_path), 404);

        return Storage::disk('local')->response($incident->photo_path, null, ['Cache-Control' => 'private, max-age=86400']);
    }
}
