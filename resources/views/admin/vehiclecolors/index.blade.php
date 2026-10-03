@extends('adminlte::page')

@section('title', 'Colores | Sistema RSU')

@section('plugins.Datatables', true)

@section('content')
    @include('admin.partials.list-header', [
        'eyebrow' => 'Flota',
        'title' => 'Colores',
        'lead' => 'Paleta disponible para identificar a cada vehículo.',
        'button' => 'Agregar color',
    ])

    <div class="card">
        <div class="card-body">
            <table id="DataTable" class="table w-100">
                <thead>
                    <tr>
                        <th></th>
                        <th>Nombre</th>
                        <th>Código</th>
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
        'routeName' => 'admin.vehiclecolors',
        'icon' => 'bi-palette2',
        'titleNew' => 'Agregar color',
        'titleEdit' => 'Editar color',
        'columns' => [
            '~swatch',
            'name',
            'code',
            'description',
            'created_at',
            'updated_at',
            '~actions',
        ],
        'order' => [[1, 'asc']],
    ])
    @include('admin.vehiclecolors.script')
@stop
