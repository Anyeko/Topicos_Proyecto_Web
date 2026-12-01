@extends('adminlte::page')

@section('title', 'Inicio')

{{--
    Inicio del panel: lo que importa del día (indicadores, qué hace cada zona hoy, lo que necesita atención y pocos accesos rápidos).
    Los módulos no se listan aquí: se entra a ellos por el menú lateral, que se despliega por sectores y tiene su buscador.
    Variable: $home (App\Support\HomeSummary). Cada cuenta ve solo lo que sus permisos le dejan abrir.
--}}
@php
    // Foto institucional: se muestra si existe public/images/edificio-municipal.jpg.
    $photo = file_exists(public_path('images/edificio-municipal.jpg')) ? asset('images/edificio-municipal.jpg') : null;

    $hour = (int) now()->format('G');
    $greeting = $hour < 12 ? 'Buenos días' : ($hour < 19 ? 'Buenas tardes' : 'Buenas noches');
    $firstName = \Illuminate\Support\Str::of(auth()->user()->name)->before(' ');

    $counts = $home['counts'];
    $hasToday = collect($home['kpis'])->contains('key', 'today');

    // Una cuenta con permisos pero sin nada que mostrar aquí (por ejemplo, solo puede ver Zonas) se orienta hacia el menú.
    $onlyMenu = $home['has_access'] && ! $hasToday && empty($home['kpis']) && empty($home['attention']) && empty($home['actions']);
@endphp

@section('content')
    <section class="hm-hero">
        <div class="hm-hero-main">
            <p class="hm-date">{{ now()->translatedFormat('l j \d\e F, Y') }}</p>
            <h1>{{ $greeting }}, {{ $firstName }}</h1>
            @if ($hasToday)
                <p class="hm-lead">
                    @if ($counts['programmings'] === 0)
                        Hoy no hay recorridos programados.
                    @else
                        @php
                            $parts = [
                                '<b>' . $counts['running'] . '</b> en ruta',
                                '<b>' . $counts['finished'] . '</b> ' . ($counts['finished'] === 1 ? 'finalizado' : 'finalizados'),
                            ];
                            if ($counts['late'] > 0) {
                                $parts[] = '<b class="hm-late">' . $counts['late'] . '</b> sin iniciar';
                            }
                        @endphp
                        Hoy hay <b>{{ $counts['programmings'] }}</b> {{ $counts['programmings'] === 1 ? 'recorrido programado' : 'recorridos programados' }}: {!! implode(', ', $parts) !!}.
                    @endif
                </p>
            @elseif ($home['has_access'])
                <p class="hm-lead">Elija un módulo en el menú de la izquierda para continuar con la gestión del servicio.</p>
            @endif
        </div>

        @if ($photo)
            <figure class="hm-photo"><img src="{{ $photo }}" alt="Palacio municipal de José Leonardo Ortiz"></figure>
        @endif
    </section>

    @unless ($home['has_access'])
        <div class="rules-note"><i class="bi bi-lock me-1"></i>Su cuenta todavía no tiene permisos asignados.
            Pida a un administrador que le asigne un perfil para empezar a trabajar.</div>
    @endunless

    @if ($onlyMenu)
        <div class="hm-card hm-menu-hint">
            <i class="bi bi-layout-sidebar"></i>
            <span><b>Sus módulos están en el menú lateral.</b> Despliegue un sector, o escriba en «Buscar en el menú» para encontrar uno al instante.</span>
        </div>
    @endif

    @if (! empty($home['kpis']))
        <div class="hm-kpis">
            @foreach ($home['kpis'] as $kpi)
                <a href="{{ route($kpi['route']) }}" class="hm-kpi hm-tone-{{ $kpi['tone'] }}">
                    <span class="hm-kpi-icon"><i class="bi {{ $kpi['icon'] }}"></i></span>
                    <span class="hm-kpi-body">
                        <span class="hm-kpi-value">{{ $kpi['value'] }}</span>
                        <span class="hm-kpi-label">{{ $kpi['label'] }}</span>
                        <span class="hm-kpi-sub">{{ $kpi['sub'] }}</span>
                    </span>
                </a>
            @endforeach
        </div>
    @endif

    @if ($hasToday || ! empty($home['attention']) || ! empty($home['actions']))
        <div class="hm-grid">
            @if ($hasToday)
                <section class="hm-card hm-today">
                    <header class="hm-card-head">
                        <h2><i class="bi bi-geo-alt"></i> Hoy en las zonas</h2>
                        @if ($home['today_total'] > count($home['today']))
                            <span class="hm-card-note">Mostrando {{ count($home['today']) }} de {{ $home['today_total'] }}</span>
                        @endif
                    </header>

                    @forelse ($home['today'] as $row)
                        <div class="hm-row">
                            <div class="hm-row-main">
                                <b>{{ $row['zone'] }}</b>
                                <span>{{ $row['schedule'] }} · {{ $row['vehicle'] }}@if ($row['driver']) · {{ $row['driver'] }}@endif</span>
                            </div>
                            <span class="hm-state hm-state-{{ $row['state'] }}">{{ $row['state_label'] }}@if ($row['paused_minutes'] !== null) · {{ $row['paused_minutes'] }} min @endif</span>
                        </div>
                    @empty
                        <p class="hm-empty"><i class="bi bi-calendar-x"></i> No hay recorridos programados para hoy.</p>
                    @endforelse
                </section>
            @endif

            <div class="hm-side">
                @if ($hasToday || ! empty($home['attention']))
                    <section class="hm-card">
                        <header class="hm-card-head"><h2><i class="bi bi-bell"></i> Requiere atención</h2></header>
                        @forelse ($home['attention'] as $item)
                            <a href="{{ route($item['route']) }}" class="hm-alert hm-alert-{{ $item['level'] }}">
                                <i class="bi {{ $item['icon'] }}"></i>
                                <span>
                                    <b>{{ $item['title'] }}</b>
                                    @if ($item['detail'])<small>{{ $item['detail'] }}</small>@endif
                                </span>
                                <i class="bi bi-chevron-right hm-alert-go"></i>
                            </a>
                        @empty
                            <p class="hm-empty hm-empty-ok"><i class="bi bi-check-circle"></i> Todo en orden por ahora.</p>
                        @endforelse
                    </section>
                @endif

                @if (! empty($home['actions']))
                    <section class="hm-card">
                        <header class="hm-card-head"><h2><i class="bi bi-lightning-charge"></i> Accesos rápidos</h2></header>
                        <div class="hm-actions">
                            @foreach ($home['actions'] as $action)
                                <a href="{{ route($action['route']) }}" class="hm-action"><i class="bi {{ $action['icon'] }}"></i>{{ $action['name'] }}</a>
                            @endforeach
                        </div>
                    </section>
                @endif
            </div>
        </div>
    @endif
@stop
