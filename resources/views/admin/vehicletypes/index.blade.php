@extends('adminlte::page')

@section('title', 'Tipos de vehículo | Sistema RSU')

@section('plugins.Datatables', true)

@section('content')
    @include('admin.partials.list-header', [
        'eyebrow' => 'Flota',
        'title' => 'Tipos de vehículo',
        'lead' => 'Clasificación de la flota: compactadoras, volquetes y más.',
        'button' => 'Agregar tipo',
    ])

    <div class="card">
        <div class="card-body">
            <table id="DataTable" class="table w-100">
                <thead>
                    <tr>
                        <th>Nombre</th>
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
        'routeName' => 'admin.vehicletypes',
        'icon' => 'bi-diagram-3',
        'titleNew' => 'Agregar tipo de vehículo',
        'titleEdit' => 'Editar tipo de vehículo',
        'columns' => [
            'name',
            'description',
            'created_at',
            'updated_at',
            '~actions',
        ],
        'order' => [[0, 'asc']],
    ])@stop
