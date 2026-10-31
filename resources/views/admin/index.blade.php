@extends('adminlte::page')

@section('title', 'Inicio | Sistema RSU')

@php
    // Foto institucional: se muestra completa si existe public/images/edificio-municipal.jpg.
    $photo = file_exists(public_path('images/edificio-municipal.jpg')) ? asset('images/edificio-municipal.jpg') : null;

    $hour = (int) now()->format('G');
    $greeting = $hour < 12 ? 'Buenos días' : ($hour < 19 ? 'Buenas tardes' : 'Buenas noches');
    $firstName = \Illuminate\Support\Str::of(auth()->user()->name)->before(' ');

    $sections = [
        'Monitoreo' => [
            ['icon' => 'bi-speedometer2', 'name' => 'Dashboard', 'desc' => 'Qué zonas pueden iniciar hoy', 'route' => 'admin.dashboard'],
        ],
        'Flota' => [
            ['icon' => 'bi-truck', 'name' => 'Vehículos', 'desc' => 'Unidades, capacidades y fotos', 'route' => 'admin.vehicles.index'],
            ['icon' => 'bi-diagram-3', 'name' => 'Tipos de vehículo', 'desc' => 'Clasificación de la flota', 'route' => 'admin.vehicletypes.index'],
            ['icon' => 'bi-patch-check', 'name' => 'Marcas', 'desc' => 'Fabricantes y sus logos', 'route' => 'admin.brands.index'],
            ['icon' => 'bi-boxes', 'name' => 'Modelos', 'desc' => 'Versiones por marca', 'route' => 'admin.brandmodels.index'],
            ['icon' => 'bi-palette2', 'name' => 'Colores', 'desc' => 'Paleta de la flota', 'route' => 'admin.vehiclecolors.index'],
        ],
        'Personal' => [
            ['icon' => 'bi-person-gear', 'name' => 'Tipos de personal', 'desc' => 'Roles del servicio', 'route' => 'admin.usertypes.index'],
            ['icon' => 'bi-person-vcard', 'name' => 'Personal', 'desc' => 'Conductores y ayudantes', 'route' => 'admin.personnel.index'],
            ['icon' => 'bi-file-earmark-text', 'name' => 'Contratos', 'desc' => 'Quién puede ser asignado', 'route' => 'admin.contracts.index'],
            ['icon' => 'bi-person-check', 'name' => 'Asistencias', 'desc' => 'Control diario de marcaciones', 'route' => 'admin.attendances.index'],
            ['icon' => 'bi-airplane', 'name' => 'Vacaciones', 'desc' => 'Solicitudes y días disponibles', 'route' => 'admin.vacations.index'],
        ],
        'Programación' => [
            ['icon' => 'bi-clock-history', 'name' => 'Turnos', 'desc' => 'Horarios de recolección', 'route' => 'admin.schedules.index'],
            ['icon' => 'bi-geo-alt', 'name' => 'Zonas', 'desc' => 'Perímetros en el mapa', 'route' => 'admin.zones.index'],
            ['icon' => 'bi-flag', 'name' => 'Feriados', 'desc' => 'Días sin recorrido', 'route' => 'admin.holidays.index'],
            ['icon' => 'bi-people', 'name' => 'Grupos de personal', 'desc' => 'Plantillas de cuadrilla', 'route' => 'admin.staffgroups.index'],
            ['icon' => 'bi-calendar-check', 'name' => 'Programación', 'desc' => 'Recorridos por día y zona', 'route' => 'admin.programmings.index'],
        ],
        'Gestión de cambios' => [
            ['icon' => 'bi-chat-left-text', 'name' => 'Motivos de cambio', 'desc' => 'Por qué se reprograma', 'route' => 'admin.changereasons.index'],
            ['icon' => 'bi-arrow-left-right', 'name' => 'Cambios', 'desc' => 'Historial y cambios masivos', 'route' => 'admin.changes.index'],
        ],
    ];
@endphp

@section('content')
    <div class="home-top">
        <figure class="home-photo">
            @if ($photo)
                <img src="{{ $photo }}" alt="Palacio municipal de José Leonardo Ortiz">
            @else
                <div class="home-photo-empty"><i class="bi bi-building"></i></div>
            @endif
            <figcaption>Municipalidad Distrital de José Leonardo Ortiz</figcaption>
        </figure>

        <div class="home-welcome">
            <p class="home-date">{{ now()->translatedFormat('l j \d\e F, Y') }}</p>
            <h1>{{ $greeting }}, {{ $firstName }}</h1>
            <p class="home-lead">Elija un módulo para continuar con la gestión del servicio de recolección de residuos sólidos.</p>
        </div>
    </div>

    @foreach ($sections as $title => $modules)
        <h3 class="section-title">{{ $title }}</h3>
        <div class="module-grid">
            @foreach ($modules as $module)
                <a href="{{ route($module['route']) }}" class="module-card">
                    <span class="module-icon"><i class="bi {{ $module['icon'] }}"></i></span>
                    <span>
                        <span class="module-name">{{ $module['name'] }}</span>
                        <span class="module-desc">{{ $module['desc'] }}</span>
                    </span>
                    <i class="bi bi-arrow-right module-go"></i>
                </a>
            @endforeach
        </div>
    @endforeach
@stop
