@extends('adminlte::page')

@section('title', 'Vacaciones | RSU Reciclaje')

@section('plugins.Datatables', true)
@section('plugins.TomSelect', true)

@section('content_header')
    <h1>Vacaciones</h1>
@stop

@section('content')
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="card-title m-0">Vacaciones del personal</h4>
            <button type="button" class="btn btn-success" id="btnNuevo">
                <i class="bi bi-calendar-plus"></i> Nuevas Vacaciones
            </button>
        </div>
        <div class="card-body">
            <p class="text-muted small">
                Solo el personal nombrado o con contrato permanente tiene vacaciones, con un máximo de
                {{ \App\Models\Vacation::MAX_DAYS_PER_YEAR }} días por año. Los días se imputan al año de la fecha de inicio.
            </p>
            <table id="DataTable" class="table table-striped table-hover w-100">
                <thead>
                    <tr>
                        <th>Personal</th>
                        <th>Año</th>
                        <th>Inicio</th>
                        <th>Fin</th>
                        <th>Días</th>
                        <th>Programados en el año</th>
                        <th>Pendientes</th>
                        <th width="20">Edit</th>
                        <th width="20">Elim</th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>

    @include('admin.partials.crud-modal')
@stop

@section('js')
    @include('admin.partials.crud-scripts', [
        'routeName' => 'admin.vacations',
        'titleNew' => 'Nuevas Vacaciones',
        'titleEdit' => 'Editar Vacaciones',
        'columns' => ['user.name', 'year', 'start_date', 'end_date', 'days', '~scheduled', '~pending', '~edit', '~delete'],
        'order' => [[2, 'desc']],
    ])

    <script>
        $(function () {
            const balanceUrl = @json(route('admin.vacations.balance'));
            const maxDays = @json(\App\Models\Vacation::MAX_DAYS_PER_YEAR);
            let request = 0;

            function daysBetween(start, end) {
                const ms = new Date(end + 'T00:00:00Z') - new Date(start + 'T00:00:00Z');
                return Math.round(ms / 86400000) + 1;
            }

            // Muestra los días programados/pendientes del año de la persona elegida.
            function showBalance() {
                const $form = $('#formModal form');
                const $box = $form.find('#vacationBalance');
                const userId = $form.find('#user_id').val();
                const start = $form.find('#start_date').val();
                const end = $form.find('#end_date').val();

                if (!userId || !start) {
                    $box.addClass('d-none');
                    return;
                }

                const current = ++request;
                $.get(balanceUrl, { user_id: userId, year: start.slice(0, 4), except: $form.data('id') || '' })
                    .done(function (balance) {
                        if (current !== request) {
                            return;
                        }
                        const requested = end && end >= start ? daysBetween(start, end) : 0;
                        const left = balance.pending - requested;
                        $box.removeClass('d-none alert-info alert-danger')
                            .addClass(left < 0 ? 'alert-danger' : 'alert-info')
                            .text('Año ' + start.slice(0, 4) + ': ' + balance.scheduled + ' de ' + maxDays + ' días programados, '
                                + balance.pending + ' pendientes' + (requested ? '. Este periodo: ' + requested + ' días.' : '.'));
                    });
            }

            $(document).on('change', '#formModal #user_id, #formModal #start_date, #formModal #end_date', showBalance);
            $('#formModal').on('crud:form-loaded', showBalance);
        });
    </script>
@stop
