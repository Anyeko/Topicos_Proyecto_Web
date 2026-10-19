@extends('adminlte::page')

@section('title', 'Vacaciones | Sistema RSU')

@section('plugins.Datatables', true)

@section('content')
    @include('admin.partials.list-header', [
        'eyebrow' => 'Personal',
        'title' => 'Vacaciones',
        'lead' => 'Determinan qué personal puede asignarse en la programación como conductor o ayudante.',
        'button' => 'Nueva solicitud',
    ])

    <div class="card">
        <div class="card-body">
            <table id="DataTable" class="table table-dense w-100">
                <thead>
                    <tr>
                        <th>DNI</th>
                        <th>Personal</th>
                        <th>Inicio</th>
                        <th>Fin</th>
                        <th>Días</th>
                        <th>Estado</th>
                        <th>Restantes</th>
                        <th>Notas</th>
                        <th>Registro</th>
                        <th>Modificación</th>
                        <th width="150"></th>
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
        'routeName' => 'admin.vacations',
        'icon' => 'bi-airplane',
        'titleNew' => 'Nueva solicitud de vacaciones',
        'titleEdit' => 'Editar solicitud de vacaciones',
        'columns' => [
            ['data' => 'dni', 'name' => 'dni', 'searchable' => false],
            'person',
            'start_date',
            'end_date',
            'days',
            'status',
            '~remaining',
            'notes',
            'created_at',
            'updated_at',
            '~actions',
        ],
        'order' => [[2, 'desc']],
    ])
    <script>
        $(function () {
            const previewUrl = @json(route('admin.vacations.preview'));
            let previewRequest = 0;

            // La fecha de fin no se escribe: es el inicio más los días solicitados (el día de inicio cuenta como el primero).
            function endFor(start, days) {
                if (!start || !(days >= 1)) {
                    return '';
                }
                const [y, m, d] = start.split('-').map(Number);

                return new Date(Date.UTC(y, m - 1, d + Number(days) - 1)).toISOString().slice(0, 10);
            }

            function renderInfo(data) {
                $('#viPhoto').attr('src', data.person.photo);
                $('#viName').text(data.person.name);
                $('#viRole').text('DNI ' + data.person.dni + (data.person.position ? ' · ' + data.person.position : ''));
                $('#viContract')
                    .text(data.contract ? 'Contrato ' + data.contract.toLowerCase() : 'Sin contrato vigente')
                    .toggleClass('is-ok', data.entitled)
                    .toggleClass('is-bad', !data.entitled);
                $('#viYear').text(data.year);
                $('#viAvailable').text(data.available);
                $('#viYearly').text(data.yearly);
                $('#viTaken').css('width', Math.min(100, data.taken / data.yearly * 100) + '%');

                const $list = $('#viList').empty();
                if (!data.requests.length) {
                    $list.append($('<li class="vi-none">').text('Sin solicitudes en ' + data.year + '.'));
                }
                data.requests.forEach(function (request) {
                    $list.append($('<li>')
                        .append($('<span>').text(request.period + ' · ' + request.days + ' días'))
                        .append($('<em class="vi-' + request.status + '">').text(request.label)));
                });

                $('#vacInfo').prop('hidden', false);
            }

            function refresh() {
                const $form = $('#vacationForm');
                if (!$form.length) {
                    return;
                }

                $('#vacationEnd').val(endFor($form.find('[name="start_date"]').val(), $form.find('[name="days"]').val()));

                const userId = $form.find('[name="user_id"]').val();
                if (!userId) {
                    $('#vacInfo').prop('hidden', true);
                    return;
                }

                const mine = ++previewRequest;
                $.getJSON(previewUrl, {
                    user_id: userId,
                    start_date: $form.find('[name="start_date"]').val(),
                    ignore: $form.data('ignore') || ''
                }).done(function (data) {
                    if (mine === previewRequest) {
                        renderInfo(data);
                    }
                }).fail(function () {
                    $('#vacInfo').prop('hidden', true);
                });
            }

            // El formulario llega por AJAX: al cargarlo (alta o edición) se calcula todo una vez.
            window.vacationFormReady = refresh;

            $(document).on('input change', '#vacationForm [name="user_id"], #vacationForm [name="start_date"], #vacationForm [name="days"]', refresh);

            // Aprobar o rechazar pide confirmación y no se puede deshacer.
            $(document).on('submit', '.frmDecision', function (e) {
                e.preventDefault();
                const $form = $(this);
                const approve = $form.data('kind') === 'approve';

                Swal.fire({
                    title: approve ? '¿Aprobar estas vacaciones?' : '¿Rechazar esta solicitud?',
                    text: approve
                        ? 'Se descontarán los días del año de la persona y ya no podrá modificarse la solicitud.'
                        : 'No se descontará ningún día y ya no podrá modificarse la solicitud.',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: approve ? '#0372ae' : '#e11d48',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: approve ? 'Sí, aprobar' : 'Sí, rechazar',
                    cancelButtonText: 'Cancelar'
                }).then(function (result) {
                    if (!result.isConfirmed) {
                        return;
                    }
                    $.post($form.attr('action'), $form.serialize())
                        .done(function (response) {
                            window.crudTable.ajax.reload(null, false);
                            window.crudShowSuccess(response.message);
                        })
                        .fail(function (xhr) {
                            window.crudShowError(xhr, 'No se pudo completar la acción.');
                        });
                });
            });
        });
    </script>
@stop
