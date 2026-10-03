@extends('adminlte::page')

@section('title', 'Modelos | Sistema RSU')

@section('plugins.Datatables', true)

@section('content')
    @include('admin.partials.list-header', [
        'eyebrow' => 'Flota',
        'title' => 'Modelos',
        'lead' => 'Versiones de cada marca, identificadas con un código único.',
        'button' => 'Agregar modelo',
    ])

    <div class="card">
        <div class="card-body">
            <table id="DataTable" class="table w-100">
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Código</th>
                        <th>Marca</th>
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
        'routeName' => 'admin.brandmodels',
        'icon' => 'bi-boxes',
        'titleNew' => 'Agregar modelo',
        'titleEdit' => 'Editar modelo',
        'columns' => [
            'name',
            'code',
            ['data' => 'brand_badge', 'name' => 'brand_badge'],
            'description',
            'created_at',
            'updated_at',
            '~actions',
        ],
        'order' => [[0, 'asc']],
    ])@stop
