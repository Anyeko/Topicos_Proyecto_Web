<div class="row">
    <div class="col-md-3 mb-3">
        {!! Form::label('code', 'Código', ['class' => 'form-label']) !!}
        {!! Form::text('code', null, ['class' => 'form-control text-uppercase', 'placeholder' => 'Ej. COMP-01', 'required', 'maxlength' => 30]) !!}
    </div>
    <div class="col-md-3 mb-3">
        {!! Form::label('plate', 'Placa', ['class' => 'form-label']) !!}
        {!! Form::text('plate', null, ['class' => 'form-control text-uppercase', 'placeholder' => 'ABC-123', 'required', 'maxlength' => 10]) !!}
        <div class="form-text">XXXXXX, XX-XXXX o XXX-XXX</div>
    </div>
    <div class="col-md-6 mb-3">
        {!! Form::label('name', 'Nombre', ['class' => 'form-label']) !!}
        {!! Form::text('name', null, ['class' => 'form-control', 'placeholder' => 'Nombre del vehículo', 'required', 'maxlength' => 100]) !!}
    </div>
</div>
<div class="row">
    <div class="col-md-4 mb-3">
        {!! Form::label('brand_id', 'Marca', ['class' => 'form-label']) !!}
        {!! Form::select('brand_id', $brands, null, ['class' => 'form-select', 'placeholder' => 'Seleccione la marca', 'required']) !!}
    </div>
    <div class="col-md-4 mb-3">
        {!! Form::label('model_id', 'Modelo', ['class' => 'form-label']) !!}
        {!! Form::select('model_id', $models, null, ['class' => 'form-select', 'placeholder' => 'Seleccione el modelo', 'required']) !!}
    </div>
    <div class="col-md-4 mb-3">
        {!! Form::label('type_id', 'Tipo', ['class' => 'form-label']) !!}
        {!! Form::select('type_id', $types, null, ['class' => 'form-select', 'placeholder' => 'Seleccione el tipo', 'required']) !!}
    </div>
</div>
<div class="row">
    <div class="col-md-4 mb-3">
        {!! Form::label('color_id', 'Color', ['class' => 'form-label']) !!}
        {!! Form::select('color_id', $colors, null, ['class' => 'form-select', 'placeholder' => 'Seleccione el color', 'required']) !!}
    </div>
    <div class="col-md-2 mb-3">
        {!! Form::label('year', 'Año', ['class' => 'form-label']) !!}
        {!! Form::number('year', null, ['class' => 'form-control', 'placeholder' => date('Y'), 'required', 'min' => 1950, 'max' => date('Y') + 1]) !!}
    </div>
    <div class="col-md-3 mb-3">
        {!! Form::label('occupant_capacity', 'Ocupantes', ['class' => 'form-label']) !!}
        {!! Form::number('occupant_capacity', $vehicle->occupant_capacity ?? 3, ['class' => 'form-control', 'required', 'min' => 1, 'max' => 100]) !!}
    </div>
    <div class="col-md-3 mb-3">
        {!! Form::label('load_capacity', 'Carga (toneladas)', ['class' => 'form-label']) !!}
        {!! Form::number('load_capacity', $vehicle->load_capacity ?? 0, ['class' => 'form-control', 'required', 'min' => 0, 'step' => '0.01']) !!}
    </div>
</div>
<div class="row">
    <div class="col-md-4 mb-3">
        {!! Form::label('status', 'Estado', ['class' => 'form-label']) !!}
        {!! Form::select('status', $statuses, $vehicle->status ?? \App\Models\Vehicle::STATUS_AVAILABLE, ['class' => 'form-select', 'required']) !!}
    </div>
    <div class="col-md-8 mb-3">
        {!! Form::label('description', 'Descripción', ['class' => 'form-label']) !!}
        {!! Form::textarea('description', null, ['class' => 'form-control', 'placeholder' => 'Observaciones del vehículo', 'rows' => 2]) !!}
    </div>
</div>
