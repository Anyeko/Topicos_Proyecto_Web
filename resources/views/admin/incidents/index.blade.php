@extends('adminlte::page')

@section('title', 'Incidencias')

@section('plugins.Datatables', true)

@section('css')
    @include('admin.tours.partials.styles')
@stop

@section('content')
    @include('admin.partials.list-header', [
        'eyebrow' => 'Monitoreo',
        'title' => 'Incidencias',
        'lead' => 'Lo que los conductores reportan desde la app durante su recorrido (vía bloqueada, falla del vehículo, residuos acumulados...), con su foto y el lugar donde ocurrió.',
        'button' => '',
    ])

    <div class="card filter-card">
        <div class="card-body filter-bar">
            <div>
                <label class="form-label" for="filterFrom">Desde</label>
                <input type="date" id="filterFrom" class="form-control" value="{{ now()->subDays(30)->toDateString() }}">
            </div>
            <div>
                <label class="form-label" for="filterTo">Hasta</label>
                <input type="date" id="filterTo" class="form-control" value="{{ now()->toDateString() }}">
            </div>
            <div class="filter-grow">
                <label class="form-label" for="filterType">Tipo de incidencia</label>
                {!! Form::select('filterType', $types, null, ['class' => 'form-select', 'id' => 'filterType', 'placeholder' => 'Todos los tipos']) !!}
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
                        <th>Fecha</th>
                        <th>Tipo</th>
                        <th>Nota</th>
                        <th>Recorrido</th>
                        <th>Conductor</th>
                        <th>Foto</th>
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
        'routeName' => 'admin.incidents',
        'icon' => 'bi-exclamation-triangle',
        'titleNew' => 'Incidencia',
        'subtitleNew' => '',
        'titleEdit' => 'Incidencia',
        'columns' => [
            ['data' => 'id', 'name' => 'id'],
            ['data' => 'reported_at', 'name' => 'reported_at'],
            ['data' => 'type', 'name' => 'type'],
            ['data' => 'note', 'name' => 'note', 'orderable' => false],
            ['data' => 'tour', 'name' => 'tour', 'orderable' => false, 'searchable' => false],
            ['data' => 'driver', 'name' => 'driver', 'orderable' => false, 'searchable' => false],
            ['data' => 'photo', 'name' => 'photo', 'orderable' => false, 'searchable' => false],
            '~actions',
        ],
        'order' => [[1, 'desc'], [0, 'desc']], // la más reciente primero
        'ajaxData' => 'function (d) {
            d.from = $("#filterFrom").val();
            d.to = $("#filterTo").val();
            d.type = $("#filterType").val();
        }',
    ])
    <script>
        $(function () {
            const defaultFrom = @json(now()->subDays(30)->toDateString());
            const defaultTo = @json(now()->toDateString());

            $('#filterFrom, #filterTo, #filterType').on('change', function () { window.crudTable.ajax.reload(); });
            $('#btnClear').on('click', function () {
                $('#filterFrom').val(defaultFrom);
                $('#filterTo').val(defaultTo);
                $('#filterType').val('');
                window.crudTable.ajax.reload();
            });
        });
    </script>
    @include('admin.partials.auto-refresh')
@stop
