@extends('adminlte::page')

@section('title', 'Personal | Sistema RSU')

@section('plugins.Datatables', true)

@section('content')
    @include('admin.partials.list-header', [
        'eyebrow' => 'Personal',
        'title' => 'Personal',
        'lead' => 'Trabajadores del servicio de limpieza pública.',
        'button' => 'Agregar personal',
    ])

    <div class="card">
        <div class="card-body">
            <table id="DataTable" class="table table-dense w-100">
                <thead>
                    <tr>
                        <th></th>
                        <th>DNI</th>
                        <th>Nombres</th>
                        <th>Apellidos</th>
                        <th>Tipo</th>
                        <th>Licencia</th>
                        <th>Correo</th>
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
    @include('admin.partials.crud-scripts', [
        'routeName' => 'admin.personnel',
        'icon' => 'bi-person-vcard',
        'titleNew' => 'Agregar personal',
        'titleEdit' => 'Editar personal',
        'columns' => [
            '~photo',
            'dni',
            'name',
            'lastname',
            'usertype.name',
            'license',
            'email',
            'status',
            'created_at',
            'updated_at',
            '~actions',
        ],
        'order' => [[2, 'asc']],
    ])@stop
