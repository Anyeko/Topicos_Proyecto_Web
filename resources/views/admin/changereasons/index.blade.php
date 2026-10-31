@extends('adminlte::page')

@section('title', 'Motivos de cambio | Sistema RSU')

@section('plugins.Datatables', true)

@section('content')
    @include('admin.partials.list-header', [
        'eyebrow' => 'Gestión de cambios',
        'title' => 'Motivos de cambio',
        'lead' => 'Las razones que se pueden elegir al reprogramar un día: cambios de turno, de vehículo o de personal.',
        'button' => 'Nuevo motivo',
    ])

    <div class="card">
        <div class="card-body">
            <table id="DataTable" class="table table-dense w-100">
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Descripción</th>
                        <th>Estado</th>
                        <th>Registro</th>
                        <th>Modificación</th>
                        <th width="110"></th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>

    @include('admin.partials.crud-drawer')
@stop

@section('js')
    @include('admin.partials.crud-scripts', [
        'routeName' => 'admin.changereasons',
        'icon' => 'bi-chat-left-text',
        'titleNew' => 'Nuevo motivo de cambio',
        'titleEdit' => 'Editar motivo de cambio',
        'columns' => [
            'name',
            'description',
            'status',
            'created_at',
            'updated_at',
            '~actions',
        ],
        'order' => [[0, 'asc']],
    ])
@stop
