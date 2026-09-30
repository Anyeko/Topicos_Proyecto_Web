@extends('adminlte::page')

@section('title', 'Turnos | RSU Reciclaje')

@section('plugins.Datatables', true)

@section('content_header')
    <h1>Turnos</h1>
@stop

@section('content')
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="card-title m-0">Listado de turnos</h4>
            <button type="button" class="btn btn-success" id="btnNuevo">
                <i class="bi bi-cloud-plus"></i> Nuevo Turno
            </button>
        </div>
        <div class="card-body">
            <table id="DataTable" class="table table-striped table-hover w-100">
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Hora inicio</th>
                        <th>Hora fin</th>
                        <th>Descripción</th>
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
        'routeName' => 'admin.schedules',
        'titleNew' => 'Nuevo Turno',
        'titleEdit' => 'Editar Turno',
        'columns' => ['name', 'time_start', 'time_end', 'description', '~edit', '~delete'],
        'order' => [[1, 'asc']],
    ])
@stop
