@extends('adminlte::page')

@section('title', 'Programación | Sistema RSU')

@section('plugins.Datatables', true)
@section('plugins.DatatablesButtons', true)

@section('content')
    @include('admin.partials.list-header', [
        'eyebrow' => 'Programación',
        'title' => 'Programaciones',
        'lead' => 'La programación de cada día: qué zona recorre qué vehículo, en qué turno y con qué personal. Abre en el día de hoy.',
        'button' => 'Nueva programación',
        'extra' => '<a href="' . route('admin.index') . '" class="btn btn-ghost"><i class="bi bi-house me-1"></i>Ir al inicio</a>'
            . '<button type="button" class="btn btn-outline-primary" id="btnMass"><i class="bi bi-layers me-1"></i>Programación masiva</button>',
    ])

    <div class="card filter-card">
        <div class="card-body filter-bar">
            <div>
                <label class="form-label" for="filterFrom">Fecha de inicio</label>
                <input type="date" id="filterFrom" class="form-control" value="{{ now()->toDateString() }}">
            </div>
            <div>
                <label class="form-label" for="filterTo">Fecha de fin</label>
                <input type="date" id="filterTo" class="form-control" value="{{ now()->toDateString() }}">
            </div>
            <div class="filter-grow">
                <label class="form-label" for="filterZone">Zona</label>
                {!! Form::select('filterZone', $zones, null, ['class' => 'form-select', 'id' => 'filterZone', 'placeholder' => 'Todas las zonas']) !!}
            </div>
            <div class="filter-grow">
                <label class="form-label" for="filterSchedule">Turno</label>
                {!! Form::select('filterSchedule', $schedules, null, ['class' => 'form-select', 'id' => 'filterSchedule', 'placeholder' => 'Todos los turnos']) !!}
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
                        <th>Orden</th>
                        <th>Fecha</th>
                        <th>Estado</th>
                        <th>Zona</th>
                        <th>Turno</th>
                        <th>Vehículo</th>
                        <th>Conductor</th>
                        <th>Ayudantes</th>
                        <th>Registro</th>
                        <th>Modificación</th>
                        <th width="170"></th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>

    @include('admin.partials.crud-drawer', ['size' => 'drawer-lg'])
@stop

