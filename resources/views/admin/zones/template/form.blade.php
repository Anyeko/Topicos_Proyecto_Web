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

<div class="zone-search">
    <label class="form-label" for="zoneSearch">Buscar dirección dentro del distrito</label>
    <div class="input-group">
        <input type="text" id="zoneSearch" class="form-control" autocomplete="off"
            placeholder="Escriba una dirección o institución (ej. Av. Chiclayo, Mercado Modelo)">
        <button type="button" class="btn btn-ghost" id="zoneSearchBtn" title="Buscar en el mapa"><i class="bi bi-search"></i></button>
    </div>
    <div class="zone-results" id="zoneSearchResults" hidden></div>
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

<div class="zone-map-wrap">
    <label class="form-label" for="zoneMap">Mapa interactivo de la zona</label>
    <div id="zoneMap" class="zone-map"
        data-refs="{{ json_encode($references) }}"
        data-points="{{ json_encode(isset($zone) ? $zone->points() : []) }}"></div>
    <div class="form-text">Las zonas ya creadas se muestran en rojo como referencia. Dibuje o ajuste el perímetro directamente en el mapa.</div>
</div>

<script>window.zoneFormReady && window.zoneFormReady();</script>
