@extends('adminlte::page')

@section('title', 'Tipos de vehículo | RSU Reciclaje')

@section('plugins.Datatables', true)

@section('content_header')
    <h1>Tipos de vehículo</h1>
@stop

@section('content')
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="card-title m-0">Listado de tipos</h4>
            <button type="button" class="btn btn-success" id="btnNuevo">
                <i class="bi bi-cloud-plus"></i> Nuevo Tipo
            </button>
        </div>
        <div class="card-body">
            <table id="DataTable" class="table table-striped table-hover w-100">
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Descripción</th>
                        <th>Creación</th>
                        <th width="20">Edit</th>
                        <th width="20">Elim</th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>

    @include('admin.partials.crud-modal', ['size' => ''])
@stop

@section('js')
    @include('admin.partials.crud-scripts', [
        'routeName' => 'admin.vehicletypes',
        'titleNew' => 'Nuevo Tipo',
        'titleEdit' => 'Editar Tipo',
        'columns' => ['name', 'description', 'created_at', '~edit', '~delete'],
        'order' => [[0, 'asc']],
    ])
@stop
