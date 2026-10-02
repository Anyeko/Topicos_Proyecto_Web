@extends('adminlte::page')

@section('title', 'Marcas | Sistema RSU')

@section('plugins.Datatables', true)

@section('content')
    @include('admin.partials.list-header', [
        'eyebrow' => 'Flota',
        'title' => 'Marcas',
        'lead' => 'Fabricantes de los vehículos y la maquinaria del servicio.',
        'button' => 'Agregar marca',
    ])

    <div class="card">
        <div class="card-body">
            <table id="DataTable" class="table w-100">
                <thead>
                    <tr>
                        <th>Logo</th>
                        <th>Nombre</th>
                        <th>Descripción</th>
                        <th>Registrada</th>
                        <th>Modificada</th>
                        <th width="110"></th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>

    @include('admin.partials.crud-drawer', ['size' => 'drawer-lg'])
@stop

@section('js')
    @include('admin.partials.crud-scripts', [
        'routeName' => 'admin.brands',
        'icon' => 'bi-patch-check',
        'titleNew' => 'Agregar marca',
        'titleEdit' => 'Editar marca',
        'columns' => [
            '~logo',
            'name',
            'description',
            'created_at',
            'updated_at',
            '~actions',
        ],
        'order' => [[1, 'asc']],
    ])@stop
