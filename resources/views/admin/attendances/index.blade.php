@extends('adminlte::page')

@section('title', 'Asistencias | RSU Reciclaje')

@section('plugins.Datatables', true)
@section('plugins.TomSelect', true)

@section('content_header')
    <h1>Asistencias</h1>
@stop

@section('content')
    <div class="row mb-3">
        <div class="col-md-4">
            <div class="card text-bg-success mb-0">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <div class="fs-1 fw-bold lh-1">{{ $presentToday }} <span class="fs-5 fw-normal">de {{ $personnelTotal }}</span></div>
                        <div class="mt-2">Con asistencia hoy</div>
                    </div>
                    <i class="bi bi-calendar-check" style="font-size:3rem; opacity:.5"></i>
                </div>
            </div>
        </div>
        <div class="col-md-8 d-flex align-items-center">
            <p class="text-muted mb-0">
                El personal marca su asistencia con DNI y clave en
                <a href="{{ route('attendance.mark') }}" target="_blank">{{ route('attendance.mark') }}</a>.
                Desde aquí puede consultar por persona y rango de fechas, o registrar y corregir asistencias manualmente.
            </p>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="card-title m-0">Registro de asistencias</h4>
            <button type="button" class="btn btn-success" id="btnNuevo">
                <i class="bi bi-plus-circle"></i> Registro manual
            </button>
        </div>
        <div class="card-body">
            <div class="row g-2 align-items-end mb-3">
                <div class="col-md-4">
                    <label for="filterUser" class="form-label">Personal</label>
                    {!! Form::select('filter_user', $personnel, null, ['id' => 'filterUser', 'class' => 'form-select', 'placeholder' => 'Todo el personal']) !!}
                </div>
                <div class="col-6 col-md-2">
                    <label for="filterFrom" class="form-label">Desde</label>
                    <input type="date" id="filterFrom" class="form-control" value="{{ $today }}">
                </div>
                <div class="col-6 col-md-2">
                    <label for="filterTo" class="form-label">Hasta</label>
                    <input type="date" id="filterTo" class="form-control" value="{{ $today }}">
                </div>
                <div class="col-md-4 d-flex gap-2">
                    <button type="button" class="btn btn-primary" id="btnFiltrar"><i class="bi bi-funnel"></i> Filtrar</button>
                    <button type="button" class="btn btn-outline-secondary" id="btnHoy">Hoy</button>
                    <button type="button" class="btn btn-outline-secondary" id="btnTodo">Todo</button>
                </div>
            </div>

            <table id="DataTable" class="table table-striped table-hover w-100">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Personal</th>
                        <th>DNI</th>
                        <th>Entrada</th>
                        <th>Salida</th>
                        <th>Origen</th>
                        <th width="20">Edit</th>
                        <th width="20">Elim</th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>

    @include('admin.partials.crud-modal', ['size' => ''])
@stop

@section('js')
    <script>
        // Filtros del listado: los lee el JS común en cada consulta a la tabla.
        window.crudFilters = function () {
            return {
                user_id: $('#filterUser').val(),
                from: $('#filterFrom').val(),
                to: $('#filterTo').val()
            };
        };
    </script>

    @include('admin.partials.crud-scripts', [
        'routeName' => 'admin.attendances',
        'titleNew' => 'Registro manual de asistencia',
        'titleEdit' => 'Editar asistencia',
        'columns' => [
            'date',
            'user.name',
            ['data' => 'user.dni', 'name' => 'user.dni', 'orderable' => false],
            'check_in',
            'check_out',
            ['data' => 'source_badge', 'name' => 'source_badge', 'searchable' => false],
            '~edit', '~delete',
        ],
        'order' => [[0, 'desc']],
    ])

    <script>
        $(function () {
            const filterUser = new TomSelect('#filterUser', { maxOptions: 500, allowEmptyOption: true });
            const today = @json($today);

            $('#btnFiltrar').on('click', function () {
                window.crudTable.ajax.reload();
            });

            $('#btnHoy').on('click', function () {
                filterUser.clear(true);
                $('#filterFrom, #filterTo').val(today);
                window.crudTable.ajax.reload();
            });

            $('#btnTodo').on('click', function () {
                filterUser.clear(true);
                $('#filterFrom, #filterTo').val('');
                window.crudTable.ajax.reload();
            });

            $('#filterUser, #filterFrom, #filterTo').on('change', function () {
                window.crudTable.ajax.reload();
            });
        });
    </script>
@stop
