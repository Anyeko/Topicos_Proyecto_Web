@extends('adminlte::page')

@section('title', 'Recorridos')

@section('plugins.Datatables', true)

@section('css')
    @include('admin.tours.partials.styles')
@stop

@section('content')
    @include('admin.partials.list-header', [
        'eyebrow' => 'Monitoreo',
        'title' => 'Recorridos',
        'lead' => 'Los recorridos que los conductores hacen con la app: cuándo salieron, cuánto duraron, cuánto avanzaron y las incidencias que reportaron. Abra uno para ver su ruta en el mapa.',
        'button' => '',
        'extra' => \App\Support\Permissions::allows(auth()->user(), 'admin.tours.live')
            ? '<a href="' . route('admin.tours.live') . '" class="btn btn-primary"><i class="bi bi-broadcast me-1"></i>Ver en vivo</a>'
            : '',
    ])

    <div class="card filter-card">
        <div class="card-body filter-bar">
            <div>
                <label class="form-label" for="filterFrom">Desde (fecha de la programación)</label>
                <input type="date" id="filterFrom" class="form-control" value="{{ now()->subDays(30)->toDateString() }}">
            </div>
            <div>
                <label class="form-label" for="filterTo">Hasta</label>
                <input type="date" id="filterTo" class="form-control" value="{{ now()->toDateString() }}">
            </div>
            <div class="filter-grow">
                <label class="form-label" for="filterZone">Zona</label>
                {!! Form::select('filterZone', $zones, null, ['class' => 'form-select', 'id' => 'filterZone', 'placeholder' => 'Todas las zonas']) !!}
            </div>
            <div class="filter-grow">
                <label class="form-label" for="filterState">Estado</label>
                {!! Form::select('filterState', $states, null, ['class' => 'form-select', 'id' => 'filterState', 'placeholder' => 'Todos los estados']) !!}
            </div>
            <div class="filter-actions">
                <button type="button" class="btn btn-ghost" id="btnClear"><i class="bi bi-eraser me-1"></i>Limpiar</button>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <table id="DataTable" class="table table-dense w-100">
                <thead>
                    <tr>
                        <th>N°</th>
                        <th>Programación</th>
                        <th>Zona</th>
                        <th>Conductor</th>
                        <th>Vehículo</th>
                        <th>Estado</th>
                        <th>Inicio</th>
                        <th>Duración</th>
                        <th>Distancia</th>
                        <th>Incidencias</th>
                        <th>Calificación</th>
                        <th width="70"></th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>

    @include('admin.partials.crud-drawer')
@stop

@section('js')
    @include('admin.partials.crud-scripts', [
        'routeName' => 'admin.tours',
        'icon' => 'bi-signpost-2',
        'titleNew' => 'Recorrido',
        'subtitleNew' => '',
        'titleEdit' => 'Recorrido',
        'columns' => [
            ['data' => 'id', 'name' => 'id'],
            ['data' => 'date', 'name' => 'date', 'orderable' => false, 'searchable' => false],
            ['data' => 'zone', 'name' => 'zone', 'orderable' => false, 'searchable' => false],
            ['data' => 'driver', 'name' => 'driver', 'orderable' => false, 'searchable' => false],
            ['data' => 'vehicle', 'name' => 'vehicle', 'orderable' => false, 'searchable' => false],
            ['data' => 'state', 'name' => 'state', 'orderable' => false, 'searchable' => false],
            ['data' => 'started_at', 'name' => 'started_at'],
            ['data' => 'duration', 'name' => 'duration', 'orderable' => false, 'searchable' => false],
            ['data' => 'distance', 'name' => 'distance', 'orderable' => false, 'searchable' => false],
            ['data' => 'incidents', 'name' => 'incidents', 'orderable' => false, 'searchable' => false],
            ['data' => 'rating', 'name' => 'rating', 'orderable' => false, 'searchable' => false],
            '~actions',
        ],
        'order' => [[6, 'desc'], [0, 'desc']], // el más reciente primero
        'ajaxData' => 'function (d) {
            d.from = $("#filterFrom").val();
            d.to = $("#filterTo").val();
            d.zone = $("#filterZone").val();
            d.state = $("#filterState").val();
        }',
    ])
    <script>
        $(function () {
            const defaultFrom = @json(now()->subDays(30)->toDateString());
            const defaultTo = @json(now()->toDateString());

            $('#filterFrom, #filterTo, #filterZone, #filterState').on('change', function () { window.crudTable.ajax.reload(); });
            $('#btnClear').on('click', function () {
                $('#filterFrom').val(defaultFrom);
                $('#filterTo').val(defaultTo);
                $('#filterZone, #filterState').val('');
                window.crudTable.ajax.reload();
            });
        });
    </script>
    @include('admin.partials.auto-refresh')
@stop
