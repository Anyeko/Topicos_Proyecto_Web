{{--
    Matriz de permisos (usuarios y perfiles). Una tabla por módulo: una fila por recurso y una columna por acción
    (Ver, Crear, Editar, Eliminar) más sus acciones propias. Marcar una fila, una columna o un módulo entero cuesta un clic.

    Variables:
      $checked   permisos marcados ahora
      $base      (opcional) permisos del perfil: si viene, cada casilla se distingue entre «del perfil», «añadido» y «quitado»
      $allowed   (opcional) permisos que quien edita puede conceder; null = todos. Los demás se muestran bloqueados.
      $readOnly  (opcional) true/texto: la matriz se muestra sin poder cambiarse (administrador, o la propia cuenta)
    El JS está en admin.partials.permission-scripts.
--}}
@php
    $modules = \App\Support\Permissions::modules();
    $total = count(\App\Support\Permissions::all());
    $checkedSet = array_flip($checked ?? []);
    $hasBase = ($base ?? null) !== null;
    $baseSet = array_flip($base ?? []);
    $allowedSet = ($allowed ?? null) === null ? null : array_flip($allowed);
    $locked = (bool) ($readOnly ?? false);
    // Perfil de administrador: todo marcado y sin poder cambiarse, pero se puede elegir otro perfil (lo desbloquea).
    $adminMode = (bool) ($adminMode ?? false);

    // Casilla de un permiso: marcada si se tiene, bloqueada si la matriz es de solo lectura o quien edita no lo puede dar.
    $box = function (string $key, string $label, string $resource, string $action) use ($checkedSet, $hasBase, $baseSet, $allowedSet, $locked, $adminMode) {
        $serverLocked = $locked || ($allowedSet !== null && ! isset($allowedSet[$key]));
        $title = $label . ' · ' . $key . ($serverLocked && ! $locked ? ' (no puede concederlo: usted no lo tiene)' : '');

        return '<label class="pm-check' . ($serverLocked ? ' is-locked' : '') . '" title="' . e($title) . '">'
            . '<input type="checkbox" name="permissions[]" value="' . e($key) . '" data-resource="' . e($resource) . '" data-action="' . e($action) . '"'
            . ($hasBase ? ' data-default="' . (isset($baseSet[$key]) ? 1 : 0) . '"' : '')
            . ($serverLocked ? ' data-locked="1" disabled' : ($adminMode ? ' disabled' : ''))
            . (isset($checkedSet[$key]) ? ' checked' : '') . '>'
            . '<span class="pm-box"><i class="bi bi-check-lg"></i></span>'
            . '<span class="visually-hidden">' . e($label) . '</span></label>';
    };
@endphp

