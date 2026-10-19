@extends('adminlte::page')

@section('title', 'Turnos | Sistema RSU')

@section('plugins.Datatables', true)

@section('content')
    @include('admin.partials.list-header', [
        'eyebrow' => 'Programación',
        'title' => 'Turnos',
        'lead' => 'Franjas horarias en las que opera el servicio.',
        'button' => 'Agregar turno',
    ])

    <div class="card">
        <div class="card-body">
            <table id="DataTable" class="table w-100">
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Inicio</th>
                        <th>Fin</th>
                        <th>Descripción</th>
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
        'routeName' => 'admin.schedules',
        'icon' => 'bi-clock-history',
        'titleNew' => 'Agregar turno',
        'titleEdit' => 'Editar turno',
        'columns' => [
            'name',
            'time_start',
            'time_end',
            'description',
            'created_at',
            'updated_at',
            '~actions',
        ],
        'order' => [[1, 'asc']],
    ])@stop
