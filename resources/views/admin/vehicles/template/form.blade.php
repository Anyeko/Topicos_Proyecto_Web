@if ($brands->isEmpty())
    <div class="alert alert-warning small" role="alert">
        Aún no hay marcas con modelos registrados. Primero agregue un modelo en <strong>Flota → Modelos</strong>.
    </div>
@endif
<div class="form-section">Identificación</div>
<div class="row g-3">
    <div class="col-sm-6">
        {!! Form::label('code', 'Código del vehículo', ['class' => 'form-label']) !!}
        {!! Form::text('code', null, ['class' => 'form-control text-uppercase', 'placeholder' => 'Ej. VEH-014', 'required', 'maxlength' => 30]) !!}
    </div>
    <div class="col-sm-6">
        {!! Form::label('name', 'Nombre', ['class' => 'form-label']) !!}
        {!! Form::text('name', null, ['class' => 'form-control', 'placeholder' => 'Ej. Compactadora 14', 'required', 'maxlength' => 100]) !!}
    </div>
    <div class="col-sm-6">
        {!! Form::label('plate', 'Placa de rodaje', ['class' => 'form-label']) !!}
        {!! Form::text('plate', null, ['class' => 'form-control text-uppercase', 'placeholder' => 'ABC-123', 'required', 'maxlength' => 10]) !!}
    </div>
    <div class="col-sm-6">
        {!! Form::label('year', 'Año de fabricación', ['class' => 'form-label']) !!}
        {!! Form::number('year', null, ['class' => 'form-control', 'placeholder' => date('Y'), 'required', 'min' => 1950, 'max' => date('Y') + 1]) !!}
    </div>
</div>

<div class="form-section">Clasificación</div>
<div class="row g-3">
    <div class="col-sm-6">
        {!! Form::label('type_id', 'Tipo de vehículo', ['class' => 'form-label']) !!}
        {!! Form::select('type_id', $types, null, ['class' => 'form-select', 'placeholder' => 'Elija un tipo', 'required']) !!}
    </div>
    <div class="col-sm-6">
        {!! Form::label('color_id', 'Color', ['class' => 'form-label']) !!}
        {!! Form::select('color_id', $colors, null, ['class' => 'form-select', 'placeholder' => 'Elija un color', 'required']) !!}
    </div>
    <div class="col-sm-6">
        {!! Form::label('brand_id', 'Marca', ['class' => 'form-label']) !!}
        {!! Form::select('brand_id', $brands, null, ['class' => 'form-select', 'placeholder' => 'Elija una marca', 'required']) !!}
        <div class="form-text">Solo aparecen las marcas que ya tienen modelos.</div>
    </div>
    <div class="col-sm-6">
        {!! Form::label('model_id', 'Modelo', ['class' => 'form-label']) !!}
        {!! Form::select('model_id', $models, null, array_filter([
            'class' => 'form-select',
            'placeholder' => 'Primero elija la marca',
            'required' => true,
            // Se habilita al elegir la marca (el modelo depende de ella).
            'disabled' => $models->isEmpty(),
        ])) !!}
    </div>
</div>

<div class="form-section">Capacidades</div>
<div class="row g-3">
    <div class="col-sm-6">
        {!! Form::label('load_capacity', 'Carga útil (Tn)', ['class' => 'form-label']) !!}
        {!! Form::number('load_capacity', null, ['class' => 'form-control', 'placeholder' => 'Ej. 9528', 'required', 'min' => 0, 'step' => '0.01']) !!}
    </div>
    <div class="col-sm-6">
        {!! Form::label('fuel_capacity', 'Tanque de combustible (L)', ['class' => 'form-label']) !!}
        {!! Form::number('fuel_capacity', null, ['class' => 'form-control', 'placeholder' => 'Ej. 250', 'required', 'min' => 0, 'step' => '0.01']) !!}
    </div>
    <div class="col-sm-6">
        {!! Form::label('compaction_capacity', 'Compactación (Tn)', ['class' => 'form-label']) !!}
        {!! Form::number('compaction_capacity', null, ['class' => 'form-control', 'placeholder' => 'Ej. 180 (0 si no compacta)', 'required', 'min' => 0, 'step' => '0.01']) !!}
    </div>
    <div class="col-sm-6">
        {!! Form::label('occupant_capacity', 'Personas a bordo', ['class' => 'form-label']) !!}
        {!! Form::number('occupant_capacity', null, ['class' => 'form-control', 'placeholder' => 'Ej. 3', 'required', 'min' => 1, 'max' => 100]) !!}
        <div class="form-text">Define cuántas personas se podrán asignar al vehículo.</div>
    </div>
</div>

<div class="form-section">Estado y notas</div>
<div class="row g-3">
    <div class="col-sm-6">
        {!! Form::label('status', 'Estado actual', ['class' => 'form-label']) !!}
        {!! Form::select('status', $statuses, $vehicle->status ?? \App\Models\Vehicle::STATUS_AVAILABLE, ['class' => 'form-select', 'required']) !!}
    </div>
    <div class="col-12">
        {!! Form::label('description', 'Observaciones', ['class' => 'form-label']) !!}
        {!! Form::textarea('description', null, ['class' => 'form-control', 'placeholder' => 'Detalles del vehículo, equipamiento, incidencias...', 'rows' => 3]) !!}
    </div>
</div>