@section('js')
    @include('admin.partials.person-picker-scripts')
    @include('admin.partials.crew-scripts')
    @include('admin.partials.crud-scripts', [
        'routeName' => 'admin.programmings',
        'icon' => 'bi-calendar-check',
        'titleNew' => 'Nueva programación',
        'titleEdit' => 'Modificar programación',
        // El listado se arma en el navegador (con el rango de fechas elegido llegan todas las filas): así Excel, PDF e
        // Imprimir sacan todo lo filtrado y no solo la página que se ve.
        'columns' => [
            ['data' => 'date_iso', 'name' => 'date_iso', 'visible' => false, 'searchable' => false, 'className' => 'col-order'],
            ['data' => 'date', 'name' => 'date', 'orderData' => [0]],
            'status',
            'zone',
            'schedule',
            'vehicle',
            'driver',
            'assistants',
            ['data' => 'created_at', 'name' => 'created_at', 'visible' => false],
            ['data' => 'updated_at', 'name' => 'updated_at', 'visible' => false],
            '~actions',
        ],
        'order' => [[0, 'asc']],
        'ajaxData' => 'function (d) {
            d.from = $("#filterFrom").val();
            d.to = $("#filterTo").val();
            d.zone = $("#filterZone").val();
            d.schedule = $("#filterSchedule").val();
            d.start = 0;
            d.length = -1;
        }',
        'tableOptions' => [
            'serverSide' => false,
            'pageLength' => 25,
            'layout' => [
                'topStart' => ['buttons' => [
                    ['extend' => 'excel', 'text' => '<i class="bi bi-file-earmark-excel me-1"></i>Excel', 'className' => 'btn btn-sm btn-success', 'title' => 'Programaciones', 'exportOptions' => ['columns' => ':visible:not(.actions-cell)']],
                    ['extend' => 'pdf', 'text' => '<i class="bi bi-file-earmark-pdf me-1"></i>PDF', 'className' => 'btn btn-sm btn-danger', 'title' => 'Programaciones', 'orientation' => 'landscape', 'exportOptions' => ['columns' => ':visible:not(.actions-cell)']],
                    ['extend' => 'print', 'text' => '<i class="bi bi-printer me-1"></i>Imprimir', 'className' => 'btn btn-sm btn-dark', 'title' => 'Programaciones', 'exportOptions' => ['columns' => ':visible:not(.actions-cell)']],
                    ['extend' => 'colvis', 'text' => '<i class="bi bi-layout-three-columns me-1"></i>Columnas', 'className' => 'btn btn-sm btn-secondary', 'columns' => ':not(.actions-cell):not(.col-order)'],
                ]],
                'topEnd' => 'search',
                'bottomStart' => ['pageLength', 'info'],
                'bottomEnd' => 'paging',
            ],
        ],
    ])
    <script>
        $(function () {
            // El listado abre en el día de hoy (lo que interesa ver es lo programado para el día); con las fechas se puede cambiar.
            const today = @json(now()->toDateString());
            const showUrl = @json(route('admin.programmings.show', '__ID__'));
            const massUrl = @json(route('admin.programmings.mass'));
            const esc = (text) => $('<div>').text(text ?? '').html();
            const reload = function () { window.crudTable.ajax.reload(); };

            // ---- Filtros ---------------------------------------------------------------------------------------------
            $('#filterFrom, #filterTo, #filterZone, #filterSchedule').on('change', reload);
            $('#btnClear').on('click', function () {
                $('#filterFrom, #filterTo').val(today);
                $('#filterZone, #filterSchedule').val('');
                reload();
            });

            // ---- Detalle, masiva y finalizar -------------------------------------------------------------------------
            $(document).on('click', '.btnDetalle', function () {
                window.crudOpenForm(showUrl.replace('__ID__', $(this).data('id')), 'Detalle de la programación', 'Datos del recorrido e historial de cambios.');
            });

            $('#btnMass').on('click', function () {
                window.crudOpenForm(massUrl, 'Programación masiva', 'Programe varios grupos a la vez para un mismo rango de fechas.');
            });

            $(document).on('submit', '.frmFinish', function (e) {
                e.preventDefault();
                const $form = $(this);

                Swal.fire({
                    title: '¿Finalizar esta programación?',
                    text: 'Se marcará como realizada y ya no podrá modificarse ni eliminarse. Todo el personal debe tener su asistencia registrada ese día.',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#0372ae',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Sí, finalizar',
                    cancelButtonText: 'Cancelar'
                }).then(function (result) {
                    if (!result.isConfirmed) {
                        return;
                    }
                    $.post($form.attr('action'), $form.serialize())
                        .done(function (response) {
                            reload();
                            window.crudShowSuccess(response.message);
                        })
                        .fail(function (xhr) {
                            window.crudShowError(xhr, 'No se pudo finalizar la programación.');
                        });
                });
            });

            // ---- Aviso de «Validar disponibilidad» -----------------------------------------------------------------
            const list = (items) => '<ul>' + items.map((item) => '<li>' + esc(item) + '</li>').join('') + '</ul>';

            // Notas bajo el resultado: feriados que se omiten y advertencias (p. ej. días que la zona ya tenía programados).
            function notesHtml(plan) {
                const skipped = plan.skipped;
                const feriados = skipped.length
                    ? '<div class="pb-note"><i class="bi bi-flag-fill"></i> Se omiten ' + skipped.length + (skipped.length === 1 ? ' feriado: ' : ' feriados: ')
                        + skipped.map((s) => esc(s.date + ' (' + s.description + ')')).join(', ') + '</div>'
                    : '';

                return feriados + plan.warnings.map((w) => '<div class="pb-note"><i class="bi bi-exclamation-triangle-fill"></i> ' + esc(w) + '</div>').join('');
            }

            function errorsHtml(plan) {
                const suggestions = plan.suggestions.map((s) => (s.indexOf('Reemplazar') === 0 ? 'Sugerencia: ' : '') + s);

                return '<div class="pb-title"><i class="bi bi-exclamation-triangle-fill"></i> Hay errores que corregir</div>' + list(plan.errors)
                    + (suggestions.length ? '<div class="pb-title pb-gap"><i class="bi bi-lightbulb-fill"></i> Sugerencias:</div>' + list(suggestions) : '')
                    + notesHtml(plan);
            }

            function setBanner($banner, kind, html) {
                $banner.attr('class', 'plan-banner is-' + kind).html(html).prop('hidden', false);
            }

            // Los datos del formulario sin «_method»: las rutas de validar son POST aunque se esté modificando.
            function plainData($form) {
                return $form.serializeArray().filter((item) => item.name !== '_method');
            }

            // =========================================================================================================
            // Formulario de programación (individual y modificación)
            // =========================================================================================================
            let groups = [];
            let planShown = false;

            function markDirty() {
                $('#btnSaveProgramming').prop('disabled', true);
                if (planShown) {
                    setBanner($('#planBanner'), 'info', '<div class="pb-title"><i class="bi bi-info-circle-fill"></i> Los datos han cambiado. Valide la disponibilidad nuevamente.</div>');
                }
            }

            function renderPlan(plan, creating) {
                planShown = true;

                if (plan.ok) {
                    setBanner($('#planBanner'), 'ok', '<div class="pb-title"><i class="bi bi-check-circle-fill"></i> Todo está correcto. Puede guardar la programación.</div>'
                        + (creating ? '<div class="pb-sub">Se generarán ' + plan.count + (plan.count === 1 ? ' programación.' : ' programaciones.') + '</div>' : '')
                        + notesHtml(plan));
                } else {
                    setBanner($('#planBanner'), 'bad', errorsHtml(plan));
                }

                $('#btnSaveProgramming').prop('disabled', !plan.ok);
            }

            function showGroupResults(term) {
                const $box = $('#groupResults').empty();
                const text = term.trim().toLowerCase();
                const found = groups.filter((g) => !text || (g.name + ' ' + g.zone + ' ' + g.schedule).toLowerCase().indexOf(text) !== -1);

                if (!found.length) {
                    $box.append($('<div class="picker-empty">').text('Sin coincidencias.'));
                }
                found.forEach(function (group) {
                    $('<button type="button" class="picker-item">')
                        .data('group', group)
                        .append($('<span class="picker-name">').text(group.name))
                        .append($('<small>').text(group.zone + ' · ' + group.schedule + ' · ' + group.plate + ' · ' + group.days_label))
                        .appendTo($box);
                });
                $box.prop('hidden', false);
            }

            // Al elegir un grupo se traen su turno, vehículo, días y personal; todo se puede cambiar antes de guardar.
            function chooseGroup(group) {
                const $form = $('#programmingForm');

                $('#groupId').val(group.id);
                $('#groupSearch').val(group.name);
                $('#groupClear').prop('hidden', false);
                $('#groupResults').prop('hidden', true);
                $('#sumGroup').text(group.name);
                $('#sumZone').text(group.zone);
                $('#planSummary').prop('hidden', false);

                $form.find('[name="schedule_id"]').val(group.schedule_id);
                $form.find('#crewVehicle').val(group.vehicle_id);
                window.crewFill($form, group.driver, group.assistants);
                $form.find('[name="days[]"]').each(function () {
                    $(this).prop('checked', group.days.indexOf(Number(this.value)) !== -1);
                });

                markDirty();
            }

            window.programmingFormReady = function () {
                const $form = $('#programmingForm');
                const initial = JSON.parse($form.find('#crewInitial').text());
                const raw = $form.find('#groupsData').text();

                groups = raw ? JSON.parse(raw) : [];
                planShown = false;

                window.crewFill($form, initial.driver, initial.assistants);

                // Guardar vuelve a validar en el servidor; si algo cambió desde que se validó, el aviso aparece aquí.
                $form.off('submit.programming').on('submit.programming', function (e) {
                    e.preventDefault();
                    e.stopPropagation(); // el guardado genérico del panel no sirve: los avisos van en el recuadro de arriba
                    const $submit = $('#btnSaveProgramming').prop('disabled', true);

                    $.ajax({ url: $form.attr('action'), type: 'POST', data: new FormData(this), processData: false, contentType: false })
                        .done(function (response) {
                            window.crudDrawer.hide();
                            reload();
                            window.crudShowSuccess(response.message);
                        })
                        .fail(function (xhr) {
                            if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.plan) {
                                renderPlan(xhr.responseJSON.plan, !$form.find('[name="date"]').length);
                            } else {
                                window.crudShowError(xhr, 'La programación no se pudo guardar.');
                                $submit.prop('disabled', false);
                            }
                        });
                });
            };

            $(document).on('click', '#btnValidatePlan', function () {
                const $form = $('#programmingForm');
                const $button = $(this).prop('disabled', true);

                $.post($form.data('validate-url'), plainData($form))
                    .done(function (plan) { renderPlan(plan, !$form.find('[name="date"]').length); })
                    .fail(function (xhr) { window.crudShowError(xhr, 'No se pudo validar la disponibilidad.'); })
                    .always(function () { $button.prop('disabled', false); });
            });

            $(document).on('input change', '#programmingForm :input', function () {
                if (this.id !== 'btnValidatePlan' && this.id !== 'groupSearch') {
                    markDirty();
                }
            });

            // ---- Buscador de grupos ---------------------------------------------------------------------------------
            $(document).on('focus input', '#groupSearch', function () {
                showGroupResults(this.value);
            });

            $(document).on('click', '#groupResults .picker-item', function () {
                chooseGroup($(this).data('group'));
            });

            $(document).on('click', '#groupClear', function () {
                $('#groupId').val('');
                $('#groupSearch').val('').trigger('focus');
                $(this).prop('hidden', true);
                $('#planSummary').prop('hidden', true);
                markDirty();
            });

            $(document).on('click', function (event) {
                if (!$(event.target).closest('#groupPicker').length) {
                    $('#groupResults').prop('hidden', true);
                }
            });

            // =========================================================================================================
            // Programación masiva
            // =========================================================================================================
            function renderMass(plan) {
                const $banner = $('#massBanner');
                $('#massForm .mass-result').prop('hidden', true).empty();
                $('#massForm .mass-group').removeClass('is-ok is-bad');

                if (!plan.groups.length) {
                    setBanner($banner, 'bad', '<div class="pb-title"><i class="bi bi-exclamation-triangle-fill"></i> Hay errores que corregir</div>' + list(plan.errors));
                    $('#btnSaveMass').prop('disabled', true);
                    return;
                }

                plan.groups.forEach(function (group) {
                    const $row = $('#massForm .mass-group[data-id="' + group.id + '"]');
                    const $result = $row.find('.mass-result');

                    $row.addClass(group.ok ? 'is-ok' : 'is-bad');
                    $result.html(group.ok
                        ? '<div class="pb-title"><i class="bi bi-check-circle-fill"></i> Se generarán ' + group.count + (group.count === 1 ? ' programación' : ' programaciones') + '</div>' + notesHtml(group)
                        : errorsHtml(group)).prop('hidden', false);
                });

                const count = plan.groups.length;

                setBanner($banner, plan.ok ? 'ok' : 'bad', plan.ok
                    ? '<div class="pb-title"><i class="bi bi-check-circle-fill"></i> Todo está correcto. Puede guardar la programación.</div>'
                        + '<div class="pb-sub">Se generarán ' + plan.total + (plan.total === 1 ? ' programación' : ' programaciones') + ' de ' + count + (count === 1 ? ' grupo.' : ' grupos.') + '</div>'
                    : '<div class="pb-title"><i class="bi bi-exclamation-triangle-fill"></i> Hay grupos con errores</div>'
                        + '<div class="pb-sub">Corrija los grupos marcados en rojo o quítelos de la selección para poder guardar.</div>');
                $('#btnSaveMass').prop('disabled', !plan.ok);
            }

            let massShown = false;

            window.massFormReady = function () {
                const $form = $('#massForm');
                massShown = false;

                $form.off('submit.mass').on('submit.mass', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    const $submit = $('#btnSaveMass').prop('disabled', true);

                    $.ajax({ url: $form.attr('action'), type: 'POST', data: new FormData(this), processData: false, contentType: false })
                        .done(function (response) {
                            window.crudDrawer.hide();
                            reload();
                            window.crudShowSuccess(response.message);
                        })
                        .fail(function (xhr) {
                            if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.plan) {
                                renderMass(xhr.responseJSON.plan);
                            } else {
                                window.crudShowError(xhr, 'Las programaciones no se pudieron guardar.');
                                $submit.prop('disabled', false);
                            }
                        });
                });
            };

            $(document).on('click', '#btnValidateMass', function () {
                const $form = $('#massForm');
                const $button = $(this).prop('disabled', true);

                $.post($form.data('validate-url'), plainData($form))
                    .done(function (plan) { massShown = true; renderMass(plan); })
                    .fail(function (xhr) { window.crudShowError(xhr, 'No se pudo validar la disponibilidad.'); })
                    .always(function () { $button.prop('disabled', false); });
            });

            $(document).on('input change', '#massForm :input', function () {
                if (this.id === 'massAll') {
                    $('#massForm [name="groups[]"]').prop('checked', this.checked);
                }
                if (this.id !== 'btnValidateMass') {
                    $('#btnSaveMass').prop('disabled', true);
                    if (massShown) {
                        setBanner($('#massBanner'), 'info', '<div class="pb-title"><i class="bi bi-info-circle-fill"></i> Los datos han cambiado. Valide la disponibilidad nuevamente.</div>');
                    }
                }
            });
        });
    </script>
@stop
