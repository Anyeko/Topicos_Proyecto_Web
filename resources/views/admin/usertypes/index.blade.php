@extends('adminlte::page')

@section('title', 'Funciones | Sistema RSU')

@section('plugins.Datatables', true)

@section('content')
    @include('admin.partials.list-header', [
        'eyebrow' => 'Personal',
        'title' => 'Funciones',
        'lead' => 'Roles operativos que puede desempeñar el personal.',
        'button' => 'Agregar función',
    ])

    <div class="card">
        <div class="card-body">
            <table id="DataTable" class="table w-100">
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Descripción</th>
                        <th>Origen</th>
                        <th>Personas</th>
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
        'routeName' => 'admin.usertypes',
        'icon' => 'bi-person-gear',
        'titleNew' => 'Agregar función',
        'titleEdit' => 'Editar función',
        'columns' => [
            'name',
            'description',
            '~kind',
            ['data' => 'users_count', 'name' => 'users_count', 'searchable' => false, 'orderable' => false],
            'created_at',
            'updated_at',
            '~actions',
        ],
        'order' => [[0, 'asc']],
    ])@stop
