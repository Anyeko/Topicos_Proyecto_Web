@extends('adminlte::page')

@section('title', 'Asistencias | Sistema RSU')

@section('plugins.Datatables', true)

@section('content')
    @include('admin.partials.list-header', [
        'eyebrow' => 'Personal',
        'title' => 'Asistencias',
        'lead' => 'Control diario: de esto depende que un vehículo pueda iniciar su recorrido.',
        'button' => 'Registrar asistencia',
        'extra' => '<a href="' . route('attendance.mark') . '" target="_blank" rel="noopener" class="btn btn-ghost">'
            . '<i class="bi bi-box-arrow-up-right me-1"></i>Módulo de marcación</a>',
    ])

    <div class="card filter-card">
        <div class="card-body filter-bar">
            <div>
                <label class="form-label" for="filterFrom">Desde</label>
                <input type="date" id="filterFrom" class="form-control" value="{{ now()->toDateString() }}">
            </div>
            <div>
                <label class="form-label" for="filterTo">Hasta</label>
                <input type="date" id="filterTo" class="form-control" value="{{ now()->toDateString() }}">
            </div>
            <div class="filter-grow">
                <label class="form-label" for="filterPerson">Buscar personal</label>
                <input type="text" id="filterPerson" class="form-control" placeholder="DNI, nombre o apellido" autocomplete="off">
            </div>
            <div class="filter-actions">
                <button type="button" class="btn btn-primary" id="btnFilter"><i class="bi bi-funnel me-1"></i>Filtrar</button>
                <button type="button" class="btn btn-ghost" id="btnClear"><i class="bi bi-eraser me-1"></i>Hoy</button>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <table id="DataTable" class="table table-dense w-100">
                <thead>
                    <tr>
                        <th>DNI</th>
                        <th>Personal</th>
                        <th>Fecha y hora</th>
                        <th>Tipo</th>
                        <th>Estado</th>
                        <th>Turno</th>
                        <th>Notas</th>
                        <th>Registro</th>
                        <th>Modificación</th>
                        <th width="110"></th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>

    @include('admin.partials.crud-drawer', ['size' => 'drawer-lg'])
@stop

@section('js')
    @include('admin.partials.person-picker-scripts')
    @include('admin.partials.crud-scripts', [
        'routeName' => 'admin.attendances',
        'icon' => 'bi-person-check',
        'titleNew' => 'Registrar asistencia',
        'titleEdit' => 'Editar asistencia',
        'columns' => [
            ['data' => 'dni', 'name' => 'dni', 'searchable' => false],
            ['data' => 'person', 'name' => 'person', 'searchable' => false],
            'marked_at',
            'type',
            'status',
            ['data' => 'schedule', 'name' => 'schedule', 'searchable' => false],
            'notes',
            'created_at',
            'updated_at',
            '~actions',
        ],
        'order' => [[2, 'desc']],
        // El listado abre siempre en el día de hoy; con el filtro se puede retroceder.
        'ajaxData' => 'function (d) {
            d.from = $("#filterFrom").val();
            d.to = $("#filterTo").val();
            d.person = $("#filterPerson").val();
        }',
        'tableOptions' => ['searching' => false],
    ])
    <script>
        $(function () {
            const previewUrl = @json(route('admin.attendances.preview'));
            const today = @json(now()->toDateString());
            let previewRequest = 0;

            // ---- Filtros del listado ---------------------------------------------------------------------
            const reload = function () { window.crudTable.ajax.reload(); };

            $('#btnFilter').on('click', reload);
            $('#filterFrom, #filterTo').on('change', reload);
            $('#filterPerson').on('keydown', function (event) {
                if (event.key === 'Enter') {
                    reload();
                }
            });
            $('#btnClear').on('click', function () {
                $('#filterFrom, #filterTo').val(today);
                $('#filterPerson').val('');
                reload();
            });

            // ---- Formulario: ficha de la persona, turno y tipo automáticos --------------------------------
            function setAuto(schedule, type) {
                $('#autoSchedule').val(schedule);
                $('#autoType').val(type);
            }

            function fillCard(data) {
                const person = data.person;

                $('#pcPhoto').attr('src', person.photo);
                $('#pcName').text(person.name);
                $('#pcRole').text(person.position ?? '');
                $('#pcDni').text(person.dni);
                $('#pcPhone').text(person.phone || 'No registrado');
                $('#pcEmail').text(person.email);
                $('#pcContract').text(data.contract || 'Sin contrato vigente en esta fecha')
                    .toggleClass('text-warn', !data.contract);

                const $marks = $('#pcMarks').empty();
                if (!data.marks.length) {
                    $marks.append($('<li class="pc-none">').text('No hay registros para este día.'));
                }
                data.marks.forEach(function (mark) {
                    $marks.append($('<li>')
                        .append($('<b>').text(mark.time))
                        .append(document.createTextNode(' · ' + (mark.type || 'Ausente') + ' · ' + mark.status)));
                });

                $('#personCard').prop('hidden', false);
            }

            function refreshPreview() {
                const $form = $('#attendanceForm');
                if (!$form.length) {
                    return;
                }

                const userId = $form.find('[name="user_id"]').val();
                const date = $form.find('[name="date"]').val();
                const time = $form.find('[name="time"]').val();

                if (!userId || !date || !time) {
                    $('#personCard').prop('hidden', true);
                    setAuto('—', '—');
                    return;
                }

                const mine = ++previewRequest;
                $.getJSON(previewUrl, { user_id: userId, date: date, time: time, ignore: $form.data('ignore') || '' })
                    .done(function (data) {
                        if (mine !== previewRequest) {
                            return;
                        }

                        const absent = $form.find('[name="status"]').val() === 'ausente';

                        fillCard(data);
                        $('#pcHint').text(data.hint).prop('hidden', absent);
                        setAuto(data.schedule || 'Ningún turno cubre esta hora', absent ? 'No aplica' : data.type_label);
                    })
                    .fail(function () {
                        $('#personCard').prop('hidden', true);
                        setAuto('—', '—');
                    });
            }

            // El formulario llega por AJAX: al cargarlo (alta o edición) se calcula la ficha una vez.
            window.attendanceFormReady = refreshPreview;

            $(document).on('change input',
                '#attendanceForm [name="user_id"], #attendanceForm [name="date"], #attendanceForm [name="time"], #attendanceForm [name="status"]',
                refreshPreview);
        });
    </script>
@stop
