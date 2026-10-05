@extends('adminlte::page')

@section('title', 'Contratos | Sistema RSU')

@section('plugins.Datatables', true)

@section('content')
    @include('admin.partials.list-header', [
        'eyebrow' => 'Personal',
        'title' => 'Contratos',
        'lead' => 'Determinan qué personal puede asignarse en la programación como conductor o ayudante.',
        'button' => 'Agregar contrato',
    ])

    <div class="card">
        <div class="card-body">
            <table id="DataTable" class="table table-dense w-100">
                <thead>
                    <tr>
                        <th>DNI</th>
                        <th>Personal</th>
                        <th>Tipo de personal</th>
                        <th>Contrato</th>
                        <th>Inicio</th>
                        <th>Fin</th>
                        <th>Salario</th>
                        <th>Estado</th>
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
        'routeName' => 'admin.contracts',
        'icon' => 'bi-file-earmark-text',
        'titleNew' => 'Agregar contrato',
        'titleEdit' => 'Editar contrato',
        'columns' => [
            ['data' => 'dni', 'name' => 'dni', 'searchable' => false],
            'person',
            '~position',
            'type',
            'start_date',
            'end_date',
            'salary',
            '~state',
            'created_at',
            'updated_at',
            '~actions',
        ],
        'order' => [[4, 'desc']],
    ])
    <script>
        $(function () {
            // La fecha de fin solo aplica a los contratos temporales.
            $(document).on('change', '#contractType', function () {
                const temporary = this.value === 'temporal';
                const $end = $('#contractEnd').prop('disabled', !temporary);

                if (!temporary) {
                    $end.val('').removeClass('is-invalid').siblings('.invalid-feedback.js-error').remove();
                }
                $('#contractEndHint').text(temporary
                    ? 'Obligatoria: máximo {{ \App\Models\Contract::TEMPORARY_MAX_DAYS }} días.'
                    : 'No aplica: el contrato no tiene fecha de fin.');
            });

            // Los contratos no se eliminan: se desactivan (o se reactivan).
            $(document).on('submit', '.frmToggle', function (e) {
                e.preventDefault();
                const $form = $(this);
                const active = $form.data('active') === 1;

                Swal.fire({
                    title: active ? '¿Desactivar este contrato?' : '¿Activar este contrato?',
                    text: active
                        ? 'La persona dejará de estar disponible para la programación.'
                        : 'Se validará que no se cruce con otros contratos activos de la persona.',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: active ? '#e11d48' : '#0372ae',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: active ? 'Sí, desactivar' : 'Sí, activar',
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
                            window.crudShowError(xhr, 'No se pudo cambiar el estado del contrato.');
                        });
                });
            });
        });
    </script>
@stop
