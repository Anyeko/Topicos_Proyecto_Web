@extends('adminlte::page')

@section('title', 'Feriados | Sistema RSU')

@section('plugins.Datatables', true)

@section('content')
    @include('admin.partials.list-header', [
        'eyebrow' => 'Programación',
        'title' => 'Feriados',
        'lead' => 'Los feriados activos afectan la programación: en esas fechas no se generan recorridos.',
        'button' => 'Nuevo feriado',
        'extra' => \App\Support\Permissions::allows(auth()->user(), 'admin.holidays.load')
            ? '<button type="button" class="btn btn-success" id="btnLoadHolidays"><i class="bi bi-calendar-check me-1"></i>Cargar feriados Perú</button>'
            : '',
    ])

    <div class="kpi-grid">
        <div class="kpi kpi-blue"><b id="kpiTotal">{{ $stats['total'] }}</b><span>Total feriados</span><i class="bi bi-calendar3"></i></div>
        <div class="kpi kpi-green"><b id="kpiActive">{{ $stats['active'] }}</b><span>Feriados activos</span><i class="bi bi-check-circle"></i></div>
        <div class="kpi kpi-amber"><b id="kpiUpcoming">{{ $stats['upcoming'] }}</b><span>Próximos feriados <small>(en {{ \App\Models\Holiday::UPCOMING_DAYS }} días)</small></span><i class="bi bi-hourglass-split"></i></div>
        <div class="kpi kpi-teal"><b id="kpiYear">{{ $stats['year'] }}</b><span>Año actual</span><i class="bi bi-calendar-event"></i></div>
    </div>

    <div class="card filter-card">
        <div class="card-body filter-bar">
            <div>
                <label class="form-label" for="filterFrom">Fecha inicio</label>
                <input type="date" id="filterFrom" class="form-control">
            </div>
            <div>
                <label class="form-label" for="filterTo">Fecha fin</label>
                <input type="date" id="filterTo" class="form-control">
            </div>
            <div>
                <label class="form-label" for="filterStatus">Estado</label>
                <select id="filterStatus" class="form-select">
                    <option value="">Todos</option>
                    <option value="1">Activo</option>
                    <option value="0">Inactivo</option>
                </select>
            </div>
            <div class="filter-actions">
                <button type="button" class="btn btn-primary" id="btnFilter"><i class="bi bi-funnel me-1"></i>Filtrar</button>
                <button type="button" class="btn btn-ghost" id="btnClear"><i class="bi bi-eraser me-1"></i>Limpiar</button>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <table id="DataTable" class="table table-dense w-100">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Descripción</th>
                        <th>Estado</th>
                        <th>Día</th>
                        <th>Registro</th>
                        <th>Modificación</th>
                        <th width="120"></th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>

    @include('admin.partials.crud-drawer')
@stop

@section('js')
    @include('admin.partials.crud-scripts', [
        'routeName' => 'admin.holidays',
        'icon' => 'bi-flag',
        'titleNew' => 'Nuevo día feriado',
        'titleEdit' => 'Editar día feriado',
        'columns' => [
            'date',
            'description',
            'status',
            '~weekday',
            'created_at',
            'updated_at',
            '~actions',
        ],
        'order' => [[0, 'asc']],
        'ajaxData' => 'function (d) {
            d.from = $("#filterFrom").val();
            d.to = $("#filterTo").val();
            d.status = $("#filterStatus").val();
        }',
        'tableOptions' => ['searching' => true],
    ])
    <script>
        $(function () {
            const loadUrl = @json(route('admin.holidays.load'));
            const reload = function () { window.crudTable.ajax.reload(); };

            // ---- Resumen de arriba: se actualiza con cada consulta del listado ------------------------------------
            window.crudTable.on('xhr.dt', function (e, settings, json) {
                if (json && json.stats) {
                    $('#kpiTotal').text(json.stats.total);
                    $('#kpiActive').text(json.stats.active);
                    $('#kpiUpcoming').text(json.stats.upcoming);
                    $('#kpiYear').text(json.stats.year);
                }
            });

            // ---- Filtros -------------------------------------------------------------------------------------------
            $('#btnFilter').on('click', reload);
            $('#filterFrom, #filterTo, #filterStatus').on('change', reload);
            $('#btnClear').on('click', function () {
                $('#filterFrom, #filterTo, #filterStatus').val('');
                reload();
            });

            // ---- Activar o desactivar desde el listado (sin abrir el formulario) -----------------------------------
            $(document).on('submit', '.frmToggle', function (e) {
                e.preventDefault();
                const $button = $(this).find('button').prop('disabled', true);

                $.post($(this).attr('action'), $(this).serialize())
                    .done(function (response) {
                        window.crudTable.ajax.reload(null, false);
                        window.crudShowSuccess(response.message);
                    })
                    .fail(function (xhr) {
                        $button.prop('disabled', false);
                        window.crudShowError(xhr, 'No se pudo cambiar el estado del feriado.');
                    });
            });

            // ---- Cargar feriados oficiales del Perú ---------------------------------------------------------------
            $('#btnLoadHolidays').on('click', function () {
                Swal.fire({
                    title: '¿Cargar feriados de Perú?',
                    text: 'Se consultará el servicio Nager.Date y se cargarán los feriados oficiales del Perú del año actual (si no hay conexión, se usará la lista incluida en el sistema). Los que ya estén registrados no se modifican.',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#0372ae',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Sí, cargar',
                    cancelButtonText: 'Cancelar'
                }).then(function (result) {
                    if (!result.isConfirmed) {
                        return;
                    }
                    // La consulta al servicio puede tardar unos segundos: el botón queda bloqueado mientras tanto.
                    const $button = $('#btnLoadHolidays').prop('disabled', true);

                    $.post(loadUrl, { _token: $('meta[name="csrf-token"]').attr('content') })
                        .done(function (response) {
                            reload();

                            // Si se usó la lista del sistema (sin conexión con el servicio), el aviso se queda hasta que se lea.
                            if (response.source === 'local') {
                                Swal.fire({ icon: 'info', title: 'Feriados cargados', text: response.message, confirmButtonColor: '#0372ae', confirmButtonText: 'Entendido' });
                            } else {
                                window.crudShowSuccess(response.message);
                            }
                        })
                        .fail(function (xhr) {
                            window.crudShowError(xhr, 'No se pudieron cargar los feriados.');
                        })
                        .always(function () {
                            $button.prop('disabled', false);
                        });
                });
            });

            // ---- Formulario: día de la semana de la fecha elegida ---------------------------------------------------
            const WEEKDAYS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];

            function showWeekday() {
                const value = $('#holidayForm [name="date"]').val();
                const parts = value ? value.split('-').map(Number) : null;
                $('#holidayWeekday').text(parts ? WEEKDAYS[new Date(Date.UTC(parts[0], parts[1] - 1, parts[2])).getUTCDay()] : 'seleccione una fecha');
            }

            window.holidayFormReady = showWeekday;
            $(document).on('input change', '#holidayForm [name="date"]', showWeekday);
        });
    </script>
@stop
