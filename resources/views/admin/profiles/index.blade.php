@extends('adminlte::page')

@section('title', 'Perfiles | Sistema RSU')

@section('plugins.Datatables', true)

@section('content')
    <div class="page-head">
        <div>
            <p class="eyebrow">Gestión de usuarios</p>
            <h1>Perfiles de acceso</h1>
            <p class="lead">Un perfil agrupa permisos para asignarlos de una vez a quien cumple esa función.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('admin.users.index') }}" class="btn btn-ghost"><i class="bi bi-person-lock me-1"></i>Usuarios</a>
            @routecan('admin.profiles.create')
                <a href="{{ route('admin.profiles.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Nuevo perfil</a>
            @endroutecan
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <table id="DataTable" class="table w-100">
                <thead>
                    <tr>
                        <th>Perfil</th>
                        <th>Descripción</th>
                        <th>Usuarios</th>
                        <th>Permisos</th>
                        <th>Actualización</th>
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
        'routeName' => 'admin.profiles',
        'icon' => 'bi-shield-check',
        'titleNew' => 'Nuevo perfil',
        'titleEdit' => 'Editar perfil',
        'columns' => [
            'name',
            'description',
            ['data' => 'users_count', 'name' => 'users_count', 'searchable' => false],
            '~permissions_total',
            'updated_at',
            '~actions',
        ],
        'order' => [[0, 'asc']],
    ])
    <script>
        // Los perfiles se editan en su propia página (la matriz de permisos es grande para un panel lateral). Va dentro
        // de «ready» para ejecutarse después del script del listado, que es el que registra el botón de editar.
        $(function () {
            $(document).off('click', '.btnEditar').on('click', '.btnEditar', function () {
                window.location.href = @json(route('admin.profiles.edit', '__ID__')).replace('__ID__', $(this).data('id'));
            });
        });
    </script>
    @include('admin.partials.flash-toast')
@stop
