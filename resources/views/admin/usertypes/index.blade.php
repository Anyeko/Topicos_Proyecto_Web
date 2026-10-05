@extends('adminlte::page')

@section('title', 'Tipos de personal | Sistema RSU')

@section('plugins.Datatables', true)

@section('content')
    @include('admin.partials.list-header', [
        'eyebrow' => 'Personal',
        'title' => 'Tipos de personal',
        'lead' => 'Roles operativos que puede desempeñar el personal.',
        'button' => 'Agregar tipo',
    ])

    <div class="card">
        <div class="card-body">
            <table id="DataTable" class="table w-100">
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Descripción</th>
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
        'titleNew' => 'Agregar tipo de personal',
        'titleEdit' => 'Editar tipo de personal',
        'columns' => [
            'name',
            'description',
            ['data' => 'users_count', 'name' => 'users_count', 'searchable' => false, 'orderable' => false],
            'created_at',
            'updated_at',
            '~actions',
        ],
        'order' => [[0, 'asc']],
    ])@stop
