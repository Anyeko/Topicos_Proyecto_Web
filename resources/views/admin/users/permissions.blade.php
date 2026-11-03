@extends('adminlte::page')

@section('title', 'Permisos de ' . $user->full_name . ' | Sistema RSU')

@section('content')
    <div class="page-head">
        <div>
            <p class="eyebrow">Gestión de usuarios</p>
            <h1>Permisos de acceso</h1>
            <p class="lead">Elija qué puede ver y hacer esta cuenta en cada módulo. Lo que no marque queda bloqueado.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('admin.users.index') }}" class="btn btn-ghost"><i class="bi bi-arrow-left me-1"></i>Volver a usuarios</a>
        </div>
    </div>

    <form id="permForm" action="{{ route('admin.users.permissions.update', $user) }}" method="POST" autocomplete="off">
        @csrf
        @method('PUT')

        <div class="card pm-user">
            <div class="pm-user-main">
                <img src="{{ $user->photo_url }}" class="pm-user-photo" alt="">
                <div>
                    <h2>{{ $user->full_name }}</h2>
                    <p>{{ $user->email }}
                        @if ($user->status)
                            <span class="status status-on ms-2">Activo</span>
                        @else
                            <span class="status status-bad ms-2">Inactivo</span>
                        @endif
                    </p>
                </div>
            </div>
            <div class="pm-user-profile">
                <label for="profileSelect" class="form-label">Perfil base (tipo de usuario)</label>
                <select name="profile_id" id="profileSelect" class="form-select" @disabled($readOnly)>
                    <option value="">Sin perfil: solo los permisos que marque</option>
                    @foreach ($profiles as $profile)
                        <option value="{{ $profile->id }}" @selected($profile->id === $user->profile_id)>{{ $profile->name }}</option>
                    @endforeach
                </select>
                <div class="form-text">El perfil da los permisos por defecto; lo que marque o quite aquí se guarda solo para este usuario.</div>
            </div>
        </div>

        @if ($readOnly)
            <div class="rules-note"><i class="bi bi-lock me-1"></i>{{ $readOnly }}</div>
        @endif

        <div class="rules-note rules-note-info" id="adminBanner" @unless ($adminMode) hidden @endunless>
            <i class="bi bi-infinity me-1"></i><strong>Administrador.</strong> Tiene acceso total y no se puede restringir.
            @unless ($readOnly)
                Para limitarle los permisos primero elija otro perfil.
            @endunless
        </div>

        @include('admin.partials.permission-matrix', [
            'checked' => $checked,
            'base' => $base,
            'allowed' => $allowed,
            'readOnly' => (bool) $readOnly,
            'adminMode' => $adminMode,
        ])

        <div class="pm-savebar">
            <div class="pm-save-info">
                <span id="pmDirty" class="pm-dirty">Sin cambios</span>
                <span id="pmDiff" class="pm-diff"></span>
            </div>
            <div class="pm-save-actions">
                <a href="{{ route('admin.users.index') }}" class="btn btn-ghost">{{ $readOnly ? 'Volver' : 'Cancelar' }}</a>
                @unless ($readOnly)
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check2-circle me-1"></i>Guardar permisos</button>
                @endunless
            </div>
        </div>
    </form>
@stop

@section('js')
    <script>
        window.pmProfiles = @json((object) $profileMap->all());
    </script>
    @include('admin.partials.permission-scripts')
@stop
