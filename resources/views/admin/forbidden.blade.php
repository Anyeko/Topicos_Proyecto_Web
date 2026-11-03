@extends('adminlte::page')

@section('title', 'Sin permiso | Sistema RSU')

@section('content')
    <div class="forbidden">
        <span class="forbidden-icon"><i class="bi bi-shield-lock"></i></span>
        <h1>Acceso restringido</h1>
        <p>{{ $message }}</p>
        <div class="forbidden-actions">
            <a href="{{ route('admin.index') }}" class="btn btn-primary"><i class="bi bi-house me-1"></i>Ir al inicio</a>
            <button type="button" class="btn btn-ghost" onclick="history.back()"><i class="bi bi-arrow-left me-1"></i>Volver</button>
        </div>
    </div>
@stop
