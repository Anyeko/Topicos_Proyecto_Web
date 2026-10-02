@php
    $currentCode = isset($vehiclecolor) ? $vehiclecolor->code : '#0372AE';
    $presets = ['#FFFFFF', '#E5E7EB', '#808080', '#111827', '#DC2626', '#EA580C', '#F59E0B', '#FACC15', '#16A34A', '#059669', '#0372AE', '#2563EB', '#7C3AED', '#DB2777', '#92400E', '#1E3A8A'];
@endphp
<div class="mb-3">
    {!! Form::label('name', 'Nombre del color', ['class' => 'form-label']) !!}
    {!! Form::text('name', null, ['class' => 'form-control', 'placeholder' => 'Ej. Verde institucional', 'required', 'maxlength' => 100]) !!}
</div>

<div class="form-section">Tono</div>
<div class="swatch-row" id="colorPresets" role="group" aria-label="Colores sugeridos">
    @foreach ($presets as $preset)
        <button type="button" class="swatch-btn" data-color="{{ $preset }}" style="background: {{ $preset }}" title="{{ $preset }}"></button>
    @endforeach
</div>
<div class="mb-3">
    {!! Form::label('code', 'Código hexadecimal (RGB)', ['class' => 'form-label']) !!}
    <div class="input-group">
        {!! Form::text('code', $currentCode, ['class' => 'form-control text-uppercase', 'id' => 'colorCode', 'placeholder' => '#RRGGBB', 'required', 'maxlength' => 7, 'autocomplete' => 'off']) !!}
        <input type="color" class="form-control form-control-color" id="colorPicker" value="{{ strtolower($currentCode) }}" title="Elegir otro tono" style="max-width:4.5rem">
    </div>
    <div class="form-text">Elija uno de los tonos sugeridos, use el selector o escriba el código.</div>
</div>
<div class="color-card mb-3">
    <div class="color-dot" id="colorDot" style="background: {{ $currentCode }}"></div>
    <div>
        <div class="color-hex" id="colorHex">{{ $currentCode }}</div>
        <div class="color-rgb" id="colorRgb"></div>
    </div>
</div>

<div class="mb-1">
    {!! Form::label('description', 'Notas', ['class' => 'form-label']) !!}
    {!! Form::textarea('description', null, ['class' => 'form-control', 'placeholder' => 'Acabado, uso o cualquier detalle del color', 'rows' => 3]) !!}
</div>
