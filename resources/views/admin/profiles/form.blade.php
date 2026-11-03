@extends('adminlte::page')

@php
    $editing = $profile->exists;
@endphp

@section('title', ($editing ? 'Editar perfil' : 'Nuevo perfil') . ' | Sistema RSU')

@section('content')
    <div class="page-head">
        <div>
            <p class="eyebrow">Gestión de usuarios · Perfiles</p>
            <h1>{{ $editing ? 'Perfil «' . $profile->name . '»' : 'Nuevo perfil' }}</h1>
            <p class="lead">Marque lo que podrá hacer quien tenga este perfil. Después se asigna a los usuarios en una sola elección.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('admin.profiles.index') }}" class="btn btn-ghost"><i class="bi bi-arrow-left me-1"></i>Volver a perfiles</a>
        </div>
    </div>

    <form id="permForm" autocomplete="off"
        action="{{ $editing ? route('admin.profiles.update', $profile) : route('admin.profiles.store') }}" method="POST">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <div class="card pm-user">
            <div class="row g-3 w-100">
                <div class="col-md-4">
                    <label for="name" class="form-label">Nombre del perfil</label>
                    <input type="text" name="name" id="name" class="form-control pm-watch" maxlength="100" required
                        value="{{ old('name', $profile->name) }}" placeholder="Ej. Control de personal" @disabled($readOnly)>
                </div>
                <div class="col-md-8">
                    <label for="description" class="form-label">Descripción</label>
                    <input type="text" name="description" id="description" class="form-control pm-watch" maxlength="1000"
                        value="{{ old('description', $profile->description) }}" placeholder="Para qué sirve este perfil (opcional)" @disabled($readOnly)>
                </div>
            </div>
        </div>

        @if ($readOnly)
            <div class="rules-note rules-note-info">
                <i class="bi bi-infinity me-1"></i><strong>Administrador.</strong> Este perfil tiene acceso total
                y no se modifica ni se elimina: siempre debe existir una cuenta que lo pueda todo.
            </div>
        @endif

        @include('admin.partials.permission-matrix', [
            'checked' => $checked,
            'allowed' => $allowed,
            'readOnly' => $readOnly,
            'adminMode' => false,
        ])

        <div class="pm-savebar">
            <div class="pm-save-info">
                <span id="pmDirty" class="pm-dirty">{{ $editing ? 'Sin cambios' : 'Perfil nuevo' }}</span>
            </div>
            <div class="pm-save-actions">
                <a href="{{ route('admin.profiles.index') }}" class="btn btn-ghost">{{ $readOnly ? 'Volver' : 'Cancelar' }}</a>
                @unless ($readOnly)
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check2-circle me-1"></i>{{ $editing ? 'Guardar cambios' : 'Crear perfil' }}</button>
                @endunless
            </div>
        </div>
    </form>
@stop

@section('js')
    @include('admin.partials.permission-scripts')
@stop
