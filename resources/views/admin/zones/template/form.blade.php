<div class="form-section">Datos de la zona</div>
<div class="row g-3">
    <div class="col-12">
        {!! Form::label('name', 'Nombre de la zona', ['class' => 'form-label']) !!}
        {!! Form::text('name', null, ['class' => 'form-control', 'placeholder' => 'Ej. Zona Norte', 'required', 'maxlength' => 100]) !!}
    </div>
    <div class="col-sm-4">
        {!! Form::label('department_id', 'Departamento', ['class' => 'form-label']) !!}
        {!! Form::select('department_id', $departments, $selected['department'], ['class' => 'form-select', 'id' => 'zoneDepartment', 'required']) !!}
    </div>
    <div class="col-sm-4">
        {!! Form::label('province_id', 'Provincia', ['class' => 'form-label']) !!}
        {!! Form::select('province_id', $provinces, $selected['province'], ['class' => 'form-select', 'id' => 'zoneProvince', 'required']) !!}
    </div>
    <div class="col-sm-4">
        {!! Form::label('district_id', 'Distrito', ['class' => 'form-label']) !!}
        {!! Form::select('district_id', $districts, $selected['district'], ['class' => 'form-select', 'id' => 'zoneDistrict', 'required']) !!}
    </div>
    <div class="col-12">
        {!! Form::label('description', 'Descripción', ['class' => 'form-label']) !!}
        {!! Form::textarea('description', null, ['class' => 'form-control', 'rows' => 3, 'maxlength' => 1000, 'placeholder' => 'Agregue una descripción de la zona']) !!}
    </div>
    <div class="col-sm-6">
        {!! Form::label('avg_waste', 'Residuos promedio (kg)', ['class' => 'form-label']) !!}
        {!! Form::number('avg_waste', null, ['class' => 'form-control', 'step' => '0.01', 'min' => 0, 'placeholder' => 'Ej. 150.50']) !!}
        <div class="form-text">Cantidad promedio de residuos en kilogramos por día.</div>
    </div>
    <div class="col-sm-6">
        {!! Form::label('status', 'Estado', ['class' => 'form-label']) !!}
        {!! Form::select('status', [1 => 'Activa', 0 => 'Inactiva'], isset($zone) ? (int) $zone->status : 1, ['class' => 'form-select', 'required']) !!}
    </div>
</div>

<div class="form-section">Perímetro de la zona</div>

{{-- El área va arriba del mapa para verla cambiar mientras se dibuja; el usuario puede ajustarla sin que cambie el dibujo. --}}
<div class="row g-3 mb-3">
    <div class="col-sm-6">
        {!! Form::label('area_km2', 'Área de la zona (km²)', ['class' => 'form-label']) !!}
        {!! Form::number('area_km2', isset($zone) ? number_format($zone->displayAreaKm2(), 4, '.', '') : null, ['class' => 'form-control', 'id' => 'zoneArea', 'step' => 'any', 'min' => 0, 'placeholder' => 'Se calcula al dibujar']) !!}
        <div class="form-text area-ha" id="zoneAreaHa"></div>
    </div>
</div>

{{-- Mapa interactivo con su buscador. «Ampliar mapa» lo abre a pantalla casi completa (clase is-expanded) para dibujar con comodidad. --}}
<div class="zone-map-wrap" id="zoneMapWrap">
    <div class="zmw-bar">
        <div class="zmw-title"><i class="bi bi-pentagon me-1"></i>Dibuje el perímetro de la zona</div>
        <div class="zmw-stats" id="zmwCount">0 coordenadas</div>
        {{-- Misma área que el campo de arriba (se mantienen iguales); sin «name», para que solo viaje el campo del formulario. --}}
        <div class="zmw-area">
            <label for="zmwAreaInput">Área (km²)</label>
            <input type="number" id="zmwAreaInput" class="form-control form-control-sm" step="any" min="0" placeholder="—">
            <span class="area-ha" id="zmwAreaHa"></span>
        </div>
        <button type="button" class="btn btn-primary btn-sm" id="zoneCollapse"><i class="bi bi-check2 me-1"></i>Listo</button>
    </div>

    <div class="zone-search">
        <label class="form-label" for="zoneSearch">Buscar dirección dentro del distrito</label>
        <div class="input-group">
            <input type="text" id="zoneSearch" class="form-control" autocomplete="off"
                placeholder="Escriba una dirección o institución (ej. Av. Chiclayo, Mercado Modelo)">
            <button type="button" class="btn btn-ghost" id="zoneSearchBtn" title="Buscar en el mapa"><i class="bi bi-search"></i></button>
        </div>
        <div class="zone-results" id="zoneSearchResults" hidden></div>
    </div>

    <div class="zmw-head">
        <label class="form-label" for="zoneMap">Mapa interactivo de la zona</label>
        <button type="button" class="btn btn-ghost btn-sm" id="zoneExpand" title="Abrir el mapa a pantalla casi completa">
            <i class="bi bi-arrows-fullscreen me-1"></i>Ampliar mapa
        </button>
    </div>
    <div id="zoneMap" class="zone-map"
        data-refs="{{ json_encode($references) }}"
        data-points="{{ json_encode(isset($zone) ? $zone->points() : []) }}"></div>
    <div class="form-text zmw-help">Las zonas ya creadas se muestran en rojo como referencia: no se puede dibujar encima de ellas, el punto se ajusta a su borde. Dibuje o ajuste el perímetro directamente en el mapa.</div>
</div>

<div class="coords-head">
    <span class="form-label mb-0">Coordenadas del perímetro</span>
    <span class="coords-count" id="zoneCount">0 coordenadas</span>
</div>
<div class="coords-list" id="zoneCoords"></div>
<div class="coords-actions">
    <button type="button" class="btn btn-primary btn-sm" id="zoneAddPoint"><i class="bi bi-plus-lg me-1"></i>Agregar coordenada</button>
    <button type="button" class="btn btn-ghost btn-sm" id="zoneClear"><i class="bi bi-arrow-counterclockwise me-1"></i>Limpiar mapa y coordenadas</button>
</div>
<div class="form-text mb-2">Mínimo 3 coordenadas. Trace el perímetro con el ícono del polígono del mapa, o escriba la latitud y la longitud de cada punto.</div>

{{-- El perímetro viaja en este campo como texto JSON ([[latitud, longitud], ...]); los avisos de error se muestran debajo. --}}
<input type="hidden" name="points" id="zonePoints" value="{{ json_encode(isset($zone) ? $zone->points() : []) }}">

<script>window.zoneFormReady && window.zoneFormReady();</script>
