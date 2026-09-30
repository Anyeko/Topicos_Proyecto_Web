@extends('adminlte::page')

@section('title', 'Marcas | RSU Reciclaje')

@section('plugins.Datatables', true)

@section('content_header')
    <h1>Marcas</h1>
@stop

@section('content')
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="card-title m-0">Listado de marcas</h4>
            <button type="button" class="btn btn-success" id="btnNuevo">
                <i class="bi bi-cloud-plus"></i> Nueva Marca
            </button>
        </div>
        <div class="card-body">
            <table id="DataTable" class="table table-striped table-hover w-100">
                <thead>
                    <tr>
                        <th>Logo</th>
                        <th>Nombre</th>
                        <th>Descripción</th>
                        <th>Creación</th>
                        <th>Actualización</th>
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
        'routeName' => 'admin.brands',
        'titleNew' => 'Nueva Marca',
        'titleEdit' => 'Editar Marca',
        'columns' => ['~logo', 'name', 'description', 'created_at', 'updated_at', '~edit', '~delete'],
        'order' => [[1, 'asc']],
    ])
@stop
