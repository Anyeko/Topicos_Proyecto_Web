@extends('adminlte::page')

@section('title', 'Usuarios | Sistema RSU')

@section('plugins.Datatables', true)

@section('content')
    @include('admin.partials.list-header', [
        'eyebrow' => 'Gestión de usuarios',
        'title' => 'Usuarios del sistema',
        'lead' => 'Cuentas que usan el panel. Cada una tiene un perfil y, si hace falta, permisos propios.',
        'button' => 'Nuevo usuario',
        'extra' => view('admin.users.partials.profiles-link')->render(),
    ])

    <div class="user-stats">
        <div class="user-stat"><span>{{ $stats['total'] }}</span> usuarios</div>
        <div class="user-stat user-stat-ok"><span>{{ $stats['active'] }}</span> activos</div>
        <div class="user-stat user-stat-admin"><span>{{ $stats['admins'] }}</span> administradores</div>
        <div class="user-stat {{ $stats['without'] ? 'user-stat-warn' : '' }}"><span>{{ $stats['without'] }}</span> sin perfil</div>
    </div>

    <div class="card">
        <div class="card-body">
            <table id="DataTable" class="table w-100">
                <thead>
                    <tr>
                        <th>Usuario</th>
                        <th>DNI</th>
                        <th>Teléfono</th>
                        <th>Tipo de usuario</th>
                        <th>Permisos</th>
                        <th>Estado</th>
                        <th>Actualización</th>
                        <th width="130"></th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>

    @include('admin.partials.crud-drawer', ['size' => 'drawer-lg'])
@stop

@section('js')
    @include('admin.partials.crud-scripts', [
        'routeName' => 'admin.users',
        'icon' => 'bi-person-lock',
        'titleNew' => 'Nuevo usuario',
        'titleEdit' => 'Editar usuario',
        'columns' => [
            'person',
            'dni',
            'phone',
            'profile_name',
            '~access',
            'status',
            'updated_at',
            '~actions',
        ],
        'order' => [[0, 'asc']],
    ])
    @include('admin.partials.flash-toast')
@stop
