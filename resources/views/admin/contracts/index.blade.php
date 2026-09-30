@extends('adminlte::page')

@section('title', 'Contratos | RSU Reciclaje')

@section('plugins.Datatables', true)
@section('plugins.TomSelect', true)

@section('content_header')
    <h1>Contratos</h1>
@stop

@section('content')
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="card-title m-0">Contratos del personal</h4>
            <button type="button" class="btn btn-success" id="btnNuevo">
                <i class="bi bi-file-earmark-plus"></i> Nuevo Contrato
            </button>
        </div>
        <div class="card-body">
            <table id="DataTable" class="table table-striped table-hover w-100">
                <thead>
                    <tr>
                        <th>Personal</th>
                        <th>DNI</th>
                        <th>Tipo</th>
                        <th>Inicio</th>
                        <th>Fin</th>
                        <th>Duración</th>
                        <th>Estado</th>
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
        'routeName' => 'admin.contracts',
        'titleNew' => 'Nuevo Contrato',
        'titleEdit' => 'Editar Contrato',
        'columns' => [
            'user.name',
            ['data' => 'user.dni', 'name' => 'user.dni', 'orderable' => false],
            ['data' => 'type_badge', 'name' => 'type_badge'],
            'start_date', 'end_date', '~duration', '~status_badge', '~edit', '~delete',
        ],
        'order' => [[3, 'desc']],
    ])

    <script>
        $(function () {
            const maxDays = @json(\App\Models\Contract::TEMPORARY_MAX_DAYS);

            function addDays(isoDate, days) {
                const date = new Date(isoDate + 'T00:00:00Z');
                date.setUTCDate(date.getUTCDate() + days);
                return date.toISOString().slice(0, 10);
            }

            // El contrato eventual exige fecha de fin y dura como máximo maxDays; los demás pueden ser indefinidos.
            function syncContractForm() {
                const $form = $('#formModal form');
                const $end = $form.find('#end_date');
                const start = $form.find('#start_date').val();
                const temporary = $form.find('#type').val() === 'eventual';

                $end.prop('required', temporary);

                if (temporary) {
                    $form.find('#contractHint').text('Contrato eventual: la fecha de fin es obligatoria y no puede superar ' + maxDays + ' días.');
                    if (start) {
                        const limit = addDays(start, maxDays - 1);
                        $end.attr('max', limit);
                        if (!$end.val()) {
                            $end.val(limit);
                        }
                    }
                } else {
                    $end.removeAttr('max');
                    $form.find('#contractHint').text('Nombrado o permanente: sin fecha de fin el contrato es indefinido.');
                }
            }

            $(document).on('change', '#formModal #type, #formModal #start_date', syncContractForm);
            $('#formModal').on('crud:form-loaded', syncContractForm);
        });
    </script>
@stop
