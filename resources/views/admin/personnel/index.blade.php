@extends('adminlte::page')

@section('title', 'Personal | RSU Reciclaje')

@section('plugins.Datatables', true)

@section('content_header')
    <h1>Personal</h1>
@stop

@section('content')
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="card-title m-0">Listado de personal</h4>
            <button type="button" class="btn btn-success" id="btnNuevo">
                <i class="bi bi-person-plus"></i> Nuevo Personal
            </button>
        </div>
        <div class="card-body">
            <table id="DataTable" class="table table-striped table-hover w-100">
                <thead>
                    <tr>
                        <th>Foto</th>
                        <th>DNI</th>
                        <th>Nombres</th>
                        <th>Función</th>
                        <th>Licencia</th>
                        <th>Correo</th>
                        <th>Nacimiento</th>
                        <th width="20">Edit</th>
                        <th width="20">Elim</th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>

    @include('admin.partials.crud-modal')
@stop

@section('js')
    @include('admin.partials.crud-scripts', [
        'routeName' => 'admin.personnel',
        'titleNew' => 'Nuevo Personal',
        'titleEdit' => 'Editar Personal',
        'columns' => ['~photo', 'dni', 'name', 'usertype.name', 'license', 'email', 'birthdate', '~edit', '~delete'],
        'order' => [[2, 'asc']],
    ])
@stop
