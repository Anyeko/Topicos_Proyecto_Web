@extends('adminlte::page')

@section('title', 'Inicio | RSU Reciclaje')

@section('content_header')
    <h1>Proyecto RSU Reciclaje</h1>
@stop

@section('content')
    <p class="text-muted">Gestión de residuos sólidos: vehículos, personal y programación de recolección.</p>

    <div class="row">
        @foreach ([
            ['label' => 'Vehículos', 'value' => $vehicles, 'icon' => 'bi-truck', 'color' => 'primary', 'route' => 'admin.vehicles.index'],
            ['label' => 'Vehículos disponibles', 'value' => $available, 'icon' => 'bi-check2-circle', 'color' => 'success', 'route' => 'admin.vehicles.index'],
            ['label' => 'Personal', 'value' => $personnel, 'icon' => 'bi-people', 'color' => 'info', 'route' => 'admin.personnel.index'],
            ['label' => 'Con asistencia hoy', 'value' => $presentToday . ' / ' . $personnel, 'icon' => 'bi-calendar-check', 'color' => 'secondary', 'route' => 'admin.attendances.index'],
            ['label' => 'Turnos', 'value' => $schedules, 'icon' => 'bi-clock', 'color' => 'warning', 'route' => 'admin.schedules.index'],
        ] as $box)
            <div class="col-md-6 col-xl mb-3">
                <a href="{{ route($box['route']) }}" class="text-decoration-none">
                    <div class="card text-bg-{{ $box['color'] }} h-100 mb-0">
                        <div class="card-body d-flex justify-content-between align-items-center">
                            <div>
                                <div class="fs-1 fw-bold lh-1">{{ $box['value'] }}</div>
                                <div class="mt-2">{{ $box['label'] }}</div>
                            </div>
                            <i class="bi {{ $box['icon'] }}" style="font-size:3rem; opacity:.5"></i>
                        </div>
                    </div>
                </a>
            </div>
        @endforeach
    </div>
@stop