<div class="pm{{ $adminMode ? ' is-admin' : '' }}" id="pm" data-total="{{ $total }}" data-base="{{ $hasBase ? 1 : 0 }}" data-locked="{{ $locked ? 1 : 0 }}" data-admin="{{ $adminMode ? 1 : 0 }}">
    <div class="pm-toolbar">
        <div class="pm-search">
            <i class="bi bi-search"></i>
            <input type="search" id="pmSearch" class="form-control" placeholder="Buscar un recurso (contratos, zonas...)" autocomplete="off">
        </div>

        @unless ($locked)
            <div class="pm-tools">
                <button type="button" class="btn btn-ghost btn-sm" data-pm="all"><i class="bi bi-check2-all me-1"></i>Marcar todo</button>
                <button type="button" class="btn btn-ghost btn-sm" data-pm="view"><i class="bi bi-eye me-1"></i>Solo lectura</button>
                <button type="button" class="btn btn-ghost btn-sm" data-pm="none"><i class="bi bi-x-lg me-1"></i>Quitar todo</button>
                @if ($hasBase)
                    <button type="button" class="btn btn-ghost btn-sm" data-pm="reset" title="Volver a los permisos del perfil"><i class="bi bi-arrow-counterclockwise me-1"></i>Volver al perfil</button>
                @endif
            </div>
        @endunless

        <div class="pm-total"><strong id="pmCount">0</strong> de {{ $total }} permisos</div>
    </div>

    @if ($hasBase && ! $locked)
        <div class="pm-legend">
            <span><i class="pm-dot pm-dot-base"></i>Del perfil</span>
            <span><i class="pm-dot pm-dot-added"></i>Añadido a este usuario</span>
            <span><i class="pm-dot pm-dot-removed"></i>Quitado a este usuario</span>
        </div>
    @endif

    <div class="pm-layout">
        <nav class="pm-nav" aria-label="Módulos">
            @foreach ($modules as $module)
                <a href="#pm-{{ $module['key'] }}" class="pm-nav-item" data-module="{{ $module['key'] }}">
                    <i class="bi {{ $module['icon'] }}"></i>
                    <span class="pm-nav-label">{{ $module['label'] }}</span>
                    <span class="pm-nav-count" data-count-for="{{ $module['key'] }}">0</span>
                </a>
            @endforeach
        </nav>

        <div class="pm-body">
            @foreach ($modules as $module)
                <section class="pm-module" id="pm-{{ $module['key'] }}" data-module="{{ $module['key'] }}">
                    <header class="pm-module-head">
                        <span class="pm-module-icon"><i class="bi {{ $module['icon'] }}"></i></span>
                        <div class="pm-module-title">
                            <h3>{{ $module['label'] }}</h3>
                            <p>{{ $module['description'] }}</p>
                        </div>
                        <span class="pm-module-count"><b data-module-count="{{ $module['key'] }}">0</b> / <span data-module-total="{{ $module['key'] }}">0</span></span>
                        @unless ($locked)
                            <label class="pm-switch" title="Marcar o quitar todo el módulo">
                                <input type="checkbox" class="pm-agg" data-scope="module" data-module="{{ $module['key'] }}">
                                <span class="pm-switch-track"></span>
                                <span class="pm-switch-text">Todo el módulo</span>
                            </label>
                        @endunless
                    </header>

                    <div class="pm-scroll">
                        <table class="pm-table">
                            <thead>
                                <tr>
                                    <th class="pm-resource-col">Recurso</th>
                                    @foreach (\App\Support\Permissions::ACTIONS as $action => $meta)
                                        <th class="pm-action-col">
                                            <span class="pm-action"><i class="bi {{ $meta['icon'] }}"></i>{{ $meta['label'] }}</span>
                                            @unless ($locked)
                                                <input type="checkbox" class="pm-agg pm-mini" data-scope="col" data-module="{{ $module['key'] }}" data-action="{{ $action }}" title="Marcar «{{ $meta['label'] }}» en todo el módulo">
                                            @endunless
                                        </th>
                                    @endforeach
                                    <th class="pm-extra-col">Otras acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($module['resources'] as $resource)
                                    <tr class="pm-row" data-resource="{{ $resource['key'] }}" data-search="{{ \Illuminate\Support\Str::lower($resource['label'] . ' ' . $module['label']) }}">
                                        <th scope="row" class="pm-resource">
                                            <span class="pm-resource-name"><i class="bi {{ $resource['icon'] }}"></i>{{ $resource['label'] }}</span>
                                            @unless ($locked)
                                                <input type="checkbox" class="pm-agg pm-mini" data-scope="row" data-resource="{{ $resource['key'] }}" title="Marcar todo «{{ $resource['label'] }}»">
                                            @endunless
                                        </th>
                                        @foreach (\App\Support\Permissions::ACTIONS as $action => $meta)
                                            @php
                                                $key = $resource['cells'][$action];
                                            @endphp
                                            <td class="pm-cell {{ $key ? '' : 'pm-na' }}">
                                                @if ($key)
                                                    {!! $box($key, $meta['label'] . ' ' . mb_strtolower($resource['label']), $resource['key'], $action) !!}
                                                @else
                                                    <span title="No aplica a este recurso">—</span>
                                                @endif
                                            </td>
                                        @endforeach
                                        <td class="pm-extras">
                                            @forelse ($resource['extras'] as $extraKey => $extraLabel)
                                                @php
                                                    $serverLocked = $locked || ($allowedSet !== null && ! isset($allowedSet[$extraKey]));
                                                @endphp
                                                <label class="pm-extra{{ $serverLocked ? ' is-locked' : '' }}" title="{{ $extraKey }}">
                                                    <input type="checkbox" name="permissions[]" value="{{ $extraKey }}" data-resource="{{ $resource['key'] }}" data-action="extra"
                                                        @if ($hasBase) data-default="{{ isset($baseSet[$extraKey]) ? 1 : 0 }}" @endif
                                                        @if ($serverLocked) data-locked="1" disabled @elseif ($adminMode) disabled @endif @checked(isset($checkedSet[$extraKey]))>
                                                    <span>{{ $extraLabel }}</span>
                                                </label>
                                            @empty
                                                <span class="pm-none">—</span>
                                            @endforelse
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endforeach
            <p class="pm-empty" id="pmEmpty" hidden><i class="bi bi-search me-1"></i>Ningún recurso coincide con la búsqueda.</p>
        </div>
    </div>
</div>
