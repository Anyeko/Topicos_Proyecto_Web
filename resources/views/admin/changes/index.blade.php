@extends('adminlte::page')

@section('title', 'Cambios | Sistema RSU')

@section('plugins.Datatables', true)

@section('content')
    @include('admin.partials.list-header', [
        'eyebrow' => 'Gestión de cambios',
        'title' => 'Cambios de programaciones',
        'lead' => 'Cada cambio de turno, vehículo, conductor o ayudante hecho a una programación. Aquí también se aplica un cambio a todo un rango de fechas.',
        'button' => 'Nuevo cambio masivo',
    ])

    <div class="card filter-card">
        <div class="card-body filter-bar">
            <div>
                <label class="form-label" for="filterFrom">Fecha de inicio</label>
                <input type="date" id="filterFrom" class="form-control" value="{{ now()->subDays(30)->toDateString() }}">
            </div>
            <div>
                <label class="form-label" for="filterTo">Fecha de fin</label>
                <input type="date" id="filterTo" class="form-control" value="{{ now()->toDateString() }}">
            </div>
            <div class="filter-grow">
                <label class="form-label" for="filterType">Tipo de cambio</label>
                {!! Form::select('filterType', $types, null, ['class' => 'form-select', 'id' => 'filterType', 'placeholder' => 'Todos los tipos']) !!}
            </div>
            <div class="filter-actions">
                <button type="button" class="btn btn-ghost" id="btnClear"><i class="bi bi-eraser me-1"></i>Limpiar</button>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <p class="filter-note"><i class="bi bi-info-circle"></i> Las fechas filtran por el día en que se hizo el cambio.</p>
            <table id="DataTable" class="table table-dense w-100">
                <thead>
                    <tr>
                        <th>N°</th>
                        <th>Tipo de cambio</th>
                        <th>Fecha del cambio</th>
                        <th>Programación</th>
                        <th>Antes</th>
                        <th>Después</th>
                        <th>Realizado por</th>
                        <th width="100"></th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>

    @include('admin.partials.crud-drawer', ['size' => 'drawer-xl'])
@stop

@section('js')
    @include('admin.partials.crud-scripts', [
        'routeName' => 'admin.changes',
        'icon' => 'bi-arrow-left-right',
        'titleNew' => 'Nuevo cambio masivo',
        'subtitleNew' => 'Elija el rango, qué se cambia y el motivo; antes de aplicarlo verá un resumen para confirmar.',
        'titleEdit' => 'Cambio',
        'columns' => [
            ['data' => 'id', 'name' => 'id'],
            ['data' => 'type', 'name' => 'type'],
            ['data' => 'created_at', 'name' => 'created_at'],
            ['data' => 'programming', 'name' => 'programming', 'orderable' => false, 'searchable' => false],
            ['data' => 'before', 'name' => 'before', 'orderable' => false, 'searchable' => false],
            ['data' => 'after', 'name' => 'after', 'orderable' => false, 'searchable' => false],
            ['data' => 'by', 'name' => 'by', 'orderable' => false, 'searchable' => false],
            '~actions',
        ],
        'order' => [[2, 'desc'], [0, 'desc']], // por fecha del cambio y, si coinciden, por número
        'ajaxData' => 'function (d) {
            d.from = $("#filterFrom").val();
            d.to = $("#filterTo").val();
            d.type = $("#filterType").val();
        }',
    ])
    <script>
        $(function () {
            const showUrl = @json(route('admin.changes.show', '__ID__'));
            const defaultFrom = @json(now()->subDays(30)->toDateString());
            const defaultTo = @json(now()->toDateString());
            const esc = (text) => $('<div>').text(text ?? '').html();
            const reload = function () { window.crudTable.ajax.reload(null, false); };

            // ---- Filtros ---------------------------------------------------------------------------------------------
            $('#filterFrom, #filterTo, #filterType').on('change', function () { window.crudTable.ajax.reload(); });
            $('#btnClear').on('click', function () {
                $('#filterFrom').val(defaultFrom);
                $('#filterTo').val(defaultTo);
                $('#filterType').val('');
                window.crudTable.ajax.reload();
            });

            // ---- Detalle de un cambio ----------------------------------------------------------------------------------
            $(document).on('click', '.btnDetalle', function () {
                window.crudOpenForm(showUrl.replace('__ID__', $(this).data('id')), 'Detalle del cambio', 'Valores anteriores y nuevos, quién lo hizo y qué programación afectó.');
            });

            // ---- Eliminar un cambio = volver al valor anterior ---------------------------------------------------------
            // (reemplaza al «¿Eliminar este registro?» genérico: aquí se explica qué pasa de verdad)
            $(document).on('submit', '.frmRevert', function (e) {
                e.preventDefault();
                const $form = $(this);

                Swal.fire({
                    title: '¿Eliminar este cambio?',
                    text: 'La programación volverá a su valor anterior y el cambio se quitará de esta lista. Solo se puede si no tiene cambios posteriores ni está finalizada.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#e11d48',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Sí, eliminar y revertir',
                    cancelButtonText: 'Mejor no'
                }).then(function (result) {
                    if (!result.isConfirmed) {
                        return;
                    }
                    $.post($form.attr('action'), $form.serialize())
                        .done(function (response) {
                            window.crudDrawer.hide();
                            reload();
                            window.crudShowSuccess(response.message);
                        })
                        .fail(function (xhr) { window.crudShowError(xhr, 'No se pudo eliminar el cambio.'); });
                });
            });

            // Lista de lo que no se pudo (cambio masivo o reversión del lote).
            function listOf(items) {
                return '<ul class="swal-list">' + items.map((item) => '<li><b>' + esc(item.label) + '</b><br><small>' + item.errors.map(esc).join(' ') + '</small></li>').join('') + '</ul>';
            }
            window.changesListOf = listOf;

            $(document).on('click', '#btnRevertBatch', function () {
                const url = $(this).data('url');
                const token = $(this).data('token');

                Swal.fire({
                    title: '¿Revertir todo el cambio masivo?',
                    text: 'Cada programación del lote volverá a su valor anterior. Las que ya tengan cambios posteriores o estén finalizadas se quedan como están.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#e11d48',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Sí, revertir todo',
                    cancelButtonText: 'Mejor no'
                }).then(function (result) {
                    if (!result.isConfirmed) {
                        return;
                    }
                    $.post(url, { _method: 'DELETE', _token: token })
                        .done(function (response) {
                            window.crudDrawer.hide();
                            reload();
                            if (response.failed && response.failed.length) {
                                Swal.fire({ title: response.message, html: '<p class="swal-sub">No se pudieron revertir:</p>' + listOf(response.failed), icon: 'info', confirmButtonText: 'Entendido', confirmButtonColor: '#0372ae' });
                            } else {
                                window.crudShowSuccess(response.message);
                            }
                        })
                        .fail(function (xhr) {
                            const failed = xhr.responseJSON && xhr.responseJSON.failed;
                            if (failed && failed.length) {
                                Swal.fire({ title: xhr.responseJSON.message, html: listOf(failed), icon: 'error', confirmButtonText: 'Entendido', confirmButtonColor: '#0372ae' });
                            } else {
                                window.crudShowError(xhr, 'No se pudo revertir el cambio masivo.');
                            }
                        });
                });
            });

            // ---- Avisos (list y setBanner) y cambio masivo -------------------------------------------------------------
            @include('admin.programmings.partials.plan-helpers')
            @include('admin.changes.partials.mass-scripts')
        });
    </script>
@stop
